using System;
using System.Diagnostics;
using System.IO;
using System.Net.Http;
using System.Net.Http.Headers;
using System.Runtime.InteropServices;
using System.Security.Cryptography;
using System.Text;
using System.Text.Json;

namespace TrackerAgent;

/// <summary>
/// Gap 2: start <c>tracker-remote-engine.exe</c> in the interactive user
/// session so Graphics Capture can see the desktop the operator is using.
/// </summary>
/// <remarks>
/// The SYSTEM daemon cannot capture an interactive desktop. When this process
/// is elevated (the resident daemon), the engine is launched with
/// CreateProcessAsUser against the active console session. When this process
/// is already the tray in that session, a normal Process.Start is enough.
/// The long-lived REMOTE_GATEWAY_SECRET never lands on the device: the payload
/// carries a short-lived engine token the gateway verifies on connect.
/// </remarks>
internal static class RemoteEngineLauncher
{
    internal const string EngineFileName = "tracker-remote-engine.exe";

    /// <summary>Absolute path of the sidecar next to the agent, or null.</summary>
    internal static string? FindEngineExe()
    {
        foreach (var dir in CandidateDirs())
        {
            var path = Path.Combine(dir, EngineFileName);
            if (File.Exists(path))
            {
                return path;
            }
        }

        return null;
    }

    /// <summary>True when the sidecar is present and can be advertised.</summary>
    internal static bool IsAvailable() => FindEngineExe() is not null;

    /// <summary>
    /// Run the <c>remote_engine</c> inbox command: spawn the sidecar and ack.
    /// Returns the process exit wait code convention used by script handlers
    /// (0 = launched, non-zero = failed before launch).
    /// </summary>
    internal static int RunCommand(string serverUrl, string token, long commandId, JsonElement cmd)
    {
        try
        {
            if (!cmd.TryGetProperty("payload", out var payload) || payload.ValueKind != JsonValueKind.Object)
            {
                Api.Ack(serverUrl, token, commandId, "failed", new Dictionary<string, string>
                {
                    ["message"] = "remote_engine payload was missing.",
                });
                return 1;
            }

            var session = ReadString(payload, "session");
            var engineToken = ReadString(payload, "token");
            var gateway = ReadString(payload, "gateway");
            var device = ReadString(payload, "device");
            // Default true (view-only) when the key is missing — control must
            // be an explicit ask, never an accidental omission.
            var viewOnly = true;
            if (payload.TryGetProperty("view_only", out var vo)
                && vo.ValueKind is JsonValueKind.True or JsonValueKind.False)
            {
                viewOnly = vo.GetBoolean();
            }

            if (string.IsNullOrWhiteSpace(session)
                || string.IsNullOrWhiteSpace(engineToken)
                || string.IsNullOrWhiteSpace(gateway)
                || string.IsNullOrWhiteSpace(device))
            {
                Api.Ack(serverUrl, token, commandId, "failed", new Dictionary<string, string>
                {
                    ["message"] = "remote_engine payload is incomplete (session/token/gateway/device).",
                });
                return 1;
            }

            // SYSTEM daemon leaves interactive starts to the tray when one is up,
            // so Graphics Capture and CreateProcessAsUser do not race.
            if (IsLikelySessionZero() && IsInteractiveTrayAlive())
            {
                AgentLog.Write($"remote_engine #{commandId}: tray is alive; leaving it for the tray.");
                return 2;
            }

            var engineUrl = ReadString(payload, "engine_url");
            var engineSha = ReadString(payload, "engine_sha256");

            Api.ReportProgress(serverUrl, token, commandId, 10, "Ensuring Rust Remote engine...");
            if (!EnsureEngine(serverUrl, token, engineUrl, engineSha, out var exe, out var ensureDetail))
            {
                Api.Ack(serverUrl, token, commandId, "failed", new Dictionary<string, string>
                {
                    ["message"] = ensureDetail,
                });
                return 1;
            }

            Api.ReportProgress(serverUrl, token, commandId, 40, "Starting Rust Remote engine...");

            if (string.IsNullOrWhiteSpace(exe) || !File.Exists(exe))
            {
                Api.Ack(serverUrl, token, commandId, "failed", new Dictionary<string, string>
                {
                    ["message"] = "Rust Remote engine path is missing after ensure.",
                });
                return 1;
            }

            var args = BuildArguments(session, engineToken, gateway, device, viewOnly);
            if (!TryLaunch(exe, args, out var detail))
            {
                Api.Ack(serverUrl, token, commandId, "failed", new Dictionary<string, string>
                {
                    ["message"] = detail,
                });
                return 1;
            }

            Api.Ack(serverUrl, token, commandId, "done", new Dictionary<string, string>
            {
                ["message"] = detail,
            });
            return 0;
        }
        catch (Exception ex)
        {
            AgentLog.Write($"remote_engine failed: {ex.Message}");
            Api.Ack(serverUrl, token, commandId, "failed", new Dictionary<string, string>
            {
                ["message"] = "Could not start the Rust Remote engine: " + ex.Message,
            });
            return 1;
        }
    }

    /// <summary>
    /// Download the centrally published engine into InstallDir when missing or
    /// the SHA does not match. Same idea as AutoUpdater for TrackerAgent.exe.
    /// </summary>
    internal static bool EnsureEngine(
        string serverUrl,
        string token,
        string? engineUrl,
        string? expectedSha256,
        out string? exePath,
        out string detail)
    {
        exePath = FindEngineExe();
        if (exePath is not null
            && !string.IsNullOrWhiteSpace(expectedSha256)
            && FileSha256(exePath).Equals(expectedSha256, StringComparison.OrdinalIgnoreCase))
        {
            detail = "Engine already current.";
            return true;
        }

        if (exePath is not null && string.IsNullOrWhiteSpace(expectedSha256))
        {
            detail = "Engine present (no hash to verify).";
            return true;
        }

        var url = !string.IsNullOrWhiteSpace(engineUrl)
            ? engineUrl
            : $"{serverUrl.TrimEnd('/')}/agent/engine/download";

        Directory.CreateDirectory(InstallCheck.InstallDir);
        var target = Path.Combine(InstallCheck.InstallDir, EngineFileName);
        var staging = Path.Combine(InstallCheck.InstallDir, "_new_" + EngineFileName);

        try
        {
            if (File.Exists(staging))
            {
                File.Delete(staging);
            }

            using var req = new HttpRequestMessage(HttpMethod.Get, url);
            if (!string.IsNullOrWhiteSpace(token))
            {
                req.Headers.Authorization = new AuthenticationHeaderValue("Bearer", token);
            }

            using var http = new HttpClient { Timeout = TimeSpan.FromMinutes(5) };
            using var resp = http.Send(req, HttpCompletionOption.ResponseHeadersRead);
            if (!resp.IsSuccessStatusCode)
            {
                detail = $"Engine download HTTP {(int)resp.StatusCode}. Publish tracker-remote-engine.exe on Agent → Releases.";
                return false;
            }

            using (var input = resp.Content.ReadAsStream())
            using (var output = File.Create(staging))
            {
                input.CopyTo(output);
            }

            var got = FileSha256(staging);
            if (!string.IsNullOrWhiteSpace(expectedSha256)
                && !got.Equals(expectedSha256, StringComparison.OrdinalIgnoreCase))
            {
                try { File.Delete(staging); } catch { }
                detail = "Engine SHA-256 mismatch after download. Re-publish the engine on the server.";
                return false;
            }

            // Stop a running copy so the file is not locked.
            foreach (var proc in Process.GetProcessesByName(Path.GetFileNameWithoutExtension(EngineFileName)))
            {
                try
                {
                    proc.Kill(entireProcessTree: true);
                    proc.WaitForExit(5000);
                }
                catch { }
                finally { proc.Dispose(); }
            }

            if (File.Exists(target))
            {
                File.Delete(target);
            }

            File.Move(staging, target);
            exePath = target;
            detail = "Engine downloaded to " + target;
            return true;
        }
        catch (Exception ex)
        {
            try { if (File.Exists(staging)) File.Delete(staging); } catch { }
            detail = "Engine download failed: " + ex.Message;
            return false;
        }
    }

    private static string FileSha256(string path)
    {
        using var stream = File.OpenRead(path);
        var hash = SHA256.HashData(stream);
        return Convert.ToHexString(hash).ToLowerInvariant();
    }

    /// <summary>True when a non-daemon TrackerAgent is running in a user session.</summary>
    internal static bool IsInteractiveTrayAlive()
    {
        foreach (var proc in Process.GetProcessesByName("TrackerAgent"))
        {
            try
            {
                using var mgmt = new System.Management.ManagementObjectSearcher(
                    $"SELECT CommandLine FROM Win32_Process WHERE ProcessId = {proc.Id}");
                foreach (var o in mgmt.Get())
                {
                    var cmd = o["CommandLine"]?.ToString() ?? string.Empty;
                    if (!cmd.Contains("--daemon", StringComparison.OrdinalIgnoreCase))
                    {
                        return true;
                    }
                }
            }
            catch { }
            finally { proc.Dispose(); }
        }

        return false;
    }

    internal static string BuildArguments(
        string session,
        string engineToken,
        string gateway,
        string device,
        bool viewOnly)
    {
        var sb = new StringBuilder();
        sb.Append("--session ").Append(Quote(session));
        sb.Append(" --token ").Append(Quote(engineToken));
        sb.Append(" --gateway ").Append(Quote(gateway));
        sb.Append(" --device ").Append(Quote(device));
        if (viewOnly)
        {
            sb.Append(" --view-only");
        }

        return sb.ToString();
    }

    private static IEnumerable<string> CandidateDirs()
    {
        var seen = new HashSet<string>(StringComparer.OrdinalIgnoreCase);
        var dirs = new List<string>();

        void Collect(string? path)
        {
            if (string.IsNullOrWhiteSpace(path))
            {
                return;
            }

            try
            {
                var full = Path.GetFullPath(path);
                if (seen.Add(full))
                {
                    dirs.Add(full);
                }
            }
            catch
            {
                // Bad path from the environment — skip.
            }
        }

        try
        {
            var self = Environment.ProcessPath;
            if (!string.IsNullOrWhiteSpace(self))
            {
                Collect(Path.GetDirectoryName(self));
            }
        }
        catch
        {
            // ignore
        }

        Collect(InstallCheck.InstallDir);

        // SYSTEM daemon LocalAppData is not the interactive user's. Walk the
        // same install folder the tray uses when a user profile is known.
        try
        {
            var users = Environment.GetFolderPath(Environment.SpecialFolder.UserProfile);
            var parent = Directory.GetParent(users)?.FullName;
            if (!string.IsNullOrWhiteSpace(parent) && Directory.Exists(parent))
            {
                foreach (var profile in Directory.EnumerateDirectories(parent))
                {
                    Collect(Path.Combine(profile, "AppData", "Local", "TRACKER"));
                }
            }
        }
        catch
        {
            // Best effort only — FindEngineExe still checks InstallDir/self.
        }

        return dirs;
    }

    private static bool TryLaunch(string exe, string arguments, out string detail)
    {
        // Session 0 (SYSTEM daemon) cannot capture the interactive desktop —
        // hop into the signed-in console session. The tray is already there.
        if (!IsLikelySessionZero())
        {
            Process.Start(new ProcessStartInfo
            {
                FileName = exe,
                Arguments = arguments,
                UseShellExecute = false,
                WorkingDirectory = Path.GetDirectoryName(exe) ?? InstallCheck.InstallDir,
            });
            detail = "Rust Remote engine started in the current session.";
            return true;
        }

        return TryLaunchInActiveSession(exe, arguments, out detail);
    }

    /// <summary>
    /// Session 0 is services. Graphics Capture needs a real console session.
    /// </summary>
    private static bool IsLikelySessionZero()
    {
        try
        {
            using var current = Process.GetCurrentProcess();
            // SessionId 0 is services; interactive users are 1+.
            return current.SessionId == 0;
        }
        catch
        {
            return AgentRunner.IsProcessElevated();
        }
    }

    private static bool TryLaunchInActiveSession(string exe, string arguments, out string detail)
    {
        var sessionId = WTSGetActiveConsoleSessionId();
        if (sessionId == 0xFFFFFFFF)
        {
            detail = "No interactive Windows session is logged on. Sign in on the device, then retry Rust Remote.";
            return false;
        }

        if (!WTSQueryUserToken(sessionId, out var userToken))
        {
            detail = "Could not open the interactive user token (is somebody signed in?). Sign in on the device, then retry.";
            return false;
        }

        try
        {
            var commandLine = new StringBuilder();
            commandLine.Append('"').Append(exe).Append('"').Append(' ').Append(arguments);
            var si = new STARTUPINFO
            {
                cb = Marshal.SizeOf<STARTUPINFO>(),
                lpDesktop = "winsta0\\default",
            };

            if (!CreateProcessAsUser(
                    userToken,
                    exe,
                    commandLine.ToString(),
                    IntPtr.Zero,
                    IntPtr.Zero,
                    false,
                    0x00000020, // CREATE_NEW_CONSOLE
                    IntPtr.Zero,
                    Path.GetDirectoryName(exe),
                    ref si,
                    out var pi))
            {
                detail = "CreateProcessAsUser failed (Win32 " + Marshal.GetLastWin32Error() + ").";
                return false;
            }

            CloseHandle(pi.hProcess);
            CloseHandle(pi.hThread);
            detail = "Rust Remote engine started in the interactive user session.";
            return true;
        }
        finally
        {
            CloseHandle(userToken);
        }
    }

    private static string? ReadString(JsonElement payload, string name)
    {
        if (!payload.TryGetProperty(name, out var value) || value.ValueKind != JsonValueKind.String)
        {
            return null;
        }

        return value.GetString();
    }

    private static string Quote(string value)
    {
        // Engine tokens are base64url.hex; still quote so a future format change
        // cannot break CreateProcess command-line parsing.
        if (value.IndexOfAny([' ', '"']) < 0)
        {
            return value;
        }

        return "\"" + value.Replace("\"", "\\\"", StringComparison.Ordinal) + "\"";
    }

    [DllImport("kernel32.dll")]
    private static extern uint WTSGetActiveConsoleSessionId();

    [DllImport("wtsapi32.dll", SetLastError = true)]
    private static extern bool WTSQueryUserToken(uint sessionId, out IntPtr phToken);

    [DllImport("advapi32.dll", SetLastError = true, CharSet = CharSet.Unicode)]
    private static extern bool CreateProcessAsUser(
        IntPtr hToken,
        string? lpApplicationName,
        string lpCommandLine,
        IntPtr lpProcessAttributes,
        IntPtr lpThreadAttributes,
        bool bInheritHandles,
        uint dwCreationFlags,
        IntPtr lpEnvironment,
        string? lpCurrentDirectory,
        ref STARTUPINFO lpStartupInfo,
        out PROCESS_INFORMATION lpProcessInformation);

    [DllImport("kernel32.dll", SetLastError = true)]
    private static extern bool CloseHandle(IntPtr hObject);

    [StructLayout(LayoutKind.Sequential, CharSet = CharSet.Unicode)]
    private struct STARTUPINFO
    {
        public int cb;
        public string lpReserved;
        public string lpDesktop;
        public string lpTitle;
        public int dwX;
        public int dwY;
        public int dwXSize;
        public int dwYSize;
        public int dwXCountChars;
        public int dwYCountChars;
        public int dwFillAttribute;
        public int dwFlags;
        public short wShowWindow;
        public short cbReserved2;
        public IntPtr lpReserved2;
        public IntPtr hStdInput;
        public IntPtr hStdOutput;
        public IntPtr hStdError;
    }

    [StructLayout(LayoutKind.Sequential)]
    private struct PROCESS_INFORMATION
    {
        public IntPtr hProcess;
        public IntPtr hThread;
        public int dwProcessId;
        public int dwThreadId;
    }
}
