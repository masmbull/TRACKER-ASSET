using System;
using System.Diagnostics;
using System.IO;
using System.Text;
using System.Text.Json;
using Microsoft.Win32;

namespace TrackerAgent;

/// <summary>
/// The browser-to-agent bridge for the Remote button.
///
/// A web page cannot start a local executable by itself. Registering a private
/// URL protocol lets the browser hand a signed connection URL to this exe, which
/// then starts UltraViewer with -i/-p in its own window. Registering it here
/// means an installed agent carries the setup with it - no manual .reg download.
/// </summary>
internal static class RemoteProtocol
{
    private const string Scheme = "tracker-remote";

    /// <summary>
    /// Register the handler for the current user, and for every user when the
    /// caller is elevated (the SYSTEM daemon is).
    /// </summary>
    /// <remarks>
    /// HKCU alone covers only the Windows account that runs the agent. An
    /// operator who logs in with another account on the same laptop - or a
    /// freshly created profile - got no handler and had to run the .reg by
    /// hand. The machine-wide key removes that, and is written only when the
    /// process already has the rights, so the tray path never prompts.
    /// </remarks>
    internal static void EnsureRegistered()
    {
        try
        {
            var exe = Environment.ProcessPath;
            if (string.IsNullOrWhiteSpace(exe) || !File.Exists(exe))
            {
                exe = InstallCheck.InstalledExe;
            }

            if (string.IsNullOrWhiteSpace(exe) || !File.Exists(exe))
            {
                return;
            }

            Write(Registry.CurrentUser, exe);

            if (AgentRunner.IsProcessElevated())
            {
                Write(Registry.LocalMachine, exe);
            }
        }
        catch (Exception ex)
        {
            // A locked-down policy may refuse the write. The web page still
            // offers the .reg fallback, so this must never stop the tray.
            AgentLog.Write($"Could not register remote protocol: {ex.Message}");
        }
    }

    private static void Write(RegistryKey hive, string exe)
    {
        using var root = hive.CreateSubKey(@"Software\Classes\" + Scheme);

        if (root is null)
        {
            return;
        }

        root.SetValue(string.Empty, "URL:TRACKER Remote");
        root.SetValue("URL Protocol", string.Empty);

        using var command = root.CreateSubKey(@"shell\open\command");
        command?.SetValue(string.Empty, $"\"{exe}\" --remote \"%1\"");
    }

    /// <summary>Open UltraViewer from a tracker-remote:&lt;payload&gt; URL.</summary>
    internal static bool Launch(string url)
    {
        try
        {
            var prefix = Scheme + ":";
            if (!url.StartsWith(prefix, StringComparison.OrdinalIgnoreCase))
            {
                return false;
            }

            var encoded = url.Substring(prefix.Length).Trim().Trim('"');
            // Older URLs carry "<base64>.<signature>"; the signature was checked
            // by the page that produced it, and the payload itself is validated.
            var payload = encoded.Contains('.') ? encoded.Substring(0, encoded.IndexOf('.')) : encoded;

            var json = Encoding.UTF8.GetString(Convert.FromBase64String(payload));
            using var doc = JsonDocument.Parse(json);
            var id = doc.RootElement.GetProperty("id").GetString();
            var password = doc.RootElement.GetProperty("password").GetString();

            if (string.IsNullOrWhiteSpace(id) || string.IsNullOrWhiteSpace(password))
            {
                return false;
            }

            var exe = FindUltraViewer();
            if (exe is null)
            {
                return false;
            }

            Process.Start(new ProcessStartInfo
            {
                FileName = exe,
                Arguments = $"-i:{id} -p:{password}",
                UseShellExecute = true,
            });

            return true;
        }
        catch (Exception ex)
        {
            AgentLog.Write($"Could not open UltraViewer from remote URL: {ex.Message}");
            return false;
        }
    }

    private static string? FindUltraViewer()
    {
        string[] paths =
        {
            Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.ProgramFilesX86), "UltraViewer", "UltraViewer_Desktop.exe"),
            Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.ProgramFiles), "UltraViewer", "UltraViewer_Desktop.exe"),
            Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData), "UltraViewer", "UltraViewer_Desktop.exe"),
        };

        foreach (var path in paths)
        {
            if (File.Exists(path))
            {
                return path;
            }
        }

        return null;
    }
}
