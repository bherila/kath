# Content health

Open **Health** in the editing menu. Each issue links to the editor, menu or review screen that can resolve it. **Ignore** hides one finding for all editors while keeping it in the Ignored list. **Undo ignore** brings it back.

The number beside **Health** in the editing menu is the count of open issues at the last check. It refreshes when an editor opens Health or the last scheduled batch of the day finishes. The previous count stays available for up to two days so a longer batch can finish.

Local checks run when an editor opens or refreshes the screen. No requests to other sites are made by the screen.

- **Broken link** checks typed paths against public pages, posts, past addresses that still redirect, categories, built-in destinations and registered uploads. Link-picker references use stable IDs and are checked at publication. Section fragments and email addresses are skipped.
- **Missing alt text** flags images with blank descriptions, including the gallery’s automatic “Photo 1” labels. Describe the image in the block where it appears.
- **Unlinked page** flags published standalone pages without an incoming public link. The homepage is exempt. Visible menus, live ID links and typed links count, including a link to a previous address. A self-link or draft link does not count. Live trip lists only target blog posts, which are already discoverable through the blog index.
- **Unpublished changes** appears after 14 days without a draft edit. Saving blocks, updating details, restoring an earlier version or unpublishing resets this clock. For entries predating edit tracking, the last recorded update is an estimate.
- **Unreachable link** appears after three consecutive UTC days of failed checks. A success clears the warning and a missed day breaks the streak. Check the link in a browser before replacing it. A site can block automated requests.

## Scheduled checks

The hosting account needs the Laravel scheduler running every minute, PHP cURL, a working IPv4 resolver and the production application URL. The scheduler calls `health:check-links` every 15 minutes without overlap. Each batch handles at most ten distinct public destinations. Once the day’s work is done, the job skips further scans until the next UTC day. New links may therefore wait until tomorrow. The Health screen shows when the last batch ran. If that time is missing or stale, verify the scheduler and application logs.

Only published HTML, visible menu links and public social links supply URLs. The results table records URL fingerprints, timestamps and failure streaks. URLs are deduplicated without fragments. When a link disappears from the published site its check result is removed on the next scan.

The checker accepts HTTP and HTTPS hostnames on standard ports. It rejects local names, literal IPs, credentials, and nonpublic or multicast IPv4 answers. It uses only IPv4, so an IPv6-only site may be reported as unreachable. Each HEAD request is pinned to a checked address. The checker follows up to three redirects, repeating all checks at every hop. Each connection gets two seconds to connect and four seconds total, with a 16 KiB header cap and no response body. Responses that require authentication or refuse the check (401, 403, 405 and 429) are inconclusive and clear the failure streak.
