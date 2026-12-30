# One CMS for independently managed sites

**Architecture proposal · For discussion**

## Recommendation

Keep one codebase in this repository. Build and test a release once, then run it
for several sites on the same server. Give each site a **primary hostname, an
independent team, a database and an upload store**. A parent organization can
manage the sites it owns without routinely editing their content.

Start with a small deployment-managed site directory and one runtime configuration
per site. The existing site should work as the only entry, with one language and
no site picker. Defer package extraction, a hosted signup service and a central
administration database until there is a concrete need for them.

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
| Default language | English | English |
| Other languages | Spanish | None initially |
| Public notices | `/notices` and `/es/avisos` | `/notices` |
| Editor entry | `https://river.example.test/admin` | `https://lake.group.example.test/admin` |

Both sites can have a page numbered 42, a homepage, a category named News and a
file with the same name. Publishing, renaming or restoring any of them on River
must leave Lake unchanged. A parent employee may publish on River and only
review drafts on Lake. The parent can have a website of its own as a third site.

```text
                     One application build
                              │
              ┌───────────────┴───────────────┐
       river.example.test           lake.group.example.test
              │                               │
       River runtime                    Lake runtime
       River team grants                Lake team grants
       River database                   Lake database
       River uploads                    Lake uploads
       English + Spanish                English
```

## What belongs where

| Boundary | Responsibilities |
|---|---|
| Installation | Application version, approved block types and themes, release automation, monitoring |
| Organization | Ownership of sites, delegated administrators and optional brand defaults |
| Site | Primary host and aliases, memberships, enabled languages, theme choices, content, media, menus, settings, analytics, checks and audit history |
| Language version | Localized text, path, SEO, block text, publication state, revisions and translation status |

The organization is the ownership boundary. **The site is the unit of editorial
access, publishing and recovery.** A language is a version of content inside a
site. It never grants membership of another site.

### How an editor experiences it

1. A River editor opens River's `/admin` and signs in. The header shows the
   site name and hostname. Someone with one site sees no organization controls.
2. An editor assigned to both sites can switch using a list of permitted sites.
   Switching opens the destination site's own admin URL. Warn about unsaved
   changes first. Two tabs on different sites remain independent.
3. The editor chooses a language in the page editor. The review screen names the
   site, language, exact public URL and changed content. The primary action reads
   **Publish Spanish on River Water**. A shared login never implies publish rights.
4. To reuse an approved parent announcement, a recipient can eventually choose
   **Copy to draft**. The copy receives local IDs, an origin and source revision,
   and a list of assets or references to replace. Only the receiving team can
   publish it. Changes at the source never change a published copy.

Start with links to other sites as ordinary external HTTPS links. Keep cross-site
copying out of the first release. Shared code should deliver fixes everywhere.
Shared content needs a separate editorial decision.

## Root URLs, aliases and site selection

A site can be rooted at an apex domain or any configured subdomain. Both own
`/`. A parent site at `group.example.test` has no implicit claim on
`lake.group.example.test`. The first version does not mount a second site at a
path such as `/lake`. Paths remain available for pages and language prefixes.

Each site has an immutable ID independent of its hostname. The directory stores
an organization ID, site ID, primary hostname, exact aliases, enabled state,
default language and deployment configuration reference. Keep credentials outside
the directory. Generate the canonical root URL from the verified primary host
and HTTPS. Display it read-only in Settings with a separate domain change action
for authorized operators.

| Incoming request | Result |
|---|---|
| `river.example.test/` | River's published English homepage or its existing fallback |
| `lake.group.example.test/` | Lake's published homepage |
| `river.example.test/es/` | River's published Spanish homepage when enabled |
| `www.river.example.test/notices` | Permanent redirect to River's primary host and current public path |
| Unknown, disabled or unverified host | Neutral error before a database, session or cache is selected |
| Admin write, sign-in callback or preview on an alias | Reject it. Start again on the primary host. |

**Resolution order**

1. Provision DNS and TLS and verify control of every host, including aliases.
   Normalize case, internationalized names and a final DNS dot before enforcing
   installation-wide hostname uniqueness. Reject ambiguous hosts and unsupported
   ports. Only trust forwarded host information from configured proxies.
2. The web server maps an exact host to a configured site runtime. The application
   checks that the host belongs to that site before starting a session. Never
   select a database from an arbitrary header, URL parameter or editor preference.
3. Reserve application paths such as `/admin`, `/login`, callbacks, health endpoints
   and media before interpreting locale prefixes. Resolve public paths within
   the selected site. Keep one final path registry per site for published routes,
   reserved paths and history. Generate URLs from the configured primary root.
4. Bind each queued job, scheduled task and command explicitly to a site. A
   missing or disabled site stops the operation. A missing host must never
   silently select the first site in the directory.

**Changing a primary host** requires a staged cutover. Verify the new host and
certificate, prepare sign-in callbacks and the canonical URL, then check login,
generated links, assets and caches before switching traffic. Keep the old host as
a verified public alias. Redirect public requests straight to the current localized
address, avoiding chains. Expire old previews and require fresh sign-in on the
new host. Retain the previous mapping for rollback. The site ID, media ownership,
history and internal references stay unchanged. Flag literal absolute URLs in
older content for review. Never reassign an alias while it still serves redirects.

## Runtime and data layout

| Approach | Benefits | Costs and decision |
|---|---|---|
| Separate project per site | Simple isolation and independent changes | Updates must be repeated. Keep available for genuinely bespoke sites. |
| **One release, separate site runtimes and databases** | Reuses current tables and editor, isolates normal queries and supports individual restores | Requires per-site provisioning, migrations and monitoring. Recommended for a small managed group. |
| One runtime and shared content tables | Central reporting and cheap provisioning at scale | Every key, query, join and maintenance job needs site scoping. Individual restores become harder. Revisit with measured demand. |

For the pilot, point each host at the same immutable build through its own runtime
configuration. Use distinct database users with access to one site's database,
application keys, session cookies, writable storage and configuration caches.
Use separate runtime users where the host supports them. Include the site ID in
cache namespaces, queue and lock names, temporary paths, preview tokens, log
context and delivery jobs. Keep uploaded files outside shared build directories.
A host failure or faulty shared release can still affect both sites. A customer
requiring infrastructure isolation should get a separate installation.

The directory can begin as validated deployment configuration. A future
management UI could maintain the same records and distribute per-site config.
The application should consume a single immutable site context, whether started
by HTTP, a scheduler or a command. Resolve it once per operation. Avoid changing
a process-wide default database as requests arrive.

### What this preserves in the current application

| Current implementation | Proposed treatment |
|---|---|
| [Editor membership](../app/Models/User.php) | Seed each site's initial editor grants from its own configured provider and subject IDs. Preserve the current sign-in path during transition. |
| [Settings](../app/Models/SiteSettings.php) and [menus](../app/Models/SiteMenu.php) | Each site's database can retain its existing singleton rows. Separate language-specific labels and menu versions later. |
| [Page addresses](../app/Models/PageAddresses.php) and [stable links](../app/Blocks/PageLinks.php) | Keep local IDs and redirect history. Resolve paths against the active site's published language version. |
| [Media](media.md) | Resolve the site even on cookie-free media routes. Scope storage, usage checks and cache purges to that site and its verified hosts. Preserve processed-only photo storage and track privacy. |
| [Health checks](health.md) and [analytics](../app/Models/DailyPageView.php) | Give each site independent schedules, counters, retention, ignore lists and cache keys. A completed scan on one site cannot suppress another's. |
| [Release workflow](../.github/workflows/README.md) | Replace the single deployment target with explicit site targets before adding a second site. Maintain a release and migration ledger per target. |

## Teams and access

Use the identity provider and stable subject ID to recognize a person. Keep
authorization local to the site. Use a separate callback and host-only session
per primary hostname. A site picker is a convenience and can use an existing
directory of grants. Every destination must recheck its own membership.

| Role | Scope and default powers |
|---|---|
| Organization administrator | Assign site administrators, view deployment health and request domain changes. No routine access to drafts or publishing. |
| Site administrator | Manage that site's team, settings, menus and editorial rights. Protect the last administrator from removal. |
| Publisher | Review, publish or withdraw content for assigned languages. |
| Editor | Create and edit drafts, use media and request review. |
| Translator | Read assigned source material and edit target-language drafts. No publishing by default. |

Allow multiple roles per person. Preserve existing editors' capabilities with
explicit grants during rollout. Record membership changes, publication, deletion,
domain changes and administrative support access with actor, site, language,
time and revision. A parent administrator who needs editorial access receives
an explicit, audited site grant. Recheck rights when applying a pending action,
including after an administrator revokes a role.

## Languages and publishing

Treat the editor's interface language, a site's default language and the language
being edited as independent choices. The first multilingual site can keep the
existing editor interface while publishing in English and Spanish.

**URL policy.** Preserve current paths for the default language. Give additional
languages a reserved prefix. Before enabling Spanish, check `/es` and all paths
below it against current pages, categories, drafts and historical redirects.
Present conflicts for resolution before activation. Require an explicit URL move
plan when changing the default language. Language-specific domains can later be
added as explicit mappings to the same site and locale.

### One page, two publication histories

River page 42 has the same identity in both languages.

| | English | Spanish |
|---|---|---|
| Live path | `/notices` | `/es/avisos` |
| Published revision | 8 | 3, translated from English revision 7 |
| Private draft | None | 4, based on English revision 8 |
| Editor status | Published | Source changed, translation in review |

A Spanish reader still sees Spanish revision 3. A translator can compare English
revisions 7 and 8 beside the Spanish draft. Publishing Spanish revision 4 updates
only Spanish links, metadata and the public translation status. If English changes
again during review, show that difference before approval.

- Give each item a stable ID. Keep one translation record per item and locale
  with independent draft and published revision pointers. Store the source
  revision used for each translation. Restore into a draft and retain history.
- Start with shared layout and stable block IDs. Store translated values by block
  and field ID. A source layout change produces a proposed update for translators.
  Keep the last published layout intact until its translation is reviewed.
  Allow independent layouts later if actual pages require them.
- Resolve each internal link by site, content ID and requested language. Show
  published languages only in the language switcher and generated alternates.
  Emit a canonical URL, language metadata and sitemap entries for each live version.
- When no translation exists, do not publish a duplicate under the missing path.
  Offer an explicitly labeled link to the default language when available.
  A direct request for an unpublished path returns 404. Required links without a
  published destination block publication until corrected or explicitly redirected
  to an available language. Check incoming menu and content links before withdrawal.
- For time-sensitive notices, let a site require all designated languages to be
  reviewed as a group. Show the exact revisions and audiences before one atomic
  publication. Keep this optional so routine updates can publish independently.

### Collections and reusable blocks

A site can later define a **Service notices** collection. A list block on the
homepage selects active records for that site and language. A detail template
renders each record at its own stable address. A field binding points to a field
ID, so changing its display name does not break the template.

| Data | Localization |
|---|---|
| Notice ID, start and end times, affected service area | Shared values, formatted for the locale |
| Title, body, call to action, route and description | Translated per language |
| Notice type | Stable option ID with translated labels |
| Illustration and accessible description | Site-owned media reference with translated alt text per use |
| Related notice | Local record ID resolved to a published translation |

Changes to shared fields can affect multiple languages. Show every affected public
version and require authority for all of them before changing live output. Keep
shared draft values private. A parent may distribute a collection definition as
a versioned template. Each site adopts changes after reviewing field compatibility.
No customer records or uploads travel with that template.

### Future MCP support

Use the same application operations for the browser and MCP. Expose only sites
the caller can use. Require an explicit site and target language for writes, even
when a tool has a default reading context. A preview identifies the site, public
host, locale, item, revision and proposed change. Bind confirmation to that plan
and actor, then recheck membership, revision and domain mapping at apply time.
Reject stale approvals. A request to translate several pages should create
reviewable drafts and report missing references. Publishing is a separate action.

## Adoption plan

| Step | Work | Evidence needed to continue |
|---|---|---|
| 1. Establish the baseline | Inventory single-site assumptions in routing, login, storage, rendering, background jobs and release scripts. Capture synthetic single-site fixtures. | Existing addresses, redirects, editor grants and draft visibility have regression tests. |
| 2. Prove two roots | Run two synthetic sites from one build with separate site configurations and databases. Use one apex and one subdomain. | Each site serves its own homepage and same-named paths. Unknown hosts fail closed. Login and data isolation tests pass. |
| 3. Prove independent operation | Add scoped memberships, site selection, per-site jobs, release targeting and recovery checks. | Upgrade, pause and restore River while Lake serves traffic. Revoking River access preserves a user's Lake role. |
| 4. Prove a second language | Add translation histories, localized addresses, menu labels, link resolution and translation review on River. | Spanish publication, withdrawal and rename leave English and Lake intact. Existing default-language URLs remain valid. |
| 5. Pilot deliberately | Choose a real second site only after confirming ownership, domain, backup, identity and access requirements. | Both teams accept the workflow and an operator demonstrates recovery. |

For the first site, retain its database, media keys, published paths and stable
content IDs. Introduce translation records additively, map existing content to
the default language, compare rendered outputs, then switch reads. Keep the old
representation available during verification. Reverting reads after new edits
requires reconciling those edits first.

Build once and release to one target at a time. Verify that target's recovery
point, migration plan, maintenance state, public pages and guarded editor routes.
Stop on a failure before moving to the next site. Keep the previous compatible
build available per site. Do not automatically reverse schema or content changes.
A server-wide backup alone does not demonstrate a single-site restore.

### Pilot acceptance checks

Run these with intentionally overlapping IDs, paths, filenames and two languages.

- A River-only editor cannot list, preview, search, export, change or delete
  Lake content. Repeat through background work and future MCP actions.
- Editing both sites in separate tabs never changes the destination of a save.
  A River preview or approval fails on Lake even when the local IDs match.
- Rename River's primary hostname and a Spanish page. The original public URL
  reaches the new canonical URL in one redirect. No old callback or preview works.
- A missing translation, unpublished homepage or removed menu target cannot
  expose private content through the fallback page, search, feeds or sitemap.
- Deleting a River image leaves the Lake copy, cache and usage report intact.
  Running River's daily jobs leaves Lake's scheduled work due.
- Restore River's database and files together in isolation. Verify that Lake's
  newer edits, sign-in, uploads and public responses are unchanged.

## Decisions before implementation

1. **Parent authority.** Start with delegated team administration. Decide whether
   the parent ever needs emergency publishing access and how it would expire.
2. **Shared notices.** Start with independent publishing. Decide whether the
   teams need controlled copies or a single centrally managed notice on both sites.
3. **Language policy.** Identify content that requires simultaneous translation
   and content where a labeled link to the default language is acceptable.
4. **Hosting fit.** Verify independent runtime configuration, database accounts,
   TLS, scheduled jobs and targeted recovery on the intended host. If these are
   unavailable, prefer independent installations over weakening site boundaries.

Start by proving isolation and independent recovery on two synthetic sites
before changing a live site. Package extraction,
centralized cross-site editing, self-service provisioning and billing remain
separate decisions.
