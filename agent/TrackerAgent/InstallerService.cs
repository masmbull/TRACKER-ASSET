using System.Diagnostics;
using System.IO;
using System.Linq;

namespace TrackerAgent;

/// <summary>
/// Standard installer sequence: check whether the agent is running, read its
/// version, stop an older build, clean leftovers, then copy the new build in.
/// Mirrors what a typical Windows installer does when launched on a machine
/// that already has an older version present.
/// </summary>
public static class InstallerService
{
    public const string ProcessName = "TrackerAgent";

    /// <summary>Every TrackerAgent process currently alive on this machine.</summary>
    public static IEnumerable<Process> RunningProcesses()
    {
        try
        {
            return Process.GetProcessesByName(ProcessName);
        }
        catch
        {
            return Enumerable.Empty<Process>();
        }
    }

    /// <summary>True when any TrackerAgent process is alive.</summary>
    public static bool IsRunning() => RunningProcesses().Any(p => !p.HasExited);

    /// <summary>Version of a running agent (numeric part only, e.g. 1.7.2), or null.</summary>
    public static Version? RunningVersion()
    {
        foreach (var proc in RunningProcesses())
        {
            try
            {
                var file = proc.MainModule?.FileName;
                if (string.IsNullOrWhiteSpace(file)) continue;
                return InstallCheck.ReadVersion(file);
            }
            catch { }
        }
        return null;
    }

    /// <summary>Build identity of a running agent, or null.</summary>
    public static string? RunningBuildIdentity()
    {
        foreach (var proc in RunningProcesses())
        {
            try
            {
                var file = proc.MainModule?.FileName;
                if (string.IsNullOrWhiteSpace(file)) continue;
                return InstallCheck.ReadBuildIdentity(file);
            }
            catch { }
        }
        return null;
    }

    /// <summary>Kill every TrackerAgent process and wait for each to exit.</summary>
    public static bool KillRunning(int timeoutMs = 5000)
    {
        var killedAny = false;
        foreach (var proc in RunningProcesses().ToList())
        {
            try
            {
                if (proc.HasExited) continue;
                if (proc.Id == Environment.ProcessId) continue; // jangan bunuh diri
                proc.Kill(entireProcessTree: true);
                proc.WaitForExit(timeoutMs);
                killedAny = true;
            }
            catch { }
        }
        return killedAny;
    }

    /// <summary>
    /// Deletes versioned sibling builds (<c>TrackerAgent-1.7.17-3.exe</c>) that are
    /// no longer running.
    /// </summary>
    /// <param name="installDir">The install folder.</param>
    /// <param name="keep">A path that must survive, or null.</param>
    /// <returns>How many files were removed.</returns>
    /// <remarks>
    /// These accumulate when the canonical exe is locked: every update attempt
    /// leaves one behind, and a loop leaves a dozen. They are dead weight - the
    /// agent only ever runs the newest - but they cannot simply be deleted, because
    /// the one currently running is exactly the file Windows will not release.
    ///
    /// So each candidate is probed with an exclusive open first. A file that opens
    /// exclusively is not in use and can go; a file that is denied is the running
    /// one and is skipped without an error. That is the difference between tidying
    /// up and truncating the agent that is reporting to the server.
    /// </remarks>
    public static int CleanSiblingBuilds(string installDir, string? keep = null)
    {
        var removed = 0;

        try
        {
            foreach (var file in Directory.GetFiles(installDir, "TrackerAgent-*.exe", SearchOption.TopDirectoryOnly))
            {
                if (keep is not null && string.Equals(file, keep, StringComparison.OrdinalIgnoreCase))
                {
                    continue;
                }

                try
                {
                    using (new FileStream(file, FileMode.Open, FileAccess.ReadWrite, FileShare.None))
                    {
                    }

                    File.Delete(file);
                    removed++;
                }
                catch (IOException)
                {
                    // Held open by a running agent: leave it alone.
                }
                catch (UnauthorizedAccessException)
                {
                    // Not ours to remove; the install still works.
                }
            }
        }
        catch
        {
            // Best effort: leftovers are untidy, not a reason to fail setup.
        }

        return removed;
    }

    /// <summary>
    /// Removes duplicate agent copies that ended up inside the install folder
    /// (<c>TRACKER\TRACKER\TrackerAgent.exe</c>) together with their agent-owned
    /// leftovers, and deletes the folder once it is empty.
    /// </summary>
    /// <returns>How many nested executables were removed.</returns>
    /// <remarks>
    /// A side-by-side update that could not replace the canonical exe used to
    /// land one level deeper, and the guard then treated that folder as the
    /// installation. The copy is probed with an exclusive open first: a running
    /// copy is exactly the one Windows will not release, and it must survive
    /// until the update that supersedes it has started.
    /// </remarks>
    public static int CleanNestedCopies(string installDir)
    {
        var removed = 0;

        try
        {
            var root = Path.GetFullPath(installDir).TrimEnd('\\', '/');

            foreach (var dir in Directory.GetDirectories(root, "*", SearchOption.AllDirectories))
            {
                var exe = Path.Combine(dir, "TrackerAgent.exe");

                if (!File.Exists(exe))
                {
                    continue;
                }

                try
                {
                    using (new FileStream(exe, FileMode.Open, FileAccess.ReadWrite, FileShare.None))
                    {
                    }

                    File.Delete(exe);
                    removed++;
                }
                catch
                {
                    // Running or not ours: leave the whole folder alone.
                    continue;
                }

                foreach (var file in Directory.GetFiles(dir))
                {
                    var name = Path.GetFileName(file);
                    var owned = name is "config.json" or "agent.log" or "agent.log.1" or ".spawn-budget"
                        || name.StartsWith("_update_status_", StringComparison.OrdinalIgnoreCase)
                        || name.StartsWith("_new_TrackerAgent", StringComparison.OrdinalIgnoreCase)
                        || name.StartsWith("TrackerAgent-", StringComparison.OrdinalIgnoreCase)
                        || name.Equals("_update_runner.bat", StringComparison.OrdinalIgnoreCase)
                        || name.EndsWith(".old", StringComparison.OrdinalIgnoreCase);

                    if (owned)
                    {
                        try { File.Delete(file); } catch { }
                    }
                }

                try
                {
                    if (Directory.GetFileSystemEntries(dir).Length == 0)
                    {
                        Directory.Delete(dir);
                    }
                }
                catch
                {
                    // A log still held open: the exe is gone, which is what matters.
                }
            }
        }
        catch
        {
            // Best effort: an untidy folder is not a reason to fail setup.
        }

        return removed;
    }

    /// <summary>Remove stale artifacts left by a previous partial update.</summary>
    public static void CleanLeftovers(string installDir)
    {
        foreach (var pattern in new[] { "*.old", "_new_TrackerAgent*.exe", "_check_TrackerAgent_*.exe", "_update_runner.bat", "_update_status_*.txt" })
        {
            try
            {
                foreach (var file in Directory.GetFiles(installDir, pattern, SearchOption.TopDirectoryOnly))
                {
                    try { File.Delete(file); } catch { }
                }
            }
            catch { }
        }
    }

    /// <summary>
    /// Full standard install sequence. Returns <see cref="InstallResult.Aborted"/>
    /// when a same-or-newer build is already running (nothing to do), otherwise
    /// kills the old build, cleans leftovers and copies the new build over the
    /// installed executable. The caller is responsible for restarting the agent.
    /// </summary>
    public static InstallResult RunStandardInstall(
        string sourceExe,
        string installedExe,
        Version? newVersion,
        Version? installedVersion,
        Action<int, string>? onProgress = null)
    {
        var result = new InstallResult();
        var installDir = Path.GetDirectoryName(installedExe)!;

        // 1. Cek ada yang running
        onProgress?.Invoke(5, "Memeriksa agent yang sedang berjalan...");
        var running = RunningProcesses().Where(p => !p.HasExited).ToList();
        result.WasRunning = running.Count > 0;

        // 2. Cek versi yang running
        Version? runningVersion = null;
        foreach (var proc in running)
        {
            try
            {
                var file = proc.MainModule?.FileName;
                if (!string.IsNullOrWhiteSpace(file))
                {
                    runningVersion = InstallCheck.ReadVersion(file);
                    break;
                }
            }
            catch { }
        }
        result.RunningVersion = runningVersion;

        // 3. Kalo ada versi lama, kill yg lama.
        // Kill when nothing readable is running (clear the lock) or the running
        // build is older than the one being installed.
        var shouldKill = runningVersion is null ||
                         (newVersion is not null && runningVersion < newVersion);
        if (!shouldKill)
        {
            result.Aborted = true;
            result.Message = runningVersion is not null
                ? $"Versi {runningVersion} sudah berjalan. Tidak ada yang perlu diinstall."
                : "Agent sedang berjalan tetapi versinya tidak terbaca. Tidak ada yang diinstall.";
            return result;
        }

        onProgress?.Invoke(15, "Menghentikan agent versi lama...");
        KillRunning();

        // 4. Udh bersih → bersihkan sisa file lama
        onProgress?.Invoke(30, "Membersihkan sisa instalasi lama...");
        CleanLeftovers(installDir);

        // 5. Proses install versi baru
        onProgress?.Invoke(50, "Menginstall versi baru...");
        CopyWithRetry(sourceExe, installedExe);

        result.Installed = true;
        result.Message = newVersion is not null
            ? $"Berhasil diinstall versi {newVersion}."
            : "Berhasil diinstall.";
        return result;
    }

    public static void CopyWithRetry(string source, string destination)    {
        IOException? last = null;
        for (var attempt = 0; attempt < 10; attempt++)
        {
            try
            {
                File.Copy(source, destination, overwrite: true);
                return;
            }
            catch (IOException ex)
            {
                last = ex;
                Thread.Sleep(300);
            }
        }
        throw last!;
    }
}

/// <summary>Outcome of the standard install sequence.</summary>
public class InstallResult
{
    public bool WasRunning { get; set; }
    public Version? RunningVersion { get; set; }
    public bool Aborted { get; set; }
    public bool Installed { get; set; }
    public string Message { get; set; } = "";
}
