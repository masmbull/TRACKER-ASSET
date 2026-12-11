using System.Diagnostics;
using System.IO;

namespace TrackerAgent;

/// <summary>
/// Cleans the files a self-update leaves behind when the executable swap fails
/// or is still in progress.
/// </summary>
/// <remarks>
/// A failed swap used to strand a 155 MB <c>_new_TrackerAgent_*.exe</c> in the
/// install folder on every attempt. Worse, the guard treated that file as a
/// newer build and launched it, so the staging copy ran as an orphan agent and
/// locked itself against deletion. Clearing them at startup - while leaving a
/// download that is still being written alone - keeps the folder at one exe.
/// </remarks>
internal static class UpdateArtifacts
{
    /// <summary>Patterns owned by the update flow, never by the installed build.</summary>
    internal static readonly string[] StagingPatterns =
    {
        "_new_TrackerAgent*.exe",
        "_update_status_*.txt",
        "_update_runner.bat",
        "_check_TrackerAgent_*.exe",
        // The running exe renamed out of the way by the swap. It stays locked
        // until the process that owns it exits, so this is best effort.
        "*.old",
    };

    /// <summary>
    /// Deletes update leftovers whose last write is older than <paramref name="minAge"/>.
    /// </summary>
    /// <returns>The number of files actually removed.</returns>
    internal static int CleanStale(string installDir, TimeSpan minAge)
    {
        if (string.IsNullOrWhiteSpace(installDir) || !Directory.Exists(installDir))
        {
            return 0;
        }

        var cutoff = DateTime.UtcNow - minAge;
        var removed = 0;

        foreach (var pattern in StagingPatterns)
        {
            foreach (var path in Directory.EnumerateFiles(installDir, pattern, SearchOption.TopDirectoryOnly))
            {
                try
                {
                    var file = new FileInfo(path);

                    // A live updater is still appending to this file. Never cut
                    // the download it is resuming on the next attempt.
                    if (file.LastWriteTimeUtc > cutoff)
                    {
                        continue;
                    }

                    file.Delete();
                    removed++;
                }
                catch (IOException)
                {
                    // Held open by a process we cannot touch yet. Next start.
                }
                catch (UnauthorizedAccessException)
                {
                    // Protected by policy. Best effort only.
                }
            }
        }

        return removed;
    }

    /// <summary>
    /// Stop staging copies the old guard launched as orphan agents. Best-effort:
    /// a user-mode tray cannot read or kill a SYSTEM process, but the daemon can,
    /// which is what frees the two files locked since the failed swaps.
    /// </summary>
    internal static int StopOrphanStagingProcesses()
    {
        var stopped = 0;

        foreach (var process in Process.GetProcesses())
        {
            try
            {
                var path = process.MainModule?.FileName;

                if (string.IsNullOrWhiteSpace(path) ||
                    !path.StartsWith(InstallCheck.InstallDir, StringComparison.OrdinalIgnoreCase) ||
                    !Path.GetFileName(path).StartsWith("_new_TrackerAgent", StringComparison.OrdinalIgnoreCase))
                {
                    continue;
                }

                process.Kill(entireProcessTree: true);
                stopped++;
            }
            catch
            {
                // Another session's process, or already gone. Nothing to do.
            }
            finally
            {
                process.Dispose();
            }
        }

        return stopped;
    }

    /// <summary>
    /// Startup hook for both the tray and the daemon. Only the canonical install
    /// folder is touched - repairing the folder a downloaded installer happens
    /// to sit in would deny deletion of the operator's Downloads directory.
    /// </summary>
    internal static void CleanInstallFolder()
    {
        if (!Directory.Exists(InstallCheck.InstallDir))
        {
            return;
        }

        StopOrphanStagingProcesses();

        // A failed swap used to be silent in the fleet: the command was acked
        // before the helper ran, and the device kept reporting the old build.
        // Leave a trace in agent.log before the status files are cleared.
        foreach (var status in Directory.EnumerateFiles(
                     InstallCheck.InstallDir, "_update_status_*.txt", SearchOption.TopDirectoryOnly))
        {
            try
            {
                var result = File.ReadAllText(status).Trim();

                if (!string.Equals(result, "swapped", StringComparison.OrdinalIgnoreCase))
                {
                    AgentLog.Write($"Agent update swap reported '{result}' ({Path.GetFileName(status)}).");
                }
            }
            catch
            {
                // Unreadable status: the cleanup below still removes it.
            }
        }

        CleanStale(InstallCheck.InstallDir, TimeSpan.FromMinutes(10));

        // Older builds inherited a delete deny into every file, which is why
        // the swap runner could never replace the exe. Protect() drops it.
        if (!InstallFolderProtection.Protect(InstallCheck.InstallDir, out var message))
        {
            AgentLog.Write(message);
        }
    }
}
