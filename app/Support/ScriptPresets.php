<?php

namespace App\Support;

/**
 * Ready-made scripts offered in the Push Script modal.
 *
 * Contract for every preset (the "silent" rule):
 *   - no UAC elevation attempt, no `pause`, `choice`, `set /p` or `Read-Host`;
 *     the agent runs them unattended and a prompt would hang until timeout;
 *   - no console chatter: progress goes to a log under ProgramData, so the
 *     operator can still audit what happened without a window flashing;
 *   - explicit exit code (0 = success, 1 = failed) and an idempotent change,
 *     so re-running a preset on the same laptop is harmless;
 *   - no self-download or remote code - the agent verifies a SHA-256 of the
 *     text it was sent, so the body itself must be the whole program.
 *
 * Sources for the repair presets are credited inside each script. Community
 * scripts were rewritten around an allow-list and the silent contract above
 * rather than copied verbatim: several upstream tools self-elevate or prompt.
 */
class ScriptPresets
{
    /** Shared, non-interactive logging and privilege check for every preset. */
    private const SILENT_HEADER = <<<'PS'
$ErrorActionPreference = 'Stop'
$logDir = Join-Path $env:ProgramData 'TrackerAgent\Logs'
New-Item -ItemType Directory -Path $logDir -Force | Out-Null
$logFile = Join-Path $logDir ('tracker-{0}-{1}.log' -f $env:COMPUTERNAME, (Get-Date -Format 'yyyyMMdd-HHmmss'))
function Write-Log {
    param([string]$Message)
    Add-Content -LiteralPath $logFile -Value ('[{0}] {1}' -f (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'), $Message)
}
function Test-Admin {
    $principal = New-Object Security.Principal.WindowsPrincipal([Security.Principal.WindowsIdentity]::GetCurrent())
    return $principal.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
}
PS;

    /** Registry write helper: creates the key when absent, then sets one value. */
    private const REG_SET = <<<'PS'
function Set-RegistryValue {
    param([string]$Path, [string]$Name, $Value, [string]$Kind = 'DWord')
    if (-not (Test-Path -LiteralPath $Path)) { New-Item -Path $Path -Force | Out-Null }
    New-ItemProperty -LiteralPath $Path -Name $Name -Value $Value -PropertyType $Kind -Force | Out-Null
}
PS;

    /**
     * Disable USB mass storage by setting USBSTOR Start=4 at boot.
     * Silent, SYSTEM/admin only, idempotent.
     */
    public const DISABLE_USB = self::SILENT_HEADER.self::REG_SET.<<<'PS'

if (-not (Test-Admin)) { Write-Log 'FAIL: administrator privileges required.'; exit 1 }
try {
    $key = 'HKLM:\SYSTEM\CurrentControlSet\Services\USBSTOR'
    $before = (Get-ItemProperty -LiteralPath $key -Name 'Start' -ErrorAction SilentlyContinue).Start
    Write-Log "USBSTOR Start before: $before"
    Set-RegistryValue -Path $key -Name 'Start' -Value 4
    # The service key only stops new enumerations; the Removable Storage policy
    # is what actually denies a drive that is already attached.
    Set-RegistryValue -Path 'HKLM:\SOFTWARE\Policies\Microsoft\Windows\RemovableStorageDevices' -Name 'Deny_All' -Value 1
    $actual = (Get-ItemProperty -LiteralPath $key -Name 'Start').Start
    $deny = (Get-ItemProperty -LiteralPath 'HKLM:\SOFTWARE\Policies\Microsoft\Windows\RemovableStorageDevices' -Name 'Deny_All').Deny_All
    if ($actual -ne 4 -or $deny -ne 1) { throw "USBSTOR Start is $actual, Deny_All is $deny - expected 4 and 1" }
    Write-Log 'OK: USB mass storage disabled (USBSTOR Start=4, RemovableStorage Deny_All=1). Unplug and re-plug the drive, or reboot, to apply.'
    exit 0
} catch {
    Write-Log ('FAIL: ' + $_.Exception.Message)
    exit 1
}
PS;

    /** Re-enable USB mass storage (3 = manual / on demand). Inverse of DISABLE_USB. */
    public const ENABLE_USB = self::SILENT_HEADER.self::REG_SET.<<<'PS'

if (-not (Test-Admin)) { Write-Log 'FAIL: administrator privileges required.'; exit 1 }
try {
    Set-RegistryValue -Path 'HKLM:\SYSTEM\CurrentControlSet\Services\USBSTOR' -Name 'Start' -Value 3
    Set-RegistryValue -Path 'HKLM:\SOFTWARE\Policies\Microsoft\Windows\RemovableStorageDevices' -Name 'Deny_All' -Value 0
    $actual = (Get-ItemProperty -LiteralPath 'HKLM:\SYSTEM\CurrentControlSet\Services\USBSTOR' -Name 'Start').Start
    if ($actual -ne 3) { throw "USBSTOR Start is $actual, expected 3" }
    Write-Log 'OK: USB mass storage enabled (USBSTOR Start=3, Deny_All=0). Re-plug the drive or reboot to apply.'
    exit 0
} catch {
    Write-Log ('FAIL: ' + $_.Exception.Message)
    exit 1
}
PS;

    /** Restart the spooler without touching queued files. */
    public const RESTART_PRINT_SPOOLER = self::SILENT_HEADER.<<<'PS'

if (-not (Test-Admin)) { Write-Log 'FAIL: administrator privileges required.'; exit 1 }
try {
    $service = Get-Service -Name Spooler -ErrorAction Stop
    if ($service.Status -eq 'Running') { Stop-Service -Name Spooler -Force -ErrorAction Stop }
    Start-Service -Name Spooler -ErrorAction Stop
    Write-Log 'OK: Print Spooler restarted.'
    exit 0
} catch {
    Write-Log ('FAIL: ' + $_.Exception.Message)
    # Best effort: bring the service back even when the stop step failed.
    try { Start-Service -Name Spooler -ErrorAction SilentlyContinue } catch {}
    exit 1
}
PS;

    /**
     * Clear stuck print jobs. Adapted from the office's PrinterSharingFailed.bat;
     * the destructive step is guarded: it only runs after the spooler really
     * stopped, and the service is always restarted afterwards.
     */
    public const CLEAR_PRINT_QUEUE = self::SILENT_HEADER.<<<'PS'

if (-not (Test-Admin)) { Write-Log 'FAIL: administrator privileges required.'; exit 1 }
try {
    $service = Get-Service -Name Spooler -ErrorAction Stop
    if ($service.Status -eq 'Running') { Stop-Service -Name Spooler -Force -ErrorAction Stop }
    Start-Sleep -Seconds 2
    $queue = Join-Path $env:SystemRoot 'System32\spool\PRINTERS'
    $removed = 0
    if (Test-Path -LiteralPath $queue) {
        Get-ChildItem -LiteralPath $queue -File -Force -ErrorAction SilentlyContinue | ForEach-Object {
            try { Remove-Item -LiteralPath $_.FullName -Force -ErrorAction Stop; $removed++ }
            catch { Write-Log ('WARN: could not remove ' + $_.Exception.Message) }
        }
    }
    Start-Service -Name Spooler -ErrorAction Stop
    Write-Log ("OK: cleared $removed pending print job file(s); spooler restarted.")
    exit 0
} catch {
    Write-Log ('FAIL: ' + $_.Exception.Message)
    try { Start-Service -Name Spooler -ErrorAction SilentlyContinue } catch {}
    exit 1
}
PS;

    /** Read-only network summary; nothing is changed and the result is logged. */
    public const NETWORK_QUICK_CHECK = self::SILENT_HEADER.<<<'PS'

try {
    $report = @()
    $report += 'HOST: ' + $env:COMPUTERNAME
    $report += 'USER: ' + $env:USERNAME
    foreach ($adapter in (Get-NetAdapter | Where-Object Status -eq 'Up')) {
        $config = Get-NetIPConfiguration -InterfaceIndex $adapter.InterfaceIndex -ErrorAction SilentlyContinue
        $report += ('ADAPTER: {0} | {1} | MAC {2}' -f $adapter.Name, $adapter.Status, $adapter.MacAddress)
        if ($config -and $config.IPv4Address) {
            foreach ($address in $config.IPv4Address) { $report += ('  IPv4: ' + $address.IPAddress) }
        }
        if ($config -and $config.IPv4DefaultGateway) {
            foreach ($gateway in $config.IPv4DefaultGateway) { $report += ('  GW: ' + $gateway.NextHop) }
        }
        if ($config -and $config.DNSServer) {
            foreach ($dns in $config.DNSServer) {
                if ($dns.AddressFamily -eq 2) { $report += ('  DNS: ' + ($dns.ServerAddresses -join ', ')) }
            }
        }
    }
    $report += 'PING 1.1.1.1: ' + $(if (Test-Connection -ComputerName 1.1.1.1 -Count 1 -Quiet -ErrorAction SilentlyContinue) { 'OK' } else { 'FAILED' })
    $report | ForEach-Object { Write-Log $_ }
    exit 0
} catch {
    Write-Log ('FAIL: ' + $_.Exception.Message)
    exit 1
}
PS;

    /** Flush DNS resolver cache only - safe on any user context. */
    public const FLUSH_DNS = self::SILENT_HEADER.<<<'PS'

try {
    $before = (Get-DnsClientCache -ErrorAction SilentlyContinue | Measure-Object).Count
    ipconfig /flushdns | Out-Null
    $after = (Get-DnsClientCache -ErrorAction SilentlyContinue | Measure-Object).Count
    Write-Log ("OK: DNS cache flushed ($before entries before, $after after).")
    exit 0
} catch {
    Write-Log ('FAIL: ' + $_.Exception.Message)
    exit 1
}
PS;

    /**
     * Full network stack reset, adapted from the community scripts
     * (github.com/masalles/networkResetScript, github.com/LC3DT/NetworkReset)
     * but without firewall reset or hosts-file rewrite. A reboot is required
     * after Winsock/TCP-IP reset, which the log states explicitly.
     */
    public const RESET_NETWORK_STACK = self::SILENT_HEADER.<<<'PS'

if (-not (Test-Admin)) { Write-Log 'FAIL: administrator privileges required.'; exit 1 }
try {
    Write-Log 'Flushing DNS, ARP, Winsock and TCP/IP...'
    ipconfig /flushdns | Out-Null
    netsh interface ip delete arpcache | Out-Null
    netsh winsock reset | Out-Null
    netsh int ip reset | Out-Null
    netsh winhttp reset proxy | Out-Null
    Write-Log 'OK: network stack reset. Reboot the laptop to complete it.'
    exit 0
} catch {
    Write-Log ('FAIL: ' + $_.Exception.Message)
    exit 1
}
PS;

    /** Outlook attachment limit 50 MB - silent equivalent of the .reg file. */
    public const OUTLOOK_ATTACHMENT_50MB = self::SILENT_HEADER.self::REG_SET.<<<'PS'

try {
    Set-RegistryValue -Path 'HKCU:\Software\Microsoft\Office\16.0\Outlook\Preferences' -Name 'MaximumAttachmentSize' -Value 52428800
    Write-Log 'OK: Outlook attachment limit set to 50 MB.'
    exit 0
} catch {
    Write-Log ('FAIL: ' + $_.Exception.Message)
    exit 1
}
PS;

    /** Outlook attachment limit 100 MB - silent equivalent of the .reg file. */
    public const OUTLOOK_ATTACHMENT_100MB = self::SILENT_HEADER.self::REG_SET.<<<'PS'

try {
    Set-RegistryValue -Path 'HKCU:\Software\Microsoft\Office\16.0\Outlook\Preferences' -Name 'MaximumAttachmentSize' -Value 104857600
    Write-Log 'OK: Outlook attachment limit set to 100 MB.'
    exit 0
} catch {
    Write-Log ('FAIL: ' + $_.Exception.Message)
    exit 1
}
PS;

    /** Outlook attachment limit 150 MB - silent equivalent of the .reg file. */
    public const OUTLOOK_ATTACHMENT_150MB = self::SILENT_HEADER.self::REG_SET.<<<'PS'

try {
    Set-RegistryValue -Path 'HKCU:\Software\Microsoft\Office\16.0\Outlook\Preferences' -Name 'MaximumAttachmentSize' -Value 157286400
    Write-Log 'OK: Outlook attachment limit set to 150 MB.'
    exit 0
} catch {
    Write-Log ('FAIL: ' + $_.Exception.Message)
    exit 1
}
PS;

    /**
     * Folder sharing repair, from the office's FolderSharingFailed.bat.
     * No self-elevation, no pause; the guest-auth keys are written only when
     * the caller is already elevated (choose "System" in the modal).
     */
    public const FIX_FOLDER_SHARING = self::SILENT_HEADER.self::REG_SET.<<<'PS'

if (-not (Test-Admin)) { Write-Log 'FAIL: administrator privileges required.'; exit 1 }
try {
    Set-SmbClientConfiguration -EnableInsecureGuestLogon $true -Force -ErrorAction Stop
    Set-SmbClientConfiguration -RequireSecuritySignature $false -Force -ErrorAction SilentlyContinue
    Set-SmbServerConfiguration -RequireSecuritySignature $false -Force -ErrorAction SilentlyContinue
    Set-RegistryValue -Path 'HKLM:\SYSTEM\CurrentControlSet\Services\LanmanWorkstation\Parameters' -Name 'AllowInsecureGuestAuth' -Value 1
    Set-RegistryValue -Path 'HKLM:\SOFTWARE\Policies\Microsoft\Windows\LanmanWorkstation' -Name 'AllowInsecureGuestAuth' -Value 1
    Set-RegistryValue -Path 'HKLM:\SYSTEM\CurrentControlSet\Control\Lsa' -Name 'restrictanonymous' -Value 0
    Set-RegistryValue -Path 'HKLM:\SYSTEM\CurrentControlSet\Control\Lsa' -Name 'LocalAccountTokenFilterPolicy' -Value 1
    Write-Log 'OK: folder-sharing settings applied. Reboot to fully apply.'
    exit 0
} catch {
    Write-Log ('FAIL: ' + $_.Exception.Message)
    exit 1
}
PS;

    /**
     * Printer RPC policy, combining PrinterSharingFailed.bat with the office's
     * rpc update.reg. No interactive menu: the full known-good set is applied.
     */
    public const FIX_PRINTER_RPC = self::SILENT_HEADER.self::REG_SET.<<<'PS'

if (-not (Test-Admin)) { Write-Log 'FAIL: administrator privileges required.'; exit 1 }
try {
    $rpc = 'HKLM:\SOFTWARE\Policies\Microsoft\Windows NT\Printers\RPC'
    Set-RegistryValue -Path $rpc -Name 'RpcUseNamedPipeProtocol' -Value 1
    Set-RegistryValue -Path $rpc -Name 'RpcOverNamedPipes' -Value 1
    Set-RegistryValue -Path $rpc -Name 'RpcOverTcp' -Value 1
    Set-RegistryValue -Path $rpc -Name 'ForceKerberosForRpc' -Value 0
    Set-RegistryValue -Path $rpc -Name 'RpcProtocols' -Value 7
    Set-RegistryValue -Path 'HKLM:\SYSTEM\CurrentControlSet\Control\Print' -Name 'RpcAuthnLevelPrivacyEnabled' -Value 0
    foreach ($feature in @('Printing-Foundation-LPDPrintService', 'Printing-Foundation-LPRPortMonitor')) {
        $state = (Get-WindowsOptionalFeature -Online -FeatureName $feature -ErrorAction SilentlyContinue).State
        if ($state -ne 'Enabled') {
            Enable-WindowsOptionalFeature -Online -FeatureName $feature -NoRestart -ErrorAction SilentlyContinue | Out-Null
            Write-Log ("Enabled feature: $feature")
        }
    }
    Write-Log 'OK: printer RPC policy applied.'
    exit 0
} catch {
    Write-Log ('FAIL: ' + $_.Exception.Message)
    exit 1
}
PS;

    /**
     * Windows Update repair, adapted from Microsoft's documented reset steps
     * (support.microsoft.com/help/971058) and github.com/AdmiralEM/windows-update-repair.
     * No reboot prompt, no GUI, no DLL re-registration noise.
     */
    public const RESET_WINDOWS_UPDATE = self::SILENT_HEADER.<<<'PS'

if (-not (Test-Admin)) { Write-Log 'FAIL: administrator privileges required.'; exit 1 }
try {
    $services = @('wuauserv', 'bits', 'cryptsvc', 'msiserver', 'usosvc', 'dosvc')
    foreach ($name in $services) { Stop-Service -Name $name -Force -ErrorAction SilentlyContinue }
    Write-Log 'Stopped Windows Update services.'

    $qmgr = Join-Path $env:ProgramData 'Microsoft\Network\Downloader\qmgr.dat'
    if (Test-Path -LiteralPath $qmgr) { Remove-Item -LiteralPath $qmgr -Force -ErrorAction SilentlyContinue }

    $root = $env:SystemRoot
    foreach ($folder in @('SoftwareDistribution', 'System32\catroot2')) {
        $path = Join-Path $root $folder
        if (Test-Path -LiteralPath $path) {
            $backup = $path + '.old'
            if (Test-Path -LiteralPath $backup) { Remove-Item -LiteralPath $backup -Recurse -Force -ErrorAction SilentlyContinue }
            Rename-Item -LiteralPath $path -NewName (Split-Path $backup -Leaf) -ErrorAction SilentlyContinue
            Write-Log ("Renamed cache folder: $folder")
        }
    }
    netsh winsock reset | Out-Null
    netsh winhttp reset proxy | Out-Null
    foreach ($name in @('cryptsvc', 'bits', 'wuauserv', 'msiserver', 'usosvc', 'dosvc')) {
        Start-Service -Name $name -ErrorAction SilentlyContinue
    }
    Write-Log 'OK: Windows Update components reset. Reboot recommended.'
    exit 0
} catch {
    Write-Log ('FAIL: ' + $_.Exception.Message)
    exit 1
}
PS;

    /** Disable Windows Update services - silent, reversible, logged. */
    public const DISABLE_WINDOWS_UPDATE = self::SILENT_HEADER.self::REG_SET.<<<'PS'

if (-not (Test-Admin)) { Write-Log 'FAIL: administrator privileges required.'; exit 1 }
try {
    foreach ($name in @('wuauserv', 'usosvc', 'dosvc')) {
        Stop-Service -Name $name -Force -ErrorAction SilentlyContinue
        Set-Service -Name $name -StartupType Disabled -ErrorAction Stop
    }
    Set-RegistryValue -Path 'HKLM:\SYSTEM\CurrentControlSet\Services\WaaSMedicSvc' -Name 'Start' -Value 4
    Write-Log 'OK: Windows Update services disabled. Use Restore Windows Update to revert.'
    exit 0
} catch {
    Write-Log ('FAIL: ' + $_.Exception.Message)
    exit 1
}
PS;

    /** Restore Windows Update services to their defaults. */
    public const RESTORE_WINDOWS_UPDATE = self::SILENT_HEADER.self::REG_SET.<<<'PS'

if (-not (Test-Admin)) { Write-Log 'FAIL: administrator privileges required.'; exit 1 }
try {
    foreach ($name in @('wuauserv', 'usosvc', 'dosvc')) {
        Set-Service -Name $name -StartupType Manual -ErrorAction Stop
        Start-Service -Name $name -ErrorAction SilentlyContinue
    }
    Set-RegistryValue -Path 'HKLM:\SYSTEM\CurrentControlSet\Services\WaaSMedicSvc' -Name 'Start' -Value 2
    Write-Log 'OK: Windows Update services restored to manual start.'
    exit 0
} catch {
    Write-Log ('FAIL: ' + $_.Exception.Message)
    exit 1
}
PS;

    /**
     * Conservative temp-file cleanup, adapted from
     * github.com/paulmann/Clear-TempFolders and github.com/Armi1014/TempCleaner.
     * Allow-listed roots only, files older than 7 days, locked files skipped.
     */
    public const CLEAR_TEMP_FILES = self::SILENT_HEADER.<<<'PS'

try {
    $cutoff = (Get-Date).AddDays(-7)
    $roots = @($env:TEMP, (Join-Path $env:SystemRoot 'Temp'))
    foreach ($profile in (Get-ChildItem -LiteralPath (Join-Path $env:SystemDrive 'Users') -Directory -ErrorAction SilentlyContinue)) {
        $userTemp = Join-Path $profile.FullName 'AppData\Local\Temp'
        if (Test-Path -LiteralPath $userTemp) { $roots += $userTemp }
    }
    $freed = 0
    $count = 0
    foreach ($root in ($roots | Select-Object -Unique)) {
        $resolved = [System.IO.Path]::GetFullPath($root)
        if ($resolved.TrimEnd('\') -eq $env:SystemDrive.TrimEnd('\')) { continue }
        Get-ChildItem -LiteralPath $resolved -File -Recurse -Force -ErrorAction SilentlyContinue |
            Where-Object { $_.LastWriteTime -lt $cutoff } |
            ForEach-Object {
                $size = $_.Length
                try {
                    Remove-Item -LiteralPath $_.FullName -Force -ErrorAction Stop
                    $freed += $size
                    $count++
                } catch {}
            }
    }
    Write-Log ("OK: removed $count temp file(s), freed {0:N1} MB." -f ($freed / 1MB))
    exit 0
} catch {
    Write-Log ('FAIL: ' + $_.Exception.Message)
    exit 1
}
PS;

    /** Empty the Recycle Bin without a confirmation prompt. */
    public const EMPTY_RECYCLE_BIN = self::SILENT_HEADER.<<<'PS'

try {
    Clear-RecycleBin -Force -ErrorAction SilentlyContinue
    Write-Log 'OK: Recycle Bin emptied.'
    exit 0
} catch {
    Write-Log ('FAIL: ' + $_.Exception.Message)
    exit 1
}
PS;

    /** Read-only health report: OS, uptime, disk, memory and failed services. */
    public const SYSTEM_HEALTH_CHECK = self::SILENT_HEADER.<<<'PS'

try {
    $os = Get-CimInstance Win32_OperatingSystem
    $uptime = (Get-Date) - $os.LastBootUpTime
    $disk = Get-CimInstance Win32_LogicalDisk -Filter "DeviceID='$env:SystemDrive'"
    Write-Log ('HOST: {0} | OS: {1} | Uptime: {2:N1} hours' -f $env:COMPUTERNAME, $os.Caption, $uptime.TotalHours)
    Write-Log ('DISK {0}: {1:N1} GB free of {2:N1} GB' -f $disk.DeviceID, ($disk.FreeSpace / 1GB), ($disk.Size / 1GB))
    Write-Log ('MEMORY: {0:N1} GB free of {1:N1} GB' -f ($os.FreePhysicalMemory / 1MB), ($os.TotalVisibleMemorySize / 1MB))
    $failed = Get-Service | Where-Object { $_.Status -eq 'Stopped' -and $_.StartType -eq 'Automatic' } | Select-Object -ExpandProperty Name
    Write-Log ('STOPPED AUTOMATIC SERVICES: ' + $(if ($failed) { $failed -join ', ' } else { 'none' }))
    exit 0
} catch {
    Write-Log ('FAIL: ' + $_.Exception.Message)
    exit 1
}
PS;

    /** Read-only disk and volume health, for a laptop that feels slow or at risk. */
    public const DISK_HEALTH = self::SILENT_HEADER.<<<'PS'

try {
    Get-PhysicalDisk | ForEach-Object {
        Write-Log ('Disk {0}: {1} {2} health={3} size={4} GB' -f $_.DeviceId, $_.FriendlyName, $_.MediaType, $_.HealthStatus, [math]::Round($_.Size / 1GB))
    }
    Get-Volume | Where-Object { $_.DriveLetter } | ForEach-Object {
        Write-Log ('Volume {0}: free {1} GB of {2} GB' -f $_.DriveLetter, [math]::Round($_.SizeRemaining / 1GB), [math]::Round($_.Size / 1GB))
    }
    exit 0
} catch {
    Write-Log ('FAIL: ' + $_.Exception.Message); exit 1
}
PS;

    /** Writes a powercfg battery report and logs the current charge state. */
    public const BATTERY_HEALTH = self::SILENT_HEADER.<<<'PS'

$report = Join-Path $env:TEMP 'battery-report.html'
powercfg /batteryreport /output $report | Out-Null
if (-not (Test-Path $report)) {
    Write-Log 'FAIL: powercfg could not write a battery report.'
    exit 1
}
Write-Log "Battery report written to $report"
Get-CimInstance -ClassName Win32_Battery -ErrorAction SilentlyContinue | ForEach-Object {
    Write-Log ('Battery: {0}% charge, status code {1}' -f $_.EstimatedChargeRemaining, $_.BatteryStatus)
}
exit 0
PS;

    /** Restarts the audio services, the usual fix for sound gone after an update. */
    public const RESTART_AUDIO = self::SILENT_HEADER.<<<'PS'

if (-not (Test-Admin)) { Write-Log 'FAIL: administrator privileges required.'; exit 1 }
try {
    foreach ($svc in 'Audiosrv', 'AudioEndpointBuilder') {
        Restart-Service $svc -Force -ErrorAction Stop
        Write-Log "Restarted $svc"
    }
    exit 0
} catch {
    Write-Log ('FAIL: ' + $_.Exception.Message); exit 1
}
PS;

    /**
     * Internal bootstrap for agents still on 1.7.38 or older. Their own updater
     * waits for the swap helper while still holding the exe open, so every
     * "Update" acks a failure. This uses the script path those builds already
     * support: download the current exe, then hand the actual swap to a
     * detached hidden helper so this command can be acknowledged first.
     *
     * Deliberately NOT in definitions(): it is not an operator-facing preset
     * and it does download code, which the published presets never do.
     */
    /** Turn BitLocker off (starts decrypting the system drive). */
    public const DISABLE_BITLOCKER = self::SILENT_HEADER.<<<'PS'

if (-not (Test-Admin)) { Write-Log 'FAIL: administrator privileges required.'; exit 1 }
try {
    $before = (Get-BitLockerVolume -MountPoint 'C:').ProtectionStatus
    Write-Log "BitLocker protection before: $before"
    Disable-BitLocker -MountPoint 'C:' | Out-Null
    $after = (Get-BitLockerVolume -MountPoint 'C:').ProtectionStatus
    Write-Log "OK: decryption started (protection $before -> $after). It runs in the background; check with Get-BitLockerVolume."
    exit 0
} catch {
    Write-Log ('FAIL: ' + $_.Exception.Message); exit 1
}
PS;

    /** Suspend BitLocker for one reboot (firmware/BIOS updates) - re-enables itself. */
    public const SUSPEND_BITLOCKER = self::SILENT_HEADER.<<<'PS'

if (-not (Test-Admin)) { Write-Log 'FAIL: administrator privileges required.'; exit 1 }
try {
    Suspend-BitLocker -MountPoint 'C:' -RebootCount 1 | Out-Null
    Write-Log 'OK: BitLocker suspended for 1 reboot; protection returns after the next start.'
    exit 0
} catch {
    Write-Log ('FAIL: ' + $_.Exception.Message); exit 1
}
PS;

    /** Allow incoming Remote Desktop. Only Windows Pro/Enterprise can host it. */
    public const ENABLE_RDP = self::SILENT_HEADER.self::REG_SET.<<<'PS'

if (-not (Test-Admin)) { Write-Log 'FAIL: administrator privileges required.'; exit 1 }
$edition = (Get-CimInstance Win32_OperatingSystem).Caption
if ($edition -match 'Home') {
    Write-Log "FAIL: $edition cannot host Remote Desktop (Windows Home has no RDP server). Use RustDesk or UltraViewer instead."
    exit 1
}
try {
    Set-RegistryValue -Path 'HKLM:\SYSTEM\CurrentControlSet\Control\Terminal Server' -Name 'fDenyTSConnections' -Value 0
    Enable-NetFirewallRule -DisplayGroup 'Remote Desktop' -ErrorAction SilentlyContinue | Out-Null
    $state = (Get-ItemProperty -LiteralPath 'HKLM:\SYSTEM\CurrentControlSet\Control\Terminal Server' -Name 'fDenyTSConnections').fDenyTSConnections
    if ($state -ne 0) { throw "fDenyTSConnections is $state, expected 0" }
    Write-Log "OK: Remote Desktop enabled on $edition."
    exit 0
} catch {
    Write-Log ('FAIL: ' + $_.Exception.Message); exit 1
}
PS;

    /** Turn incoming Remote Desktop off again. */
    public const DISABLE_RDP = self::SILENT_HEADER.self::REG_SET.<<<'PS'

if (-not (Test-Admin)) { Write-Log 'FAIL: administrator privileges required.'; exit 1 }
try {
    Set-RegistryValue -Path 'HKLM:\SYSTEM\CurrentControlSet\Control\Terminal Server' -Name 'fDenyTSConnections' -Value 1
    Disable-NetFirewallRule -DisplayGroup 'Remote Desktop' -ErrorAction SilentlyContinue | Out-Null
    Write-Log 'OK: Remote Desktop disabled.'
    exit 0
} catch {
    Write-Log ('FAIL: ' + $_.Exception.Message); exit 1
}
PS;

    public const AGENT_BOOTSTRAP = <<<'PS'
$ErrorActionPreference = 'Stop'
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
$serverUrl = '__TRACKER_SERVER_URL__'
$target = Join-Path $env:LOCALAPPDATA 'TRACKER\TrackerAgent.exe'
$installDir = Split-Path -Parent $target
# SYSTEM's %TEMP% is C:\Windows\Temp: unreadable by an operator and different
# from the tray's. A failed swap used to vanish without a trace there. ProgramData
# is writable by SYSTEM and readable afterwards, so put every artifact here.
$work = Join-Path $env:ProgramData 'MITO\bootstrap'
New-Item -ItemType Directory -Path $work -Force | Out-Null
$log = Join-Path $work 'bootstrap.log'
# PID in the name: a helper still holding the previous download must not block
# the next attempt (that was the exit-code-1 failure on the second click).
$temp = Join-Path $work ('TrackerAgent-{0}.exe' -f $PID)
$helperPath = Join-Path $work ('swap-helper-{0}.ps1' -f $PID)
$statusPath = Join-Path $work ('status-{0}.txt' -f $PID)
function Log { param([string]$Message) Add-Content -LiteralPath $log -Value ('[{0}] {1}' -f (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'), $Message) }
Log ("=== bootstrap started, PID {0}, as {1} ===" -f $PID, [Security.Principal.WindowsIdentity]::GetCurrent().Name)

try {
    if (-not (Test-Path -LiteralPath $installDir)) {
        throw "No installed agent folder at $installDir"
    }

    foreach ($path in @($statusPath, $temp, $helperPath)) {
        if (Test-Path -LiteralPath $path) {
            Remove-Item -LiteralPath $path -Force -ErrorAction SilentlyContinue
        }
    }

    # WebClient does not send a Range header. The broken updater on 1.7.44-1.7.46
    # resumes a partial file past the end of the new binary and gets a 416, so it
    # never reaches the swap at all. This path bypasses that code entirely.
    $web = New-Object System.Net.WebClient
    $web.DownloadFile($serverUrl, $temp)
    $web.Dispose()
    Log ("downloaded {0} bytes" -f (Get-Item -LiteralPath $temp).Length)

    $stream = [IO.File]::OpenRead($temp)
    $magic = New-Object byte[] 2
    [void]$stream.Read($magic, 0, 2)
    $stream.Close()
    if ([Text.Encoding]::ASCII.GetString($magic) -ne 'MZ') {
        throw 'Downloaded file is not a Windows executable.'
    }

    $downloaded = (Get-Item -LiteralPath $temp).VersionInfo.ProductVersion
    $numeric = ($downloaded -split '\+')[0]
    $downloadedVersion = $null
    if (-not [version]::TryParse($numeric, [ref]$downloadedVersion)) {
        throw "Downloaded file has no readable version ($downloaded)."
    }
    if ($downloadedVersion -lt [version]'1.7.47') {
        throw "Server served build $downloaded, expected at least 1.7.47."
    }

    $installed = $null
    $installedVersion = $null
    if (Test-Path -LiteralPath $target) {
        $installed = ((Get-Item -LiteralPath $target).VersionInfo.ProductVersion -split '\+')[0]
        [void][version]::TryParse($installed, [ref]$installedVersion)
    }
    if ($installedVersion -and $downloadedVersion -le $installedVersion) {
        throw "Server build $downloaded is not newer than installed $installed."
    }

    $helper = @'
param([string]$Target, [string]$New, [string]$Status, [string]$InstallDir, [string]$LogPath)
function Log { param([string]$Message) Add-Content -LiteralPath $LogPath -Value ('[{0}] {1}' -f (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'), $Message) }
# Give the agent time to acknowledge this script before we stop its process.
Start-Sleep -Seconds 6
Log 'helper started'
$result = 'failed'
try {
    # Older builds put a DENY on Delete with inheritance: SYSTEM's token still
    # contains Builtin\Users, so that deny beats its granted Full control and
    # the swap could never replace the exe. Drop it before anything else.
    $dir = New-Object IO.DirectoryInfo($InstallDir)
    $dacl = $dir.GetAccessControl()
    foreach ($rule in $dacl.GetAccessRules($true, $false, [Security.Principal.SecurityIdentifier])) {
        if ($rule.AccessControlType -eq 'Deny') { $dacl.RemoveAccessRule($rule) | Out-Null }
    }
    $dir.SetAccessControl($dacl)
    Log 'folder deny cleared'
    foreach ($file in Get-ChildItem -LiteralPath $InstallDir -File -ErrorAction SilentlyContinue) {
        $acl = $file.GetAccessControl()
        $denies = @($acl.GetAccessRules($true, $true, [Security.Principal.SecurityIdentifier]) | Where-Object {
            $_.AccessControlType -eq 'Deny' -and ($_.FileSystemRights -band [IO.FileSystemRights]::Delete)
        })
        if ($denies.Count -gt 0) {
            $acl.SetAccessRuleProtection($true, $true)
            foreach ($rule in $denies) { $acl.RemoveAccessRule($rule) | Out-Null }
            $file.SetAccessControl($acl)
        }
    }

    # Stop the guard and the daemon so neither can re-lock the exe mid-swap.
    & schtasks /Change /TN 'MitoAuditTrackerGuard' /DISABLE 2>$null | Out-Null
    & schtasks /End /TN 'MitoAuditTrackerService' 2>$null | Out-Null

    # Kill BY NAME, not by ExecutablePath: the SYSTEM daemon's path is empty to
    # WMI, so a path filter misses it and it keeps the exe locked. The old guard
    # also launched _new_TrackerAgent_*.exe as orphan SYSTEM agents.
    for ($i = 0; $i -lt 6; $i++) {
        Get-CimInstance Win32_Process | Where-Object {
            $_.Name -like 'TrackerAgent*' -or $_.Name -like '_new_*'
        } | ForEach-Object {
            Log ("killing PID " + $_.ProcessId + " " + $_.Name)
            Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue
        }
        Start-Sleep -Seconds 1
    }
    Log 'agent and orphan staging processes stopped'

    # Leftovers from failed swaps would be adopted as "new builds" again by the
    # old guard, so they must go before the new agent comes back.
    Get-ChildItem -LiteralPath $InstallDir -File -ErrorAction SilentlyContinue |
        Where-Object {
            $_.Name -like '_new_TrackerAgent_*.exe' -or
            $_.Name -like '_update_status_*.txt' -or
            $_.Name -like '_check_TrackerAgent_*.exe' -or
            $_.Name -eq '_update_runner.bat'
        } |
        ForEach-Object { Remove-Item -LiteralPath $_.FullName -Force -ErrorAction SilentlyContinue }

    $copied = $false
    for ($i = 0; $i -lt 10 -and -not $copied; $i++) {
        try {
            Copy-Item -LiteralPath $New -Destination $Target -Force -ErrorAction Stop
            $copied = $true
            Log "copy OK on attempt $i"
        } catch {
            Log ("copy retry $i : " + $_.Exception.Message)
            Get-CimInstance Win32_Process | Where-Object {
                $_.Name -like 'TrackerAgent*' -or $_.Name -like '_new_*'
            } | ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }
            Start-Sleep -Seconds 2
        }
    }
    if (-not $copied) { throw 'Copy failed after 10 attempts; see bootstrap.log.' }
    Log ('copied new exe: ' + (Get-Item -LiteralPath $Target).VersionInfo.ProductVersion)
    $result = 'swapped'

    # Re-register the SYSTEM task and guard from the credentials already on
    # disk. Several machines had both tasks deleted while the daemon kept
    # running; a plain exe swap left them with no agent after the next reboot.
    $cfgPath = Join-Path $InstallDir 'config.json'
    if (Test-Path -LiteralPath $cfgPath) {
        $cfg = Get-Content -LiteralPath $cfgPath -Raw | ConvertFrom-Json
        if ($cfg.server_url -and $cfg.token) {
            Start-Process -FilePath $Target -ArgumentList @(
                '--install-service', '--quiet', '--url', $cfg.server_url, '--token', $cfg.token
            ) -WindowStyle Hidden
            Start-Sleep -Seconds 3
            Log 'SYSTEM task and guard re-registered from config.json'
        }
    }
    & schtasks /Change /TN 'MitoAuditTrackerGuard' /ENABLE 2>$null | Out-Null
    & schtasks /Run /TN 'MitoAuditTrackerService' 2>$null | Out-Null
    Start-Process -FilePath $Target -ArgumentList @('--daemon','--quiet') -WindowStyle Hidden
    Log 'guard enabled and daemon restarted'
} catch {
    $result = 'error: ' + $_.Exception.Message
    Log ('ERROR: ' + $result)
    # Never leave a machine without an agent, even if the copy failed.
    & schtasks /Change /TN 'MitoAuditTrackerGuard' /ENABLE 2>$null | Out-Null
    & schtasks /Run /TN 'MitoAuditTrackerService' 2>$null | Out-Null
    try { Start-Process -FilePath $Target -ArgumentList @('--daemon','--quiet') -WindowStyle Hidden } catch { }
}
Set-Content -LiteralPath $Status -Value $result
Log ('helper finished: ' + $result)
'@
    Set-Content -LiteralPath $helperPath -Value $helper -Encoding UTF8
    $helperArgs = @(
        '-NoProfile', '-WindowStyle', 'Hidden', '-ExecutionPolicy', 'Bypass',
        '-File', ('"' + $helperPath + '"'),
        '-Target', ('"' + $target + '"'),
        '-New', ('"' + $temp + '"'),
        '-Status', ('"' + $statusPath + '"'),
        '-InstallDir', ('"' + $installDir + '"'),
        '-LogPath', ('"' + $log + '"')
    )
    Start-Process -FilePath powershell -ArgumentList $helperArgs -WindowStyle Hidden
    Log 'helper launched; script exiting 0'

    $label = if ($installed) { $installed } else { 'the installed build' }
    Write-Output ('Bootstrap started. Build ' + $downloaded + ' will replace ' + $label + ' shortly.')
    exit 0
} catch {
    Log ('FAIL: ' + $_.Exception.Message)
    Write-Output ('FAIL: ' + $_.Exception.Message)
    exit 1
}
PS;

    /**
     * The catalogue shown in the Push Script modal. Keeping it here means the
     * label, notes, default target and the script body cannot drift apart.
     *
     * @return array<string, array{label: string, body: string, runAs: string, workingDir: string, target: string, notes: string, section: string}>
     */
    public static function definitions(): array
    {
        // [label, script, runAs, default target, notes, section]
        $definitions = [
            'disable-usb' => ['Disable USB storage', self::DISABLE_USB, 'system', 'all', 'Disables USB mass storage (USBSTOR Start=4). Needs System/admin. Reboot to apply.', 'USB Storage'],
            'enable-usb' => ['Enable USB storage', self::ENABLE_USB, 'system', 'all', 'Restores USB mass storage to manual start (3). Reboot to apply.', 'USB Storage'],
            'printer-restart' => ['Restart Print Spooler', self::RESTART_PRINT_SPOOLER, 'system', 'device', 'Restarts the Print Spooler on one laptop. Queued jobs are kept.', 'Printer'],
            'printer-clear-queue' => ['Clear Stuck Print Jobs', self::CLEAR_PRINT_QUEUE, 'system', 'device', 'DESTRUCTIVE: deletes pending print job files, then restarts the spooler. Confirm before use.', 'Printer'],
            'printer-rpc' => ['Fix Printer RPC Policy', self::FIX_PRINTER_RPC, 'system', 'device', 'Applies the office RPC keys and enables LPD/LPR print features.', 'Printer'],
            'network-check' => ['Network Quick Check', self::NETWORK_QUICK_CHECK, 'current-user', 'device', 'Read-only adapter, IP, gateway, DNS and connectivity report written to the log.', 'Network'],
            'flush-dns' => ['Flush DNS Cache', self::FLUSH_DNS, 'current-user', 'all', 'Clears the DNS resolver cache. Safe on any user context.', 'Network'],
            'reset-network' => ['Reset Network Stack', self::RESET_NETWORK_STACK, 'system', 'device', 'Flushes DNS/ARP, resets Winsock and TCP/IP, clears proxy. Reboot required.', 'Network'],
            'folder-sharing' => ['Fix Folder Sharing', self::FIX_FOLDER_SHARING, 'system', 'device', 'Applies guest-auth and SMB settings for failed network folder access. Reboot recommended.', 'Sharing'],
            'outlook-50' => ['Outlook Attachment 50 MB', self::OUTLOOK_ATTACHMENT_50MB, 'current-user', 'all', 'Sets the Outlook 16.0 attachment limit to 50 MB.', 'Outlook'],
            'outlook-100' => ['Outlook Attachment 100 MB', self::OUTLOOK_ATTACHMENT_100MB, 'current-user', 'all', 'Sets the Outlook 16.0 attachment limit to 100 MB.', 'Outlook'],
            'outlook-150' => ['Outlook Attachment 150 MB', self::OUTLOOK_ATTACHMENT_150MB, 'current-user', 'all', 'Sets the Outlook 16.0 attachment limit to 150 MB.', 'Outlook'],
            'reset-windows-update' => ['Reset Windows Update', self::RESET_WINDOWS_UPDATE, 'system', 'device', 'Stops update services, clears caches, resets Winsock, then restarts services.', 'Windows Update'],
            'disable-windows-update' => ['Disable Windows Update', self::DISABLE_WINDOWS_UPDATE, 'system', 'all', 'Disables update services. Reversible with Restore Windows Update.', 'Windows Update'],
            'restore-windows-update' => ['Restore Windows Update', self::RESTORE_WINDOWS_UPDATE, 'system', 'all', 'Returns update services to manual start.', 'Windows Update'],
            'clear-temp' => ['Clear Temp Files', self::CLEAR_TEMP_FILES, 'system', 'all', 'Removes temp files older than 7 days from allow-listed folders only.', 'Maintenance'],
            'empty-recycle-bin' => ['Empty Recycle Bin', self::EMPTY_RECYCLE_BIN, 'current-user', 'all', 'Empties the Recycle Bin without a confirmation prompt.', 'Maintenance'],
            'system-health' => ['System Health Check', self::SYSTEM_HEALTH_CHECK, 'current-user', 'all', 'Read-only OS, disk, memory and stopped-services report in the log.', 'Diagnostics'],
            'sfc-dism' => ['SFC + DISM Scan', self::SFC_DISM_SCAN, 'system', 'device', 'Repairs the component store and system files. Allow a long timeout.', 'Diagnostics'],
            'ultraviewer-credentials' => ['Read UltraViewer ID/Password', self::READ_ULTRAVIEWER_CREDENTIALS, 'current-user', 'device', 'Read-only: reports the current UltraViewer ID and password so the Remote button can open a session.', 'Diagnostics'],
            'disk-health' => ['Disk Health Check', self::DISK_HEALTH, 'current-user', 'all', 'Read-only physical disk and volume health report in the log.', 'Diagnostics'],
            'battery-health' => ['Battery Health Report', self::BATTERY_HEALTH, 'current-user', 'all', 'Read-only: writes a powercfg battery report and logs the charge state.', 'Diagnostics'],
            'restart-audio' => ['Restart Audio Service', self::RESTART_AUDIO, 'system', 'device', 'Restarts Audiosrv and AudioEndpointBuilder. Fixes sound gone after an update.', 'Maintenance'],
            'enable-rdp' => ['Enable Remote Desktop', self::ENABLE_RDP, 'system', 'device', 'Allows incoming RDP and opens its firewall group. Windows Pro/Enterprise only - Home cannot host it.', 'Remote'],
            'bitlocker-suspend' => ['BitLocker: Suspend (1 reboot)', self::SUSPEND_BITLOCKER, 'system', 'device', 'Temporarily suspends BitLocker for one reboot - use before BIOS/firmware updates. Protection returns automatically.', 'Security'],
            'bitlocker-off' => ['BitLocker: Turn Off', self::DISABLE_BITLOCKER, 'system', 'device', 'Starts decrypting the system drive. The disk is unprotected once it completes - prefer Suspend for maintenance.', 'Security'],
            'disable-rdp' => ['Disable Remote Desktop', self::DISABLE_RDP, 'system', 'all', 'Turns incoming RDP off and closes its firewall rules.', 'Remote'],
        ];

        return collect($definitions)->mapWithKeys(fn (array $preset, string $key) => [
            $key => [
                'label' => $preset[0],
                'body' => $preset[1],
                'runAs' => $preset[2],
                'target' => $preset[3],
                'notes' => $preset[4],
                'section' => $preset[5],
                'workingDir' => 'C:\\Temp\\Scripts',
            ],
        ])->all();
    }

    /** Disk and system-file verification; allow a long timeout for this one. */
    public const SFC_DISM_SCAN = self::SILENT_HEADER.<<<'PS'

if (-not (Test-Admin)) { Write-Log 'FAIL: administrator privileges required.'; exit 1 }
try {
    DISM.exe /Online /Cleanup-Image /AnalyzeComponentStore | Out-Null
    DISM.exe /Online /Cleanup-Image /StartComponentCleanup | Out-Null
    $result = sfc.exe /scannow 2>&1
    Write-Log ('SFC: ' + ($result -join ' '))
    exit 0
} catch {
    Write-Log ('FAIL: ' + $_.Exception.Message)
    exit 1
}
PS;

    /**
     * Read the UltraViewer ID and the password currently shown by the running
     * client. The password changes on every start, so it must be read on demand
     * at the moment an operator clicks Remote - it cannot be stored in advance.
     *
     * If the client is not running it is launched first: a closed UltraViewer
     * has no window to read and no fresh ID/password. Three sources are then
     * tried - the values visible in the window, the HKCU settings key, and the
     * user configuration folder. Raw findings are logged too, because
     * UltraViewer changes where it keeps them between versions.
     */
    public const READ_ULTRAVIEWER_CREDENTIALS = <<<'PS'
$ErrorActionPreference = 'Stop'
Add-Type @"
using System;
using System.Text;
using System.Collections.Generic;
using System.Runtime.InteropServices;
public static class UvWindow {
    public delegate bool EnumProc(IntPtr h, IntPtr p);
    [DllImport("user32.dll")] public static extern bool EnumWindows(EnumProc cb, IntPtr p);
    [DllImport("user32.dll")] public static extern bool EnumChildWindows(IntPtr parent, EnumProc cb, IntPtr p);
    [DllImport("user32.dll", CharSet=CharSet.Unicode)] public static extern int GetWindowText(IntPtr h, StringBuilder s, int max);
    [DllImport("user32.dll")] public static extern uint GetWindowThreadProcessId(IntPtr h, out uint pid);
    public static string Text(IntPtr h) { var s = new StringBuilder(512); GetWindowText(h, s, s.Capacity); return s.ToString(); }
}
"@

$script:findings = @()
$uvIds = @()
$script:seen = New-Object 'System.Collections.Generic.HashSet[string]'

# Find the desktop app. UltraViewer is a per-user GUI program: when nobody has
# opened it yet there is no window to read an ID from, so start it here and wait
# for its window before enumerating controls.
function Find-UltraViewerExe {
    $paths = @(
        (Join-Path ${env:ProgramFiles(x86)} 'UltraViewer\UltraViewer_Desktop.exe'),
        (Join-Path $env:ProgramFiles 'UltraViewer\UltraViewer_Desktop.exe'),
        (Join-Path $env:LOCALAPPDATA 'UltraViewer\UltraViewer_Desktop.exe')
    )
    foreach ($candidate in $paths) {
        if ($candidate -and (Test-Path -LiteralPath $candidate)) { return $candidate }
    }
    $keys = @(
        'HKLM:\SOFTWARE\WOW6432Node\Microsoft\Windows\CurrentVersion\Uninstall\UltraViewer_is1',
        'HKLM:\SOFTWARE\Microsoft\Windows\CurrentVersion\Uninstall\UltraViewer_is1',
        'HKCU:\SOFTWARE\Microsoft\Windows\CurrentVersion\Uninstall\UltraViewer_is1'
    )
    foreach ($key in $keys) {
        if (-not (Test-Path -LiteralPath $key)) { continue }
        $location = (Get-ItemProperty -LiteralPath $key -ErrorAction SilentlyContinue).InstallLocation
        if ($location) {
            $candidate = Join-Path $location 'UltraViewer_Desktop.exe'
            if (Test-Path -LiteralPath $candidate) { return $candidate }
        }
    }
    return $null
}

$script:uvPids = @(Get-Process -Name 'UltraViewer*' -ErrorAction SilentlyContinue | Select-Object -ExpandProperty Id)
$uvExe = Find-UltraViewerExe

if ($script:uvPids.Count -eq 0 -and $uvExe) {
    try {
        Start-Process -FilePath $uvExe
        for ($attempt = 0; $attempt -lt 30; $attempt++) {
            Start-Sleep -Milliseconds 500
            $script:uvPids = @(Get-Process -Name 'UltraViewer*' -ErrorAction SilentlyContinue | Select-Object -ExpandProperty Id)
            if ($script:uvPids.Count -gt 0) { break }
        }
        # Give the UI a moment to paint its ID/password controls.
        Start-Sleep -Seconds 2
    } catch {
        $script:findings += "AUTO_START_FAILED: $($_.Exception.Message)"
    }
}

if ($script:uvPids.Count -gt 0) {
    $topCb = [UvWindow+EnumProc] {
        param($h, $p)
        $procId = [uint32]0
        [void][UvWindow]::GetWindowThreadProcessId($h, [ref]$procId)
        if ($script:uvPids -notcontains [int]$procId) { return $true }
        $text = [UvWindow]::Text($h)
        if ($text -and $script:seen.Add($text)) { $script:findings += "WINDOW: $text" }
        $childCb = [UvWindow+EnumProc] {
            param($ch, $cp)
            $t = [UvWindow]::Text($ch)
            if ($t -and $script:seen.Add($t)) { $script:findings += "CONTROL: $t" }
            return $true
        }
        [void][UvWindow]::EnumChildWindows($h, $childCb, [IntPtr]::Zero)
        return $true
    }
    [void][UvWindow]::EnumWindows($topCb, [IntPtr]::Zero)
}

foreach ($path in @('HKCU:\Software\UltraViewer', 'HKCU:\Software\DucFabulous\UltraViewer')) {
    if (Test-Path -LiteralPath $path) {
        $item = Get-ItemProperty -LiteralPath $path
        foreach ($name in $item.PSObject.Properties.Name) {
            if ($name -like 'PS*') { continue }
            $value = $item.$name
            $findings += "REG: $name=$value"
            if ($name -match 'id' -and "$value" -match '^\d{5,12}$') { $uvIds += "$value" }
            if ($name -match 'pass|pwd|key' -and "$value" -ne '') { $findings += "PASSWORD_CANDIDATE: $value" }
        }
    }
}

$configDir = Join-Path $env:APPDATA 'UltraViewer'
if (Test-Path -LiteralPath $configDir) {
    Get-ChildItem -LiteralPath $configDir -File -Recurse -ErrorAction SilentlyContinue |
        Where-Object { $_.Length -lt 200000 } |
        ForEach-Object {
            $content = Get-Content -LiteralPath $_.FullName -Raw -ErrorAction SilentlyContinue
            if ($content) {
                $findings += "FILE: $($_.Name) => $($content.Substring(0, [Math]::Min(500, $content.Length)))"
                if ($content -match '(?i)(?:id|partner)[^0-9]{0,12}([0-9]{6,12})') { $uvIds += $Matches[1] }
            }
        }
}

foreach ($line in @($findings)) {
    if ($line -match '(?<!\d)([0-9]{8,10})(?!\d)') { $uvIds += $Matches[1] }
}

$id = ($uvIds | Where-Object { $_ } | Sort-Object Length -Descending | Select-Object -First 1)
$passwordCandidates = @()
foreach ($line in @($findings)) {
    if ($line -match 'PASSWORD_CANDIDATE:\s*(.+)$') { $passwordCandidates += $Matches[1].Trim() }
}
$password = ($passwordCandidates | Where-Object { $_ } | Select-Object -First 1)

# The ID/password controls are owner-drawn in some builds, but when their text
# is readable it is the freshest source: UltraViewer rotates the password every
# time it starts, while a registry copy can be stale. Registry candidates stay
# first, these fill the gap when the registry has nothing.
foreach ($line in @($findings)) {
    if ($line -match '^(?:CONTROL|WINDOW):\s*([A-Za-z0-9]{4,12})$') {
        $token = $Matches[1]
        if ($token -ne "$id" -and $token -notmatch '^\d+$') { $passwordCandidates += $token }
    }
}
if (-not $password) { $password = ($passwordCandidates | Where-Object { $_ } | Select-Object -First 1) }

# Session context. EnumWindows only sees windows of its own session, so when
# the agent command runs as a service (session 0) and UltraViewer runs on the
# logged-in desktop (session 1+) the window scan is silently empty. Printing
# both session ids is what tells "no window" apart from "wrong session".
$agentSession = (Get-Process -Id $PID -ErrorAction SilentlyContinue).SessionId
$uvSessions = @($script:uvPids | ForEach-Object { (Get-Process -Id $_ -ErrorAction SilentlyContinue).SessionId }) | Sort-Object -Unique

Write-Output "UV_SESSION=$agentSession"
Write-Output "UV_UV_SESSIONS=$($uvSessions -join ',')"

Write-Output "UV_ID=$id"
Write-Output "UV_PASS=$password"
Write-Output "UV_FOUND=$($script:uvPids.Count) UltraViewer process(es)"
foreach ($line in ($findings | Select-Object -First 60)) { Write-Output "UV_RAW=$line" }
exit 0
PS;
}
