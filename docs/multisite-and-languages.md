# One CMS for independently managed sites

**Architecture proposal · For discussion**

## Recommendation

**One installation, one application, one database, one upload backend.**
Choose storage and public [media delivery](#asset-delivery-on-local-disk-and-s3)
separately, once per installation. A site has its own
domain or subdomain, editor allowlist, content and branding. All sites in the
installation share the application release, database schema and infrastructure.

The first release keeps one editor permission and one language per site. Keep
the existing sign-in and publishing workflow. The pilot needs no role tables,
translation records, language prefixes, site switcher or package extraction.
[Future extensions](#future-extensions) describe how to add these capabilities
when a team actually needs them.

### The case to design around

A parent company owns two water utilities. The same operators maintain both
websites. Each communications team is accountable for its own public notices.
An incorrect notice on the other utility's site is a more serious failure than
having to enter the same text twice.

| | River Water | Lake Water |
|---|---|---|
| Primary root URL | `https://river.example.test/` | `https://lake.group.example.test/` |
| Alternate host | `www.river.example.test` | None |
| Team | River communications | Lake communications |
| Content language | English | English |
| Public notices | `/notices` | `/notices` |
| Editor entry | `https://river.example.test/admin` | `https://lake.group.example.test/admin` |

Both sites can have a homepage, the same public paths, a category named News
and a file with the same name. Publishing or renaming any of them on River
must leave Lake unchanged. A parent employee who needs to edit both sites
appears on both allowlists. The parent can have its own website as a third site.

```text
  river.example.test              lake.group.example.test
          │                                  │
          └───────────────┬──────────────────┘
                 Verified host lookup
                          │
                One CMS installation
                   ┌──────┴──────┐
              One database    One upload disk or bucket
              site_id = 17    sites/17/...
              site_id = 24    sites/24/...
```

## What belongs where

| Boundary | Responsibilities |
|---|---|
| Installation | Database connection, upload backend and credentials, identity provider, application version, available themes, backups and deployment |
| Organization | Groups related sites in deployment configuration. Grants no editorial access. |
| Site | Primary host and aliases, editor allowlist, content language, theme, content, media, menus, settings, analytics and checks |

**The site is the unit of editorial access and publishing.** Operators maintain
the hostname mapping and per-site editor lists. An organization can start as a
grouping label. The installation owns infrastructure, releases and recovery.

### How an editor experiences it

1. A River editor signs in at River's `/admin`. The header shows the site name
   and hostname. No organization, role or language selection is required.
2. The review screen shows the exact public URL and changed content. The primary
   action reads **Publish on River Water**.
3. An editor on both lists opens Lake's own admin URL to work on Lake. Two tabs
   on different sites remain independent. The second site checks its own list,
   even when the identity provider recognizes the editor.

Use ordinary external HTTPS links between sites. Each team publishes its own
notices. Defer cross-site copying and coordinated publication.

## Root URLs, aliases and site selection

A site can be rooted at an apex domain or any configured subdomain. Both own
`/`. A parent site at `group.example.test` has no implicit claim on
`lake.group.example.test`. The first version does not mount a second site at a
path such as `/lake`. Paths remain available for pages and language prefixes.

Each site has an immutable ID independent of its hostname. Store sites and
their hostnames in the shared database. Each site has one primary hostname,
optional exact aliases, an enabled state and a content language. Generate the
canonical root URL from HTTPS and the verified primary host. Display it read-only
in Settings. Operators control hostname changes.

| Incoming request | Result |
|---|---|
| `river.example.test/` | River's published English homepage or its existing fallback |
| `lake.group.example.test/` | Lake's published homepage |
| `river.example.test/es/` | Ordinary site path. Serve a published page or redirect if one exists, otherwise return 404. |
| `www.river.example.test/notices` | Permanent redirect to River's primary host and current public path |
| Unknown, disabled or unverified host | Neutral error before starting a session or reading site content |
| Admin write, sign-in callback or preview on an alias | Reject it. Start again on the primary host. |

**Resolution order**

1. Provision DNS and TLS and verify control of every host, including aliases.
   Normalize case, internationalized names and a final DNS dot before enforcing
   installation-wide hostname uniqueness. Reject ambiguous hosts and unsupported
   ports. Only trust forwarded host information from configured proxies.
2. Resolve the verified host against the installation's domain registry before
   route model binding, session handling or cache lookup. Pass the selected
   site through the request, including on cookie-free media routes. Never let
   a submitted site ID, query parameter or editor preference override it.
3. Reserve application paths such as `/admin`, `/login`, callbacks, health endpoints
   and media before matching editable paths. Resolve public paths within
   the selected site. Keep one final path registry per site for published routes,
   reserved paths and history. Generate URLs from the configured primary root.
4. Bind each queued job, scheduled task and command explicitly to a site. A
   missing or disabled site stops the operation. A missing host must never
   silently select the first site in the directory.

**Changing a primary host** requires a staged cutover. Verify the new host and
certificate, prepare sign-in callbacks and the canonical URL, then check login,
generated links, assets and caches before switching traffic. Keep the old host as
a verified public alias. Redirect public requests straight to the current public
address, avoiding chains. Expire old previews and require fresh sign-in on the
new host. Retain the previous mapping for rollback. The site ID, media ownership,
history and internal references stay unchanged. Flag literal absolute URLs in
older content for review. Never reassign an alias while it still serves redirects.

## Shared database and site boundaries

Use the existing application and connection. The site context identifies the
owner of every operation. Keep globally unique primary IDs where they already
exist. Make human-facing names and routes unique within the site.

| Data | First-release rule |
|---|---|
| Sites and domains | Unique normalized hostname across the installation, including aliases. Exactly one canonical hostname per active site. |
| Users | Keep a shared identity by provider and subject. Check the selected site's editor list on every protected request. |
| [Settings](../app/Models/SiteSettings.php) and [menus](../app/Models/SiteMenu.php) | Replace the fixed row ID of 1 with one record per site, unique on `site_id`. |
| [Pages, posts and versions](../app/Models/Post.php) | Add `site_id` to site-owned records. Scope slugs and editable paths to the site. Keep page IDs stable. |
| [Addresses](../app/Models/PageAddresses.php) and [links](../app/Blocks/PageLinks.php) | Key current and historical paths by `(site_id, path)`. Both ends of an internal link must belong to that site. |
| [Media](media.md) | Scope ownership, picker results, usage, cleanup and deletion by site. Keep immutable upload keys and processed variants. |
| [Health checks](health.md) and [analytics](../app/Models/DailyPageView.php) | Include the site in fingerprints, aggregate keys, counters, job locks, cache entries and completion markers. |

Enforce the boundary in application queries and database constraints. For example,
add a unique parent key on `posts(site_id, id)`. Give published links composite
foreign keys from `(site_id, source_id)` and `(site_id, target_id)` to that key.
Use the same rule for version ownership. Check IDs embedded in JSON blocks and
menus against the current site on save, publication and restore. Scope bulk
queries, raw SQL, route binding, search and exports as well as model lookups.
Fail closed without a site context. Only installation operations such as domain
resolution and enumerating sites for scheduled jobs span sites.

Keep sessions host-only and bind previews to the site, item and revision.
Include the site ID in cache keys and job payloads. Clear context between jobs
on a reused worker. A shared process or database failure can affect every site.
Use a separate installation when a client needs independent infrastructure,
credentials, retention or recovery guarantees.

## Asset delivery on local disk and S3

Keep the [upload disk](../config/filesystems.php) installation-wide. Include
the immutable site ID in every storage path, such as
`sites/17/photos/{key}/960.webp`. A site rename changes no storage keys.
Resolve keys from the current site and upload record. A storage prefix alone
does not enforce authorization.

**Current behavior.** The [media routes](../routes/web.php) serve files via the
[upload controller](../app/Http/Controllers/UploadController.php). They use local
storage and check that an active upload exists. A person with the URL can fetch
an upload even if it only appears in a draft. Moving files to a private bucket
alone would leave that behavior unchanged.

### A stable URL with configurable delivery

The canonical URL belongs to the site. Readers can bookmark
`https://river.example.test/media/{key}/960.webp`. Keep site-relative paths
in rendered pages and stable asset keys in blocks. Generate absolute metadata
URLs from the verified primary hostname. Switching storage providers or CDNs
must never require rewriting posts.

Configure two independent choices at installation level. The proposed settings
below are illustrative. They are not available in the current application.

| Setting | Choices | Purpose |
|---|---|---|
| `MEDIA_STORAGE` | `local`, `s3` | Where the installation keeps private files |
| `MEDIA_DELIVERY` | `application`, `redirect`, `direct` | How a reader fetches a published asset |
| `MEDIA_PUBLIC_ORIGIN` | Operator-configured HTTPS origin | Optional delivery host for redirects to published copies |

Each site inherits these choices. The verified hostname selects its site ID.
The delivery layer obtains its host mapping from the same site directory as the
application. A request cannot choose another site's prefix or a redirect host.

| Delivery | Path on a cold request | Application cost |
|---|---|---|
| `application` | Laravel authorizes and streams the file from the configured disk | PHP handles the request and bytes. Keep for compatibility. |
| `redirect` | The canonical URL answers with [302 Found](https://www.rfc-editor.org/rfc/rfc9110.html#section-15.4.3). The browser downloads from the destination. | Laravel can issue a small response. A web server or edge rule can issue public redirects without PHP. |
| `direct` | A web server or CDN serves the published object at the canonical URL itself | No PHP or extra browser round trip, including on a cache miss. |

**Recommended starting point.** For local disk, let the web server serve a
published directory when hosting permits. For S3, start with a 302 to a delivery
host when one is available. A temporary S3 download URL also works without a CDN.
For busy sites, route the canonical media paths directly to a published origin
at the edge. Validate the selected combination during deployment. A missing file
or invalid mapping must never fall through to private storage.

### Redirect example

The following public redirect can be issued by the application, web server or
edge. The browser follows it once. The CMS continues to link to the first URL.

```http
GET /media/abcd1234efgh5678ijkl/960.webp HTTP/1.1
Host: river.example.test

HTTP/1.1 302 Found
Location: https://assets.example.test/sites/17/media/abcd1234efgh5678ijkl/960.webp
Cache-Control: public, max-age=60
```

The one-minute lifetime is an example for a public, stable destination. Cache
the redirect and the object separately. Include the verified host and path in
the cache key, or rewrite to a site-specific key before cache lookup. The
delivery host serves the file directly and never redirects back to the site.

For direct S3 downloads, check the site, publication state and requested variant
before issuing a short-lived [presigned GET](https://docs.aws.amazon.com/AmazonS3/latest/userguide/using-presigned-url.html).
Send `Cache-Control: private, no-store` on the redirect and keep it out of shared
caches and logs. Anyone with the signed URL can reuse it until expiry. Choose
a short expiry that fits the withdrawal window. Never put it in saved markup.
This mode offloads bandwidth but still needs an authorization
and signing request for each uncached download. Prefer stable public CDN targets
for image-heavy pages.

### Keep drafts private in every mode

- Serve library and draft previews through separate authenticated editor routes.
  Recheck site membership and use private, no-store responses. Do not publish
  the private disk, an entire bucket or the original upload directory.
- For static or edge delivery, expose only a separate published directory or
  object prefix per site. Keep S3 private. A CDN can use a restricted origin
  identity such as [CloudFront origin access control](https://docs.aws.amazon.com/AmazonCloudFront/latest/DeveloperGuide/private-content-restricting-access-to-s3.html)
  to read only published objects. Resolve the exact site before serving bytes.
- Export approved photo sizes, track JSON, generated GPX downloads and attachments
  with their correct content types, download headers and sniffing protections.
  Publishing a shortened track must never expose its private alternative.
  For redirects to another origin, verify the site's content security policy
  and cross-origin access for the map's JSON requests.
- Record public uses per variant when publishing content or changing the default
  sharing image. Stage files privately first. Make publication retries safe,
  verify copies and keep the previous live revision until delivery is ready.
  Never expose unpublished copies through predictable public paths.
- Keep a variant available while any public use remains. On the last withdrawal,
  disable origin access, remove the published copy and purge both the canonical
  URL and any delivery URL. Recheck current uses before retrying cleanup. Report
  pending purges. Use bounded cache lifetimes where withdrawal matters. Already
  downloaded files and browser caches cannot be recalled.

Before moving existing assets, inventory live HTML, blocks, settings and
intentional standalone links. Flag uncertain references for review and verify
the resulting public asset list. Switch delivery only after checking the same
canonical URLs against the new origin. Keep the old configuration available for
rollback without bypassing publication checks.

## Design choices to keep now

**Keep access checks in one place.** Have the [`edit-site` gate](../app/Providers/AppServiceProvider.php)
check the [provider and stable account subject](../app/Models/User.php)
against the selected site's list.
Use it for protected operations. Keep allowlist parsing out of controllers and
templates. Check access again on each write, including after a user loses access
while editing. Each primary hostname gets its own callback and host-only session.
Use separate operations for saving a draft, publishing and deleting, even though
they all use the same permission today.

**Keep content identity separate from its presentation.** Preserve item IDs,
revision history and ID-based links. An item is identified by its site and stable
ID. Its URL, title and language can change without changing that identity. Keep
URL generation and link resolution centralized. Use the site's configured
language for document metadata and formatting. Keep public URLs unprefixed and
leave possible language codes available as ordinary page names.

**Keep the existing revision model.** One item has its current draft, publication
and history. Store the language once in site configuration. No per-record locale
columns or duplicate copies of content are needed for this pilot. When adding
collections or blocks, give fields and repeated block instances stable IDs so
future translations can survive a field rename or a layout reorder.

## Rollout and acceptance checks

1. **Preserve the first site.** Create its site and domain records. Add ownership
   columns, backfill the existing CMS data and verify counts, IDs and references.
   Copy existing files under the site's prefix, verify the copies and preserve
   public URLs. Keep the old files until recovery has been tested.
2. **Enforce ownership.** Switch reads and writes together, require non-null
   site ownership and replace global content uniqueness rules with site-aware
   ones. Confirm that legacy single-site editor access and routes still work.
   Do not enable a second site until all paths enforce ownership.
3. **Prove two sites on synthetic data.** Configure one apex and one subdomain,
   the same public paths and filenames, one editor for each team and one
   editor on both lists. Run the following checks with one shared database.

- Verify both homepages and both `/notices` pages. Unknown and disabled hosts
  fail closed. An ordinary page at `/es` works without special language routing.
- A River-only editor cannot see Lake drafts, use its picker or bind its content
  IDs through a submitted form. Cross-site database references fail as well.
- Remove a shared editor from River's list and refresh configuration. The next
  River write fails even from an open tab. The person can still edit Lake.
- Rename River's primary hostname and a page. The old public URL reaches its
  new canonical address in one redirect. Old callbacks and previews stop working.
- Test the same media lifecycle on local storage and a private test bucket in
  separate runs. Check draft access, multiple live uses, withdrawal, purging
  and deletion. River's assets must never resolve on Lake, even from cache.
- Fetch the same published URL in each delivery mode. With a cold cache, verify
  that direct delivery and edge redirects produce zero PHP requests. A Laravel
  redirect must return a small 302 response without streaming the file. Confirm
  that a signed redirect is never reused by a shared cache. Test the final
  photo, JSON map, GPX and file download responses and both URLs after withdrawal.
- Run both sites' jobs on one worker. Verify separate analytics, link checks
  and caches. Exercise recovery without overwriting the other team's newer work.

**Release and recovery.** Keep one [release workflow](../.github/workflows/README.md)
and one migration ledger. Back up the shared database and uploads together,
migrate once and verify every active site's public and protected routes before
reopening. One site's failed check can hold the release for the whole installation.
For single-site recovery, restore a backup into an isolated environment, extract
the affected site's records and files, review shared identity references and
reconcile newer changes before a scoped import. Never roll back the shared
database to recover just one team. Test that procedure before onboarding a
second live site.

**Stop here for the first release.** Success means two teams can independently
manage their websites on one installation. The extensions below can ship separately.

## Future extensions

### Shared components and page templates

See the [editor and publishing contract](composable-cms.md).

### Cover images and collections

These are separate product proposals. Neither depends on translation support,
additional roles or a package extraction. Reuse the cover workflow from
[#62](https://github.com/bherila/kath/issues/62). Use it to test the same media
and draft rules that collection photos will need.

**Cover photos.** Choose an optional photo from the story, the library or a new
upload. Keep the description and crop position with each use of the photo.
Review live and draft thumbnails side by side. Show a 3:2 crop on cards, keep
a text-only card when absent and avoid duplicating the cover above the story.
A shared link uses the published cover or the site's default preview image.
Use the canonical image URL, never a signed preview link. A changed draft cover
must leave live cards and metadata alone. Removing a cover keeps the library
asset. Count references in published details, drafts and restorable versions.

**Collections.** Give editors three tabs within a collection.

| Tab | Editor experience | Rules |
|---|---|---|
| Fields | Add, label, reorder and mark fields required. Show where a field is used. | Bind by stable field ID. Preserve bindings across renames. Block removal or incompatible changes while in use and link to affected templates, filters and pages. |
| Items | Search and filter records. Edit a form generated from fields. Show draft, changed or published status and where an item appears. | Reuse draft review, publication, version history, conflict checks and media protections. Restrict references to the same site. |
| Item page | Optionally design one shared layout and preview it with different records. | A collection can be list-only. Before publishing a layout, show the number of affected public pages and representative previews. |

**Bindings.** Use one field per selected element with optional text before and
after it. Offer only compatible choices with a sample value. An Image slot accepts
an image. A text line can display a name, number, choice or formatted date.
A list of trips uses references to posts. Other collection relationships use
stable item IDs. Keep mixed-field expressions out of the initial editor.

For example, connecting Elevation to a text line with the suffix “ ft” displays
“14,438 ft”. If the binding changes to First climbed, clear the old suffix.
If the value is absent, show a helpful placeholder in the editor and omit the
whole line in public output. Preserve meaningful values such as zero and false.

**Lists and detail pages.** Edit one card and preview the change across the
list. Support filters, order and a result limit. Fetch only published records
in batches, following the [trip list](../app/Blocks/TripLists.php) approach.
Hide the entire list from readers when empty. A published item update refreshes
every affected list and detail page, including cached results. Invalidate lists
that an item newly qualifies for as well as those it leaves.

Reserve optional item paths through the same site address registry as pages and
redirects. A rename preserves old public paths. Withdrawing an item removes it
from lists and makes its detail URL unavailable. Check incoming links before
withdrawal. Keep drafts and template previews out of public search and caches.

**Existing peaks.** Pilot with synthetic records before changing the current
[14ers list](../app/Models/Post.php). It groups by lowercased name and uses the
first elevation encountered. Produce a read-only comparison of names, elevations
and trip associations. Flag conflicting elevations, spelling variants and
ambiguous names for review. Do not merge two mountains on name alone.

After approval, keep one relationship between trips and peak IDs, and derive the
reverse trip list from it. Compare every trip association, ordering and inclusion
at the 14,000-foot threshold before switching readers. Preserve the original
values for rollback and for older revisions.

### Roles when teammates need different powers

A first use case would be a writer who can prepare a draft but needs another
person to publish it. Introduce action-level policies behind the existing
authorization boundary. Map every current allowlisted editor to the equivalent
full site permissions, verify parity and then introduce narrower assignments.
Keep assignments local to the site and preserve the provider and subject IDs.

Before switching enforcement, test that a writer can save but cannot publish
through any entry point. Verify that a user with different permissions on two
sites cannot carry authority between them. A future MCP client should use the
same application operations and recheck access when applying a confirmed plan.

### Translations when one site needs a second language

River might later offer Spanish while Lake stays English-only. Preserve River
page 42 and its English URL `/notices`. Attach Spanish `/es/avisos` to the same
item. Keep interface language independent of content language. Editors can
initially manage every language on their site, even if roles are still deferred.

1. Check the proposed `/es` prefix against existing routes, pages, drafts,
   categories and redirects. If occupied, let the team choose another prefix or
   approve an explicit move. Never silently replace an existing page.
2. Add language versions keyed by item and locale, with separate draft and live
   revision pointers. Map existing revisions to the site's original language.
   Compare old and new rendering, paths, history and redirects before switching
   reads. Plan for edits made during the transition.
3. Resolve stable links in the requested language. Keep default URLs unchanged.
   Only advertise published translations in menus, language switchers, alternate
   links and sitemaps. Missing translations should offer a clearly labeled link
   to an available version. Never expose drafts through fallback behavior.
4. Record which source revision a translation followed. A new English publication
   marks Spanish as needing review while its last published version stays live.
   Verify that publishing or withdrawing Spanish leaves English and Lake intact.

For collections, add translation behavior to field definitions when needed.
A notice can share dates and a service area while translating its title, body
and image descriptions. Show the affected languages before publishing shared
changes. Consider coordinated publication only if a team requires simultaneous
updates.
