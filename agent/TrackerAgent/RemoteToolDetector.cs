using System.Text.RegularExpressions;

namespace TrackerAgent;

/// <summary>
/// Cheap, read-only observation of the remote tools already on a device.
/// </summary>
/// <remarks>
/// The web dropdown needs to know what is installed, not to install anything.
/// Evidence is a list of paths and running process names collected by the
/// hardware collector; no registry walk and no client launch happens here. In
/// particular `rustdesk.exe --get-id` is never called: on an unconfigured client
/// that switch starts the desktop window instead of printing an id.
/// </remarks>
internal static class RemoteToolDetector
{
    private static readonly (string Tool, string[] Keywords)[] Signatures =
    [
        ("rustdesk", ["rustdesk"]),
        ("ultraviewer", ["ultraviewer", "duckfabulous"]),
        ("meshcentral", ["meshcentral", "meshagent"]),
        // Sidecar next to TrackerAgent; path evidence is the exe name itself.
        ("rust_remote", ["tracker-remote-engine"]),
    ];

    /// <summary>Tools detected from paths and process names, in dropdown order.</summary>
    internal static string[] Detect(IReadOnlyCollection<string> evidence)
    {
        var found = new List<string>();

        foreach (var (tool, keywords) in Signatures)
        {
            if (evidence.Any(item => keywords.Any(keyword =>
                    item.Contains(keyword, StringComparison.OrdinalIgnoreCase))))
            {
                found.Add(tool);
            }
        }

        return [.. found];
    }

    /// <summary>
    /// Read the id from a RustDesk2.toml file. Only an id is ever read: no relay
    /// key, password or server address leaves the device.
    /// </summary>
    internal static string? RustDeskId(string toml)
    {
        var match = Regex.Match(
            toml,
            @"(?m)^\s*id\s*=\s*['""]?([A-Za-z0-9_-]{4,})['""]?");

        return match.Success ? match.Groups[1].Value : null;
    }
}
