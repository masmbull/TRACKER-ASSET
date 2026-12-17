using System.Diagnostics;
using System.IO;
using System.Net.Http;
using System.Net.Http.Headers;
using System.Threading;

namespace TrackerAgent;

public static class AutoUpdater
{
    // A 160 MB single-file build takes well over two minutes on a slow link.
    // The old timeout aborted the transfer and left the command stuck at 5%.
    private static readonly HttpClient Http = new() { Timeout = TimeSpan.FromMinutes(10) };

    public static bool CheckForUpdate(string serverUrl, string token, out string message)
    {
        message = "No update available.";
        string? tempPath = null;

        try
        {
            var currentExe = Environment.ProcessPath
                ?? Path.Combine(AppContext.BaseDirectory, "TrackerAgent.exe");

            if (!File.Exists(currentExe))
            {
                message = "The current agent executable could not be located.";
                return false;
            }

            var currentDir = Path.GetDirectoryName(currentExe)!;
            tempPath = Path.Combine(currentDir, $"_check_TrackerAgent_{Guid.NewGuid():N}.exe");
            var downloadUrl = $"{serverUrl.TrimEnd('/')}/agent/download";

            using (var req = new HttpRequestMessage(HttpMethod.Get, downloadUrl))
            {
                if (!string.IsNullOrWhiteSpace(token))
                {
                    req.Headers.Authorization = new AuthenticationHeaderValue("Bearer", token);
                }

                using var resp = Http.Send(req, HttpCompletionOption.ResponseHeadersRead);
                if (!resp.IsSuccessStatusCode)
                {
                    message = $"The update server rejected the check (HTTP {(int)resp.StatusCode}).";
                    return false;
                }

                // Same guard as PerformUpdate: a served build that is not newer
                // is not an update, and finding out by downloading all of it is
                // a 160 MB way to learn nothing.
                var installedVersion = FileVersionInfo.GetVersionInfo(currentExe).ProductVersion;
                var offeredVersion = resp.Headers.TryGetValues("X-Agent-Version", out var offered)
                    ? offered.FirstOrDefault()
                    : null;

                if (!string.IsNullOrWhiteSpace(offeredVersion) &&
                    !IsNewerBuild(offeredVersion, installedVersion))
                {
                    message = $"No newer build is available (server offers {offeredVersion}, installed {installedVersion ?? "unknown"}).";
                    return false;
                }

                using var stream = resp.Content.ReadAsStream();
                using var fs = new FileStream(tempPath, FileMode.Create, FileAccess.Write, FileShare.None);
                stream.CopyTo(fs);
            }

            var currentIdentity = InstallCheck.ReadBuildIdentity(currentExe);
            var latestIdentity = InstallCheck.ReadBuildIdentity(tempPath);

            if (string.IsNullOrWhiteSpace(latestIdentity))
            {
                message = "The downloaded update file is invalid or unreadable.";
                return false;
            }

            if (InstallCheck.IsSameBuild(currentIdentity, latestIdentity))
            {
                message = "No update is available for this device.";
                return false;
            }

            message = $"Update available: {InstallCheck.ReadVersion(tempPath)?.ToString() ?? latestIdentity}";
            return true;
        }
        catch (Exception ex)
        {
            message = $"Could not contact the update server. {ex.Message}";
            return false;
        }
        finally
        {
            if (!string.IsNullOrWhiteSpace(tempPath) && File.Exists(tempPath))
            {
                try { File.Delete(tempPath); }
                catch { }
            }
        }
    }

    /// <summary>
    /// Checks and executes self-update from the server's /agent/download endpoint.
    /// Spawns a background helper script, replaces the executable, and restarts.
    /// </summary>
    /// <param name="payloadUrl">
    /// Download URL supplied by the server in the command payload, if any. The
    /// "Update all" button sends one so the binary is pulled from the exact
    /// route the operator pointed at. This used to be ignored in favour of a
    /// hardcoded /agent/download, which made the payload decoration only.
    /// </param>
    /// <summary>Why the last PerformUpdate returned false. Shown in the fleet dialog.</summary>
    public static string LastError { get; private set; } = string.Empty;

    /// <summary>
    /// True when PerformUpdate succeeded because the installed build is already
    /// current — callers must not Environment.Exit / restart.
    /// </summary>
    public static bool LastWasNoOp { get; private set; }

    public static bool PerformUpdate(string serverUrl, string token, string? payloadUrl = null, Action<int, string>? onProgress = null)
    {
        LastError = string.Empty;
        LastWasNoOp = false;

        try
        {
            var currentExe = Environment.ProcessPath
                ?? Path.Combine(AppContext.BaseDirectory, "TrackerAgent.exe");

            if (!File.Exists(currentExe))
            {
                LastError = "Installed executable not found.";
                Console.Error.WriteLine($"[!] {LastError}");
                return false;
            }

            var currentDir = Path.GetDirectoryName(currentExe)!;
            // End every agent copy that belongs to this installation, not just
            // the ones in the folder this process runs from. A leftover copy in
            // a nested or sibling folder keeps its own exe open, and the next
            // attempt then updates that copy instead of the canonical one.
            var processRoot = AgentRunner.InstallRootFor(currentExe);
            // One staging name, not a fresh GUID per attempt: a failed swap used
            // to strand a 155 MB file each time, and the next attempt could not
            // resume into a differently named file anyway.
            var tempNewExe = Path.Combine(currentDir, "_new_TrackerAgent.exe");
            var updateScript = Path.Combine(currentDir, "_update_runner.bat");

            onProgress?.Invoke(5, "Downloading the new version...");

            // Prefer the URL the server sent with the command. Falling back to
            // /agent/download keeps --update (run by hand, no payload) working.
            var downloadUrl = !string.IsNullOrWhiteSpace(payloadUrl)
                ? payloadUrl
                : $"{serverUrl.TrimEnd('/')}/agent/download";
            Console.WriteLine($"[*] Downloading latest agent from: {downloadUrl}");

            var installedVersion = FileVersionInfo.GetVersionInfo(currentExe).ProductVersion;

            // A 160 MB transfer over a tunnel can end early ("response ended
            // prematurely"). Resume with Range requests instead of throwing the
            // whole download away; the server advertises Accept-Ranges.
            long expectedTotal = 0;
            var complete = false;
            var lastReport = 0;
            var lastReportAt = DateTime.UtcNow;

            for (var attempt = 1; attempt <= 12 && !complete; attempt++)
            {
                var offset = File.Exists(tempNewExe) ? new FileInfo(tempNewExe).Length : 0;

                try
                {
                    using var req = new HttpRequestMessage(HttpMethod.Get, downloadUrl);
                    if (!string.IsNullOrWhiteSpace(token))
                    {
                        req.Headers.Authorization = new AuthenticationHeaderValue("Bearer", token);
                    }
                    if (offset > 0)
                    {
                        req.Headers.Range = new RangeHeaderValue(offset, null);
                    }

                    using var resp = Http.Send(req, HttpCompletionOption.ResponseHeadersRead);

                    // The partial file belongs to an older build (its size can be
                    // past the end of the new one): Range is refused with 416.
                    // Throw the fragment away and start from zero instead of
                    // failing the update the operator cannot fix.
                    if (resp.StatusCode == System.Net.HttpStatusCode.RequestedRangeNotSatisfiable && offset > 0)
                    {
                        Console.Error.WriteLine("[!] Download range refused; restarting from zero.");
                        try { File.Delete(tempNewExe); } catch { }
                        expectedTotal = 0;
                        continue;
                    }

                    if (!resp.IsSuccessStatusCode)
                    {
                        LastError = $"Download HTTP {(int) resp.StatusCode} {resp.ReasonPhrase}.";
                        Console.Error.WriteLine($"[X] {LastError}");
                        return false;
                    }

                    // The server advertises the build it is sending. Check it
                    // before pulling ~160 MB: when the release registry lags the
                    // fleet (a laptop updated out-of-band runs 1.7.57 while the
                    // server still serves 1.7.55), the post-download check used
                    // to refuse the swap only after the whole transfer. An
                    // absent or empty header keeps the old behaviour; the
                    // post-download check stays as the safety net.
                    var offeredVersion = resp.Headers.TryGetValues("X-Agent-Version", out var offered)
                        ? offered.FirstOrDefault()
                        : null;

                    if (!string.IsNullOrWhiteSpace(offeredVersion) &&
                        !IsNewerBuild(offeredVersion, installedVersion))
                    {
                        // Already current (or newer): settle as success so Live
                        // Fleet does not show a red failure for a no-op update.
                        LastError = string.Empty;
                        LastWasNoOp = true;
                        Console.WriteLine($"[OK] Already on {installedVersion}; server offers {offeredVersion}. Nothing to install.");
                        onProgress?.Invoke(100, $"Already on {installedVersion}.");
                        return true;
                    }

                    var isPartial = resp.StatusCode == System.Net.HttpStatusCode.PartialContent;
                    var partLength = resp.Content.Headers.ContentLength ?? 0;
                    if (expectedTotal == 0)
                    {
                        expectedTotal = isPartial && resp.Content.Headers.ContentRange?.Length.HasValue == true
                            ? resp.Content.Headers.ContentRange.Length.Value
                            : offset + partLength;
                    }

                    using var stream = resp.Content.ReadAsStream();
                    using var fs = new FileStream(tempNewExe, offset > 0 ? FileMode.Append : FileMode.Create,
                        FileAccess.Write, FileShare.None);

                    var buffer = new byte[81920];
                    long copied = 0;
                    int read;

                    while ((read = stream.Read(buffer, 0, buffer.Length)) > 0)
                    {
                        fs.Write(buffer, 0, read);
                        copied += read;

                        if (onProgress == null)
                        {
                            continue;
                        }

                        var downloaded = offset + copied;
                        var pct = expectedTotal > 0
                            ? 5 + (int) (downloaded * 80 / expectedTotal)
                            : 5 + (int) Math.Min(80, downloaded / (2L * 1024 * 1024));
                        var now = DateTime.UtcNow;
                        if (pct >= lastReport + 5 || now - lastReportAt > TimeSpan.FromSeconds(10))
                        {
                            lastReport = Math.Max(lastReport, pct);
                            lastReportAt = now;
                            var detail = expectedTotal > 0 ? null : $" ({downloaded / 1024 / 1024} MB)";
                            onProgress(pct, "Downloading the new version…" + detail);
                        }
                    }

                    fs.Flush();
                    var onDisk = new FileInfo(tempNewExe).Length;
                    complete = expectedTotal == 0 || onDisk >= expectedTotal;

                    if (!complete)
                    {
                        Console.Error.WriteLine($"[!] Transfer ended at {onDisk}/{expectedTotal} bytes; resuming ({attempt}/{12}).");
                        Thread.Sleep(1000);
                    }
                }
                catch (Exception ex)
                {
                    var onDisk = File.Exists(tempNewExe) ? new FileInfo(tempNewExe).Length : 0;
                    Console.Error.WriteLine($"[!] Download interrupted at {onDisk} bytes ({ex.Message}); resuming ({attempt}/{12}).");
                    Thread.Sleep(1500);
                }
            }

            if (!complete)
            {
                LastError = "Download did not complete after 12 attempts.";
                Console.Error.WriteLine($"[X] {LastError}");
                return false;
            }

            var fi = new FileInfo(tempNewExe);
            if (fi.Length < 1024 * 50) // sanity check: at least 50KB
            {
                LastError = "Downloaded file is too small or corrupt.";
                Console.Error.WriteLine($"[X] {LastError}. Aborting update.");
                try { File.Delete(tempNewExe); } catch { }
                return false;
            }

            // A stale file on the server's persistent volume used to be served
            // without complaint: the agent swapped in an older build, acked
            // "done", and the tray still showed the old version. Refuse anything
            // that is not newer than the running exe.
            var downloadedVersion = FileVersionInfo.GetVersionInfo(tempNewExe).ProductVersion;
            if (! IsNewerBuild(downloadedVersion, installedVersion))
            {
                LastError = string.Empty;
                LastWasNoOp = true;
                Console.WriteLine($"[OK] Downloaded {downloadedVersion ?? "unknown"} is not newer than {installedVersion ?? "unknown"}; keeping installed build.");
                try { File.Delete(tempNewExe); } catch { }
                onProgress?.Invoke(100, $"Already on {installedVersion}.");
                return true;
            }

            // Download is the whole wait (160 MB), so report it complete before
            // the near-instant swap: an operator watching the bar sees it move
            // through download and finish, instead of sitting at 5% until the
            // process vanishes.
            onProgress?.Invoke(90, "Installing and restarting...");

            Console.WriteLine($"[OK] Downloaded new version ({fi.Length / 1024 / 1024:N1} MB). Preparing swap...");

            // The swap renames the running exe instead of deleting it.
            //
            // Windows refuses to delete a mapped image, but it allows the rename:
            // the running processes keep the renamed file open and the canonical
            // path is free for the new build. That removes the reason the old
            // runner had to kill the tray (and the daemon) before every update -
            // which is exactly how an updated machine ended with no tray icon
            // and, when the task could not be restarted, no agent at all.
            //
            // Bounded, and on failure it keeps the working exe and reports
            // "fallback" - never "no agent".
            //
            // The restart depends on who runs this: a SYSTEM daemon restarts its
            // task (a tray started from session 0 has no desktop and dies); a
            // user-session agent brings its tray back on the new build.
            var statusPath = Path.Combine(currentDir, $"_update_status_{Guid.NewGuid():N}.txt");
            // ping is used instead of `timeout`: with no console attached (the
            // launcher is hidden) `timeout` fails immediately with an input
            // redirection error, so the rename raced the still-running agent.
            var scriptContent = $@"@echo off
ping -n 4 127.0.0.1 >nul 2>&1
set ""TARGET={currentExe}""
set ""NEW={tempNewExe}""
set ""STATUS={statusPath}""
set ""OLD=%TARGET%.%RANDOM%.old""
set ""IS_SYSTEM=0""
for /f ""delims="" %%u in ('whoami') do if /i ""%%u""==""nt authority\system"" set ""IS_SYSTEM=1""
set /a tries=0

:retry
move /y ""%TARGET%"" ""%OLD%"" >nul 2>&1
if not exist ""%TARGET%"" goto install
set /a tries+=1
if %tries% geq 15 goto fallback
ping -n 2 127.0.0.1 >nul 2>&1
goto retry

:install
move /y ""%NEW%"" ""%TARGET%"" >nul 2>&1
if exist ""%TARGET%"" (echo swapped > ""%STATUS%"") else (echo failed > ""%STATUS%"")
goto launch

:fallback
rem Could not replace the exe. Keep the working one, but record the failure so
rem the caller does NOT ack this update as done while still running the old build.
rem NEW is kept: the next attempt resumes the download instead of re-fetching
rem 155 MB, and the startup sweep removes it when it goes stale.
echo fallback > ""%STATUS%""

:launch
if ""%IS_SYSTEM%""==""1"" (
    rem The task can stay ""Running"" after its process was ended, and /Run then
    rem refuses. /End first resets it so the daemon really comes back.
    schtasks /End /TN ""{AgentRunner.SystemTaskNameForRestart}"" >nul 2>&1
    schtasks /Run /TN ""{AgentRunner.SystemTaskNameForRestart}"" >nul 2>&1
) else (
    rem The old tray still runs from the renamed file and holds the tray mutex,
    rem so the new build would exit on start. End the user-session copies (a
    rem setup wizard from Downloads keeps the same name and is left alone),
    rem then start the new tray - the icon is gone for a second, not a day.
    powershell -NoProfile -WindowStyle Hidden -Command ""Get-CimInstance Win32_Process | Where-Object {{ $_.Name -eq 'TrackerAgent.exe' -and $_.ExecutablePath -like '{processRoot}\*' }} | ForEach-Object {{ Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }}""
    ping -n 3 127.0.0.1 >nul 2>&1
    if exist ""%TARGET%"" start """" ""%TARGET%""
)
del /f /q ""%OLD%"" >nul 2>&1
del /f /q ""%~f0"" >nul 2>&1
";
            File.WriteAllText(updateScript, scriptContent, System.Text.Encoding.ASCII);

            var startInfo = new ProcessStartInfo
            {
                FileName = updateScript,
                UseShellExecute = true,
                CreateNoWindow = true,
                WindowStyle = ProcessWindowStyle.Hidden
            };

            Process.Start(startInfo);

            // Do NOT wait for the swap here. The running agent holds its own exe
            // open, so the helper cannot delete it until this process exits -
            // and this process only exits after PerformUpdate reports success.
            // Waiting for the status file was a deadlock: every update acked
            // "failed" while the helper quietly kept the old build.
            // Returning now lets the caller ack and exit; the helper's initial
            // delay gives it time, then it swaps and launches the new build.
            // The fleet still sees the truth: the next heartbeat carries the
            // version that is actually running.
            Console.WriteLine("[OK] New build downloaded; swap runner started.");
            return true;
        }
        catch (Exception ex)
        {
            LastError = ex.Message;
            Console.Error.WriteLine($"[X] Auto-update failed: {LastError}");
            return false;
        }
    }

    /// <summary>
    /// ProductVersion carries a "+git hash" suffix. Compare only the numeric
    /// part. An unreadable version leaves the old behaviour intact rather than
    /// blocking an update on a machine whose exe lacks version metadata.
    /// </summary>
    internal static bool IsNewerBuild(string? candidate, string? installed)
    {
        static Version? Parse(string? value)
        {
            if (string.IsNullOrWhiteSpace(value)) return null;

            return Version.TryParse(value.Split('+')[0].Trim(), out var parsed) ? parsed : null;
        }

        var downloaded = Parse(candidate);
        var running = Parse(installed);

        return downloaded is null || running is null || downloaded > running;
    }
}

