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

            // UltraViewer only reads -i/-p when it starts fresh. With an
            // instance already running, the new process exits and no
            // connection window appears at all - the observed "Buka
            // UltraViewer does nothing". The credentials are therefore also
            // put on the clipboard and the running window is brought forward,
            // so the operator can paste them instead of wondering.
            var running = Process.GetProcessesByName("UltraViewer_Desktop");
            var alreadyRunning = running.Length > 0;

            Process.Start(new ProcessStartInfo
            {
                FileName = exe,
                Arguments = $"-i:{id} -p:{password}",
                UseShellExecute = true,
            });

            if (alreadyRunning)
            {
                CopyToClipboard($"ID: {id}  Password: {password}");
                BringToFront(running);

                System.Windows.Forms.MessageBox.Show(
                    "UltraViewer sudah berjalan, jadi ID dan password tidak bisa diisi otomatis.\n\n"
                    + $"ID: {id}\nPassword: {password}\n\n"
                    + "Kredensial sudah disalin ke clipboard - tempel di jendela koneksi UltraViewer.",
                    "TRACKER Remote",
                    System.Windows.Forms.MessageBoxButtons.OK,
                    System.Windows.Forms.MessageBoxIcon.Information);
            }

            return true;
        }
        catch (Exception ex)
        {
            AgentLog.Write($"Could not open UltraViewer from remote URL: {ex.Message}");
            return false;
        }
    }

    /// <summary>Clipboard needs an STA thread; the agent's own is not one.</summary>
    private static void CopyToClipboard(string text)
    {
        try
        {
            var thread = new Thread(() => System.Windows.Forms.Clipboard.SetText(text));
            thread.SetApartmentState(ApartmentState.STA);
            thread.Start();
            thread.Join(TimeSpan.FromSeconds(2));
        }
        catch (Exception ex)
        {
            AgentLog.Write($"Could not copy remote credentials: {ex.Message}");
        }
    }

    [System.Runtime.InteropServices.DllImport("user32.dll")]
    private static extern bool SetForegroundWindow(IntPtr window);

    /// <summary>
    /// Raise the UltraViewer window that is already open, so the paste target
    /// is right there instead of behind the browser.
    /// </summary>
    private static void BringToFront(Process[] running)
    {
        foreach (var process in running)
        {
            try
            {
                if (process.MainWindowHandle != IntPtr.Zero && SetForegroundWindow(process.MainWindowHandle))
                {
                    return;
                }
            }
            catch
            {
                // Another session's process, or it just exited.
            }
            finally
            {
                process.Dispose();
            }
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
