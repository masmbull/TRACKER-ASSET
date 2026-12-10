using System;
using System.IO;
using System.Linq;
using System.Security.AccessControl;
using System.Security.Principal;

namespace TrackerAgent;

/// <summary>
/// Makes the install folder awkward to remove by a logged-in standard user,
/// without making the running agent impossible to update.
/// </summary>
/// <remarks>
/// The install lives in %LOCALAPPDATA%, which belongs to the user. An earlier
/// version denied Delete and DeleteSubdirectoriesAndFiles on the folder *with
/// inheritance*, so every file - including the running exe - carried a DENY.
/// That broke self-update: the swap runner could not delete the old exe, every
/// attempt fell back and left a 155 MB staging file behind, and even a SYSTEM
/// task was refused because its token contains the Builtin\Users SID.
///
/// The deny now applies to the FOLDER OBJECT ONLY (no inheritance). Explorer
/// still refuses to delete the folder in two clicks, while the updater can
/// replace the exe inside it. A file removed by hand is put back by the guard
/// from its protected copy, which is the real anti-tamper guarantee.
///
/// Applied best-effort: on a hardened profile the agent still has to install.
/// </remarks>
internal static class InstallFolderProtection
{
    /// <summary>Deny folder deletion, repair the inherited deny of older builds.</summary>
    internal static bool Protect(string folderPath, out string message)
    {
        try
        {
            if (!Directory.Exists(folderPath))
            {
                message = "Folder instalasi belum ada.";
                return false;
            }

            var dir = new DirectoryInfo(folderPath);
            var security = dir.GetAccessControl();

            var users = new SecurityIdentifier(WellKnownSidType.BuiltinUsersSid, null);
            var owner = security.GetOwner(typeof(SecurityIdentifier)) as SecurityIdentifier;

            // Drop every deny rule left by an older build before adding ours.
            // GetAccessRules(true, false) reads the explicit rules on the folder;
            // inherited denies on the files are repaired separately below.
            foreach (var rule in security.GetAccessRules(true, false, typeof(SecurityIdentifier))
                         .OfType<FileSystemAccessRule>()
                         .Where(r => r.AccessControlType == AccessControlType.Deny)
                         .ToList())
            {
                security.RemoveAccessRule(rule);
            }

            AddFolderDeny(security, users);
            if (owner is not null && owner != users)
            {
                AddFolderDeny(security, owner);
            }

            dir.SetAccessControl(security);

            // Files written by an older build still carry its inheriting deny.
            // Windows normally propagates the removal, but a file that was made
            // explicit in the meantime would keep it - so clear ours by hand.
            RemoveStaleFileDenies(folderPath, users, owner);

            message = "Folder instalasi dilindungi dari penghapusan.";
            return true;
        }
        catch (Exception ex)
        {
            message = "Proteksi folder gagal: " + ex.Message;
            AgentLog.Write($"Install folder protection failed: {ex}");
            return false;
        }
    }

    /// <summary>
    /// Removes the deny rules so the folder can be deleted again (uninstall).
    /// </summary>
    internal static bool Clear(string folderPath, out string message)
    {
        try
        {
            if (!Directory.Exists(folderPath))
            {
                message = "Folder instalasi tidak ada.";
                return true;
            }

            var dir = new DirectoryInfo(folderPath);
            var security = dir.GetAccessControl();
            var users = new SecurityIdentifier(WellKnownSidType.BuiltinUsersSid, null);
            var owner = security.GetOwner(typeof(SecurityIdentifier)) as SecurityIdentifier;

            var removed = 0;

            foreach (FileSystemAccessRule rule in security.GetAccessRules(true, false, typeof(SecurityIdentifier)))
            {
                if (rule.AccessControlType == AccessControlType.Deny)
                {
                    security.RemoveAccessRule(rule);
                    removed++;
                }
            }

            dir.SetAccessControl(security);
            RemoveStaleFileDenies(folderPath, users, owner);

            message = removed > 0 ? "Proteksi folder dilepas." : "Tidak ada proteksi folder.";
            return true;
        }
        catch (Exception ex)
        {
            message = "Gagal melepas proteksi folder: " + ex.Message;
            AgentLog.Write($"Install folder protection clear failed: {ex}");
            return false;
        }
    }

    /// <summary>A delete deny scoped to the directory itself - never inherited by files.</summary>
    private static void AddFolderDeny(DirectorySecurity security, SecurityIdentifier sid)
    {
        security.AddAccessRule(new FileSystemAccessRule(
            sid,
            FileSystemRights.Delete,
            InheritanceFlags.None,
            PropagationFlags.None,
            AccessControlType.Deny));
    }

    /// <summary>
    /// Remove our old delete denies from files in the install folder. They were
    /// inherited, so they must first be converted to explicit rules.
    /// </summary>
    private static void RemoveStaleFileDenies(
        string folderPath,
        SecurityIdentifier? users,
        SecurityIdentifier? owner)
    {
        foreach (var path in Directory.EnumerateFiles(folderPath, "*", SearchOption.TopDirectoryOnly))
        {
            try
            {
                var file = new FileInfo(path);
                var security = file.GetAccessControl();

                var ours = security.GetAccessRules(true, true, typeof(SecurityIdentifier))
                    .OfType<FileSystemAccessRule>()
                    .Any(r => r.AccessControlType == AccessControlType.Deny &&
                              IsOurDeleteDeny(r, users, owner));

                if (!ours)
                {
                    continue;
                }

                security.SetAccessRuleProtection(isProtected: true, preserveInheritance: true);

                foreach (var rule in security.GetAccessRules(true, false, typeof(SecurityIdentifier))
                             .OfType<FileSystemAccessRule>()
                             .Where(r => r.AccessControlType == AccessControlType.Deny &&
                                         IsOurDeleteDeny(r, users, owner))
                             .ToList())
                {
                    security.RemoveAccessRule(rule);
                }

                file.SetAccessControl(security);
            }
            catch (Exception ex)
            {
                AgentLog.Write($"Could not clear stale file protection on {path}: {ex.Message}");
            }
        }
    }

    /// <summary>
    /// Recognises a deny rule this agent (or an older build of it) wrote. A null
    /// principal matches any of our identities, which is what Clear needs.
    /// </summary>
    private static bool IsOurDeleteDeny(
        FileSystemAccessRule rule,
        SecurityIdentifier? users,
        SecurityIdentifier? owner)
    {
        if (rule.IdentityReference is not SecurityIdentifier sid)
        {
            return false;
        }

        var matches = users is null || owner is null
            ? true
            : sid == users || sid == owner;

        return matches &&
               (rule.FileSystemRights &
                (FileSystemRights.Delete | FileSystemRights.DeleteSubdirectoriesAndFiles)) != 0;
    }
}
