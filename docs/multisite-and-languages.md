# One CMS for independently managed sites

**Architecture proposal · For discussion**

## Recommendation

**One installation, one application, one database, one upload backend.**
Choose local disk or private S3 once per installation. A site has its own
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

**Proposed behavior.** Start with the same application serving both backends.
Keep the S3 bucket private. The application reads the object using its configured
disk and streams it to the client. Public pages store stable site-relative URLs.
A CDN can cache eligible public responses in front of the application.

| Use | URL and access |
|---|---|
| Published photo, track or attachment | Stable URLs such as `/media/{key}/960.webp`, `/tracks/{key}.json` and `/files/{key}`. Check site ownership and active public use before serving. Keep attachment download headers. |
| Library and draft preview | Separate authenticated editor endpoint, same-site check on every request, private no-store response. No shared CDN caching. |
| Optional large private download | After authorization, issue a short-lived [S3 presigned GET](https://docs.aws.amazon.com/AmazonS3/latest/userguide/using-presigned-url.html) for one approved object. Anyone holding that URL can reuse it during its lifetime. Prefer the editor endpoint when immediate revocation matters. |

Never save expiring links in HTML, Markdown, blocks or metadata. Never cache
a redirect to a private download in a shared cache. Continue to store only
processed photo sizes and permitted track variants. Derive public
access per variant so publishing a shortened track never exposes a private
alternative. Keep original uploads and location metadata out of published files.

Record public references transactionally when a page, post or sharing default
changes. Reuse the same public URL while any live reference remains. A draft
that reuses an already public asset cannot make its public copy private.
When the last live use disappears, deny public requests at the origin and queue
a purge for the affected public URLs and hosts. Treat replacements as new
immutable objects. Cache by host and path. Use short public cache lifetimes when
withdrawal matters, especially without a purge integration. Previously downloaded
copies and existing long-lived browser caches cannot be recalled.

Before switching existing URLs to publication checks, inventory live HTML,
blocks, settings and intentional standalone links. Flag uncertain references
for review and verify the resulting public asset list. Keep private preview
URLs separate from rendered public markup. Apply the same rules before enabling
S3 or continuing with local storage.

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
manage their websites on one installation. Either extension below can ship later.

## Future extensions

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
