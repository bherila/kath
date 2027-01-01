# Katherine Herila

Katherine Herila's personal website: a blog of 14ers, trail runs, backpacking, skiing
and adventure travel. It is live at [katherine.herila.net](https://katherine.herila.net).

Editors arrange each post from blocks in a drag-and-drop editor. Posts can
hold photos, galleries, attachments and maps of GPX tracks. This is phases 1 to 4 of
[the plan](docs/cms-plan.md).

## What lives here

| Path | What it is |
|---|---|
| `/` | Published homepage or, by default, the latest posts |
| `/blog`, `/blog/{post}` | All posts, newest trip first, and each post |
| `/14ers`, `/trail-running`, `/backpacking`, `/skiing`, `/adventure-travel` | Category pages. `/14ers` also lists the peaks climbed |
| `/admin/analytics` | Daily readership and rankings for editors, with reports for individual posts and pages |
| `/admin/components` | [Design templates and reusable components](docs/composable-cms.md) |
| `/admin/collections` | [Define fields, publish items and import or export data](docs/collections.md) |
| `/api/v1/mcp` | [Optional editor connection](docs/cms-mcp.md), disabled by default |
| `/admin/menus` | [Publish header and footer links](docs/menus.md) |
| `/admin/media` | [Find, reuse and safely remove uploads](docs/media.md) |
| `/admin/health` | [Find broken links, missing alt text, unlinked pages and old drafts](docs/health.md) |
| Any text box | [Insert a trip's or the site's current values](docs/tags.md) |
| `/admin/settings` | [Edit site identity, colors, categories and social sharing defaults](docs/settings.md) |
| `/admin/pages` | Standalone pages and the homepage |
| `/admin` | Where editors write, publish and delete posts |
| `/login` | Goes to `id.bherila.net` to sign in |
| `/contact` | A "coming soon" page |
| `/sitemap.xml`, `/up` | Sitemap and health check |

## Running one or more sites

A single installation shares its database and media backend. Each verified
domain has its own editors, pages, collections, design and uploads. Follow
[Site operations](docs/site-operations.md) to configure domains and editors.
[Architecture notes](docs/multisite-and-languages.md) describe the isolation
model, rollout checks and future language support.

## Stack

- **Backend**: Laravel 13 on PHP 8.5
- **Pages**: Blade, served as plain HTML
- **Maps**: [Leaflet](https://leafletjs.com) with [OpenTopoMap](https://opentopomap.org), loaded only by posts that have a track
- **Editor**: React 19 and [Puck](https://github.com/puckeditor/puck), loaded only by signed-in editors
- **Styling**: Tailwind CSS v4, built by Vite
- **Database**: MariaDB in production, SQLite for local development; tests run on both
- **Sign-in**: [`bherila/auth-laravel`](https://github.com/bherila/auth-laravel)
- **Security headers**: `spatie/laravel-csp`. Inline scripts need `@cspNonce`
- **Hosting**: a cPanel account behind Cloudflare
- **Packages**: Composer for PHP and pnpm for JavaScript (never npm)

## Getting started

You need PHP 8.5, Composer, Node.js 22 or later, and pnpm.

```bash
git clone git@github.com:bherila/kath.git
cd kath
composer install
pnpm install
cp .env.example .env
php artisan key:generate
composer dev
```

`composer dev` runs the PHP server, queue listener, log viewer and Vite together.
To run only what the pages need, use `php artisan serve` and `pnpm run dev`.

The pages read posts from the database, so create the local tables once. `.env.example`
already selects a local SQLite file:

```bash
touch database/database.sqlite
php artisan migrate --database=sqlite
```

> **Do not put production database credentials in a local `.env`.**

## Signing in

Sign-in happens at `id.bherila.net`; this site stores no usable passwords. To set it up:

1. Register the site at the provider with the callback `https://katherine.herila.net/oauth/callback`,
   and give each editor access to it there.
2. Put `OAUTH_CLIENT_ID`, `OAUTH_CLIENT_SECRET` and `OAUTH_REDIRECT_URI` in the server's `.env`.
3. Ask each editor to open `/login`. They are refused and shown their account ID.
4. Add those IDs to `SITE_EDITORS`, separated by commas, and run `php artisan config:cache`.

People are matched by account ID, never by email. Removing an ID ends that person's
access on their next request. Until the client values are set, `/login` returns a 404.

## Pages and links

From Posts, open **Pages** to add a standalone page. Choose **Create homepage**
to use / or give a page an address such as /guides/packing. Publishing a
homepage replaces the default list of trips. Unpublishing it restores the list.
An address change takes effect on publication. Previous public addresses
redirect directly to the current address while the page is published. The
details screen lists these addresses. They stay reserved while the page is
offline and are freed when it is deleted. The homepage always stays at /.
Draft-only paths do not become redirects. Moving a page back to one of its
own addresses is supported.

Select text in a Text block, pick a page or post and choose **Insert or update
link**. Click inside a link to retarget it. Markdown stores `[Packing](page:42)`
as a reference to the immutable content ID. The rendered link follows the
current address, including after an older version is restored and published. Use ordinary
URLs for other websites. Local page addresses typed directly into Markdown
must be replaced with the picker before publishing.

The details screen lists published entries linking here. Open each source,
change its link, and publish those changes before removing the destination.
Drafts and older revisions never prevent removal. Publish checks every
destination again and reports missing or unpublished targets.

Apply the page paths and published links migration before activating this
release. It adds a unique nullable page path, allows standalone pages without
trip dates and creates the index of links in published content. The database
restricts deleting a referenced target and clears links when a source is deleted.

Run the page address migration before activating automatic redirects. Pause
page edits during rollout so the initial address list reflects the current
published state. It cannot recover addresses changed before this release.

## Review a draft

**Save draft** keeps the details and content private. **Save and review** compares
them with the public version. From the block editor, **Review** waits for
autosave first. Check the proposed address and affected links, then **Publish** or
**Keep draft**. A proposed move does not reserve the new address. The site checks
it again on publication.

If another tab changes the draft, choose which details to keep for each field.
Reopen the review before publishing. **Discard changes** resets the draft to the
live version. Under **Earlier versions**, preview a snapshot and choose **Restore
to draft**. Both actions preserve the draft being replaced. Restoring a
content-only version keeps the current draft details. If the old address has been
taken, choose another address or keep the current one.

Apply the post details migration before serving this editor. Existing entries use
their current details until edited. Rolling back the schema drops draft metadata
and version details. Preserve those columns before any rollback.

## Offline editing and reading

In **Posts** or **Pages**, choose **Enable offline editing** once on a trusted
device. Wait for the sync count, then bookmark **Open offline editor**
(`/offline-editor.html`). It downloads the block editor and the draft bodies of
all existing posts and pages on this site. Open the bookmark to switch between
them or reopen a draft without a connection. Creating an entry, changing
details or design, media uploads, live previews and publication require a
connection. Media is referenced by its existing address, so an image or map
may be unavailable offline.

Every block edit goes to IndexedDB first, even online. Without offline editing
enabled, a local draft is retained only until the server acknowledges it.
The editor retries on reconnect. Other queued drafts sync in the editor,
the offline list or an admin page. If all tabs are closed, reopen one to sync.
An expired session needs a fresh sign-in to the same account. If someone
changed the server revision, **Compare drafts** shows both versions. Combine
edits manually or choose which body to keep. Nothing publishes automatically.

Local copies belong to this browser profile. Anyone using it may be able to
read them. Signing out or disabling offline editing removes offline access
and retains unsynced changes for the same account. Clearing site data or
running out of browser storage can lose local work. Check that the editor
says **Saved** before switching devices. Use HTTPS (or localhost) with IndexedDB, Web Locks
and service workers enabled. Avoid private browsing windows, which can drop
offline copies between visits. Offline downloads use the built Vite assets.

Readers can choose **Save for offline reading** on a published article, then
bookmark **Offline library** (`/offline.html`) or add it to the home screen.
The saved snapshot includes public photo copies and downloadable GPX tracks.
Map tiles, external images and other attachments need a connection. Save the
article again to update it, or use **Remove** in the library. Copies remain
on the device even if the article is later unpublished.

## How the editor works

Click a tile in **Toolbox** to add it below the selection, or drag it into place.
When a new block needs content, its settings open automatically. On a phone, tap
**Toolbox** to add another block, or tap **Settings** again to close the panel.
Rotating into the phone layout restores the phone preview.

**Recently used** shows up to three block types per editor and site on this browser.
It remembers only their names. Search always shows each matching block once.

Each block type has three parts:

1. **An entry in `resources/js/editor/blocks.json`**: its name, the fields an editor can
   change, and which blocks may go inside it. React builds the editor's forms from this
   file, and Laravel checks every save against it.
2. **A React component in `resources/js/editor/blocks.tsx`**, styled in `resources/css/app.css`.
3. **A tile in `resources/js/editor/Toolbox.tsx`**: its short name, drawing and group.

To add a block, add all three. If it uses an HTML tag that no block has used before, allow that
tag in `app/Blocks/BlockHtml.php`.

The editor syncs the draft about a second after each change, both as a tree of blocks and
as HTML. Laravel cleans the HTML and resolves internal links and trip lists when someone
visits the page. The server needs no Node.js.

- Readers see the last published version until someone publishes again.
- The details and content share one revision, including the title, summary, address, trip date, categories and peaks.
- Every publish keeps a version. Bringing one back replaces the draft, not the live post,
  and keeps the replaced draft as a version too.
- Only one tab in a browser profile may edit the same draft at a time.
- **Changing a block's component does not change existing posts** until someone presses
  **Refresh all posts**, linked from the list of posts. It redraws every post and earlier
  version, and publishes nothing. Changes to the CSS apply everywhere at once.

Puck adds style tags while it runs. `resources/js/editor/signStyles.ts` gives them the
page's nonce, so the editor has the same security policy as every other page. Puck is not
yet at 1.0, so its version is pinned. After upgrading it, drag a few blocks and check the
browser console for policy errors.

## Shared display presets

Select a Gallery or Map in the editor. Open **Display presets**, enter a
name, and choose **Save current settings**. Editors on this site can open the
panel on any device while online, choose a preset and click **Apply**. The
choices are copied into the selected block. Publishing still takes a separate step.

- A gallery preset remembers the layout, thumbnail shape and fit.
- A map preset remembers the map height, chart visibility, layout, units and
  which statistics to show. Start and end visibility and downloads stay as set
  on each track.
- Presets never copy files, captions, image descriptions or focal points. Deleting
  a preset removes it for all editors on this site. Existing blocks keep their
  settings. Each site can save up to 40 names per block type.

## Photos and attachments

**Trip covers.** Use **Cover image** on a saved trip to choose an optional
[card and sharing image](docs/media.md#trip-covers). Publish to update all lists.
The **Image** field keeps the existing photo format and processed copies.

**Photos.** The browser turns each photo upright and shrinks it to at most 2560 pixels
before sending it. The server then makes WebP copies up to 480, 960, 1600 and 2560 pixels
wide, and each reader's browser picks the smallest that looks sharp. Both steps draw the
picture afresh, which leaves out its metadata, including where it was taken.

- **Originals are not kept.** Editors should keep their own.
- A browser can upload only the photo types it can open. iPhone HEIC photos may need
  saving as JPEG first on a computer.

In a Gallery, drag a photo by its handle or use Up and Down. For two or three photos
across, choose square, landscape, widescreen, portrait or original proportions.
**Cover** fills each tile by cropping the edges. Choose a point on the photo to keep
that area in view. **Contain** shows the whole photo. Stacked photos keep their
own proportions. Readers can open a photo and swipe or use the arrow keys to browse
that gallery. Escape closes the viewer.

**Attachments** can be PDF, Word, Excel, CSV or text files up to 20 MB. They are always
served as downloads. Photos and ZIP files are refused as attachments, because they would
keep any location data. Attachments are not altered, so check a document for private details.

## Live trip lists

Drag a list onto a page or post, including into a section or column. Give it an optional
heading. Automatic lists show up to four posts by default. Set **Maximum posts** to
change that, up to twelve.

- **Latest posts** shows published trips in descending order of trip date.
- **Posts by category** uses the category you choose.
- **Related posts** finds trips that share any category with this trip. For a standalone
  page such as the homepage, choose **Posts by category** instead.
- **Featured trips** lets you choose up to twelve published trips and move them into
  display order. A published selection appears as an incoming link on the trip's details
  screen. Remove the selection and publish that change before taking the trip offline.

The canvas uses the choices available when you opened the editor. **Preview** shows
current results. Readers never see the current trip, standalone pages or empty lists.
Only a marker goes into saved HTML. The list settings come from the version being
viewed, and the cards always use current published titles, summaries and links.
Automatic lists update as trips come and go. If a draft or restored version features
a trip that is no longer available, remove or replace it before publishing.

## GPX tracks

The **Map** block shows a GPX track or the places in a collection. For places, see
[Lists, maps and progress](docs/collections.md#lists-maps-and-progress). In saved
posts and `blocks.json` the block is still named `Track`, so older posts and versions
work without a migration.

For a track, an editor uploads a GPX file, and the post shows it on a map with an elevation chart, the
distance, the elevation gain and the highest point. In **Map and elevation chart**,
choose stacked (the default), equal columns or a wider map or chart. The map comes
first. Narrow blocks stack automatically. If the chart is hidden or the file has no
elevations, the map uses the full width. Readers can select **Expand map** to fill
the screen with the map and its linked elevation chart.

Choose miles or kilometers for distance and feet or meters for elevations on each
track. The chart and its readout use those units too. You can hide any of the
three figures below the map independently. Hiding a figure changes its display
only. It does not remove data from the route or download.

**The start and end are hidden by default**, so a run from home does not reveal an address.
Everything near them is left out, even where the track passes there again. The hidden area
is centered on a grid square rather than on the start itself, so several runs from one
place don't point to it. It reaches at least a quarter of a mile (400 m) from the start,
and usually about half a mile.

- Readers can still tell the neighborhood. In open country, that may be a single house.
- The distance and other numbers cover only the part shown, because the full distance
  would help someone work out the start. To give the full distance, type it into a Trip
  facts block.
- An editor can choose to show the whole track, for example from a trailhead.
- Publishing a hidden track removes public access to the whole route once its last
  live use ends. Readers may still have downloaded or cached the earlier route.

**The uploaded file is not kept.** Only places and elevations are, so times, heart rate
and names are gone. If an editor offers a download, readers get a new GPX file holding
only what the map shows.

Elevation gain skips rises under 5 meters, which are mostly GPS error. Watches and apps
each do this differently, so expect a slightly different number from theirs.

**The maps come from OpenTopoMap**, a free volunteer service that covers the whole world.
It asks for the credit shown on each map and promises no uptime. When it is down, the
track still shows on an empty background. Readers' browsers fetch the map images straight
from it. To use another service, change `resources/js/track/map.ts` and
`app/Csp/MapImages.php`.

## Where uploads are kept

An editor can reuse a file after removing a block. Only files selected in
published content or the site's public preview are available to readers.
Local storage is the default. The [media guide](docs/media.md) covers optional
S3 storage, redirects, edge delivery, withdrawal and cleanup.

## Project structure

- `config/site.php` - editable defaults for the site name, tagline and categories, plus the server-managed editor list
- `routes/web.php` - every page
- `app/Models/Post.php` - posts, and the list of 14ers climbed
- `app/Models/PostVersion.php` - what was published, and drafts that were replaced
- `app/Models/Upload.php`, `app/Uploads/` - photos, attachments and GPX tracks
- `resources/js/track/` - draws the map and elevation chart
- `app/Blocks/` - checks saved blocks and cleans their HTML
- `app/Auth/`, `app/Models/User.php` - who may edit
- `app/Http/Controllers/` - public pages, sign-in and the admin area
- `resources/views/` - Blade layout and pages
- `resources/js/editor/` - the visual editor and its blocks
- `resources/css/app.css` - colors, components and blocks
- `tests/` - PHPUnit. `tests-ts/` - Jest

## Validation

### Frontend

```bash
pnpm run type-check
pnpm run lint
pnpm run test
pnpm run build
```

Oxlint remains the type-aware linter, with import/export sorting and React Compiler
config/gating hosted by its JS plugin API. Narrow optional-peer metadata keeps those
rule packages without installing the ESLint engine. Biome runs only the
imports-only check; its formatter and assist features are disabled. Automatic JSX
does not consume a legacy `React` binding, so this check now reports that binding
as unused too. Reviewed cleanup retains React module initialization when necessary
through a bare import; unused locals remain permitted.

`pnpm run lint` checks both tools without editing files. `pnpm run lint:fix` applies
Oxlint fixes and checks imports. Deliberate import removal is separate:
`pnpm run lint:unused-imports:fix -- resources/js/path.tsx`. It requires explicit
paths and uses Biome's unsafe removal fix only for `noUnusedImports`; inspect the
result for comments and module initialization. Existing bare side-effect imports
remain intact. Use `// biome-ignore lint/correctness/noUnusedImports: reason` for
an intentional unused import.

`pnpm run lint:test` exercises invalid/valid rules, severity, scopes, sorting and
fixes. `pnpm run toolchain:check` reads active installed package manifests and lock
identities, rejecting the ESLint engine and classic compiler aliases while allowing
optional peer declarations and pure `eslint-*` rule/type packages. CI runs both
after a fresh frozen-lockfile install; full validation stays in CI.

### Backend

```bash
./vendor/bin/pint --test
composer test
```

## Database Safety

Tests empty the database they use, so they only accept one made for them. This is
enforced in two places:

1. `phpunit.xml` selects SQLite in memory. `phpunit.mariadb.xml` selects a disposable
   MariaDB named `kath_test` on this machine, port 33306.
2. `Tests\SafeTestCase` checks the active database at runtime and refuses any other.

This keeps tests away from any persistent or shared database, whatever `.env`
says.

`composer test` uses SQLite and needs no setup. CI also runs every test on MariaDB, like
production, and a release waits for both. To run that locally, start a throwaway server
(give it a few seconds), then run the tests:

```bash
docker run --rm -d --name kath-test-db -p 127.0.0.1:33306:3306 \
  -e MARIADB_RANDOM_ROOT_PASSWORD=1 -e MARIADB_DATABASE=kath_test \
  -e MARIADB_USER=kath_test -e MARIADB_PASSWORD=kath_test mariadb:10.11
composer test:mariadb
docker stop kath-test-db
```

## Where this is going

The hosting platform handles CMS backups. Launch work includes real posts. See
[the plan](docs/cms-plan.md).

The [multi-site and language proposal](docs/multisite-and-languages.md) describes
how independent teams could run sites on their own domains or subdomains from one build.

## Reader analytics

Editors can open Analytics from the editing menu or follow the Analytics link beside a post or page. The 7, 30 and 90 day windows include today in UTC. Each report compares views with the preceding equal period and shows a daily breakdown. Counts start at deployment. A page keeps its history across title and address changes. Deleted content still contributes to historical totals.

Successful public document navigations count on the original GET. Reloads can count again. Requests without document navigation headers, known bots, prefetches, editor visits, drafts, redirects, errors, media and admin pages are excluded. The write runs after the response. Failed writes leave the page usable and undercount views.

The Privacy choices element offers an optional 30-day host-only browser cookie. It starts in the footer and can move to any template or shared component, and through a Shared component block to a page such as `/privacy`. While no live design shows it, nobody can withdraw permission, so the site ignores the cookie. Do Not Track and Global Privacy Control suppress identifier processing while anonymous views still count. Separate keyed HyperLogLog estimates for each day and content ID, and for the site as a whole, cover only opted-in browsers. Estimates have typical error around 3% for large samples. Do not sum them across days or articles. The counters contain no event log, raw identifiers, IP addresses, query strings or referrers.

The country and city rankings show the ten largest counts and their shares of all views in the selected window.
A trusted edge supplies an approximate country in `CF-IPCountry`. On each participating site, set
`X-Reader-City` to `ip.src.city` with a Cloudflare request header transform that replaces any inbound value.
Keep the proxy trust list restricted to the edge. Do not enable a zone-wide transform for unrelated domains.
Missing or unknown countries count only toward the existing view totals. A missing city still counts toward
the country. VPNs can shift estimates and same-named cities in a country count together.

If the web server restores the visitor address before PHP runs, Laravel cannot recognise the
proxy by its network address. For this case, have the same rule set `X-Reader-Edge` to a private
random 32-byte value encoded as lowercase hex. Set `READER_EDGE_DIGEST` on the host to the
hex SHA-256 of the primary hostname, a colon and the hex marker, with no newline. Refresh the
configuration cache. Keep the marker out of logs and responses. This optional check applies
only to location counts and grants no other trust to the request.

Each location count belongs to an existing daily row for one site and published page ID, post ID or named
section. The composite key adds country and city to the daily row ID. Each matching view increments that
count once. Site reports sum the same counts. The location table stores no browser estimates, timestamps or
individual visits. Deleting an expired parent row also deletes its location counts. Historical totals stay intact.

The scheduler clears earlier days’ registers and expires daily totals older than a year at 00:05 UTC. The first recorded visit each day also runs cleanup. The release check requires both `daily_page_views` and `daily_page_locations`.

## CI and deployment

`ci.yml` runs on every pull request: build, type-check, lint, and the Jest and
PHPUnit suites for the areas that changed. `mariadb.yml` runs PHPUnit on MariaDB beside
them, and again before each release.

Pushes to `main` automatically release the tested revision. Only pending migration
files pinned for automatic deployment in `scripts/deploy/reviewed.sha256` may run
unattended. Review new migrations and include their checksums in the PR.
A manual dispatch accepts an explicit ordered list instead. Continuous hosting
backups cover both the database and uploads. The workflow verifies the plan before pausing the site,
transfers the release, applies only those migrations and checks the application
before reopening. A failure can leave the site in maintenance mode. See the
[release and recovery guide](.github/workflows/README.md) before starting.

- **The server's PHP needs the GD extension with WebP** for photos, and the XML reader and
  writer extensions for GPX tracks. Set `upload_max_filesize`
  to 20M and `post_max_size` to 25M for large attachments. PHP's usual limit is 2 MB.
- **Keep the `.htaccess` step.** cPanel stores the site's PHP version in
  `public/.htaccess`, which rsync replaces. The workflow appends
  `htaccess-append.txt` first. Without it every page returns a 500 while the
  workflow still reports success.

## Retained upload data

The former gallery has moved to a separate site. Keep the original storage
buckets, the `wedding_uploads` table and its three migrations. The gallery may
still use the buckets, and the migration history must match production.

### Deploying the Event gallery

This repository also holds the **Deploy Event gallery** workflow, which deploys a
pinned Vora release through the `event-prod` GitHub environment. To upgrade, open
a PR that changes both the reusable workflow SHA and `source_ref` in
`.github/workflows/deploy-event.yml`, then run the workflow after merging.

Set the environment's SSH secrets and variables from Vora's
[Event instance guide](https://github.com/bherila/vora/blob/main/docs/event-instances.md).
Keep server configuration, credentials and migration manifests out of this
public repository.

## License

Private - All rights reserved
