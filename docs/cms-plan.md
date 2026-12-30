# Plan: adventure blog and visual editor

Status: drafted on 28 December 2026. Phases 1 to 4 are built but not deployed.

Agreed so far: React and Laravel, blocks that can hold other blocks, and the block
tree saved in the database. The database is MariaDB.

## Goal

A blog of Katherine's outdoor adventures that she can write and arrange herself in
a drag-and-drop editor. The editor should be reusable for other sites later.

## What was asked for

| Request | Phase |
|---|---|
| Blog in date order, newest first, with tagged categories | 1 |
| Categories: 14ers, Trail running, Backpacking, Skiing, Adventure travel | 1 |
| Sign-in through `id.bherila.net` | 1 |
| Built on React and Laravel | 1 and 2 |
| Drag-and-drop editor | 2 |
| Blocks are React components with visually edited props | 2 |
| Blocks can hold other blocks | 2 |
| The block tree is saved in the database | 2 |
| Markdown text, and image + text with layout options | 2 and 3 |
| Web-optimized photos | 3 |
| File attachments, on local storage first and S3-compatible storage later | 3 |
| GPX uploads, shown as a map | 4 |
| Reusable as a CMS template | 6 |

Not planned: CSS editing, comments, or several people editing one post at once.

## How it would work

**Each block type is a React component plus a list of fields.** The editor builds
its form from the fields, and changing a field updates the block on the page. This
is the idea behind [N2 CMS](https://github.com/n2cms/n2cms), carried over to React:

| N2 CMS | Here |
|---|---|
| A part class with `[PartDefinition]` | A React component registered as a block type |
| `[EditableText]`, `[EditableEnum]` and similar | Field definitions beside the component |
| `[AvailableZone("Left", ...)]` | A named slot that holds other blocks |
| `[AllowedChildren]`, `[AllowedZones]` | The list of block types a slot accepts |
| Drafts and earlier versions of an item | Drafts and earlier versions of a post |

**The editor is built on [Puck](https://github.com/puckeditor/puck)**, an
MIT-licensed React page editor with these concepts built in. In a trial of version
0.24.3 with React 19, a block dragged from the palette into a column was saved in
the right place in the tree, and nested blocks rendered to plain HTML. The editor
is about 340 KB compressed and loads only for signed-in editors. Puck is not yet at
1.0, so pin its version and upgrade on purpose.

**The block tree is saved in the database as JSON, one tree per version of a post.**
Each block has a type, its field values and the blocks inside its slots. N2 stores a
row for each part instead. One tree per version makes saving, undoing and restoring
a post a single step; the cost is that finding every use of a block type means
reading the trees. Title, date and categories get their own columns, so lists and
category pages stay simple.

The server checks each saved tree against the same file the editor reads: known block
types, valid field values and allowed nesting.

**Readers get plain HTML.** When a post is published, its React blocks are rendered
to HTML and saved beside the tree, and Laravel serves that inside a Blade layout.
The server needs no Node.js, and search engines and link previews can read the page.
A block that must be interactive for readers, such as the map, loads its own small
script on pages that use it. After a block's markup changes, a "republish all"
action refreshes older posts.

**The database is MariaDB**, which the server already runs. Local development and tests
use SQLite, so a laptop never needs production credentials.

**Uploads go through Laravel's storage disks**, starting with the server's own disk.
Moving to S3-compatible storage later means copying the files and changing settings.

## Blocks

| Block | What an editor can change | Holds other blocks | Phase |
|---|---|---|---|
| Markdown text | Text, with headings, lists and links | No | 2 |
| Columns | Two or three columns and their widths | Yes, one slot per column | 2 |
| Section | Background and width | Yes | 2 |
| Trip facts | Route, distance, elevation gain, time | No | 2 |
| Image + text | Image, description, caption, position (left, right, above), size | Yes, in the text side | 3 |
| Gallery | Photos, order, layout | No | 3 |
| File | Attachment and link text | No | 3 |
| GPX track | File, start and end hidden or shown, map height, elevation chart on or off, download on or off | No | 4 |

The date and peaks come from the post's details and appear at the top of every post.

Columns cannot hold Columns or Sections at first. That keeps posts readable on phones.

Choices such as position and size come from short lists, so posts stay consistent
without anyone editing CSS.

## Phases

Each phase is a separate pull request that leaves the site working.

### 1. Blog and sign-in (built)

- Move the public pages to Blade, with a phone menu, page titles and link previews.
- Add posts, the five categories, category pages, and a list of 14ers climbed.
- Add sign-in through `id.bherila.net`, limited to a list of approved editors.
- Default local setup to SQLite, so nobody points a laptop at production.

*Done when* an approved editor can sign in, anyone else is refused, and a post
appears in its categories.

### 2. Editor (built)

- Add Puck with the Markdown text, Columns, Section and Trip facts blocks.
- Autosave drafts. Add preview, publish, unpublish and earlier versions.

*Done when* Katherine can write, rearrange and publish a post without help.

### 3. Photos and attachments (built)

- Make WebP copies of each photo in several sizes and remove its location data.
- Add the Image + text, Gallery and File blocks.
- Accept only listed file types up to a size limit. Always serve attachments as downloads.
- Add the "republish all" action. It is called "Refresh all posts" in the admin area.

*Done when* a photo uploaded from a phone appears quickly, the right way up, and
with no location data. This is the first version worth launching.

### 4. GPX tracks (built)

- Work out distance, elevation gain and an elevation profile from the file.
- Show the track on a map.
- Hide the first and last stretch of a track by default, so a run from home does not
  reveal an address.
- Offer a download only when chosen. It holds just what the map shows, not the original
  file, which also has times and heart rates.

### 5. Launch

- Add real posts and a home page introduction.
- CMS database and local upload backups are handled by the hosting platform. No additional application backup job is planned.
- The main branch deploys automatically with reviewed migration checksums. Manual releases require the exact pending list. JetBackup runs independently.

### 6. Reuse

- See the [multi-site and language proposal](multisite-and-languages.md) for
  an option that keeps development in this repository and gives each team its
  own site. Evaluate package extraction separately after a two-site pilot.
- Add S3-compatible storage.

## Risks and things to check

- **Recovery.** Use the hosting platform’s restore process for the CMS database and local uploads.
- **Hosting limits.** The server's PHP needs GD with WebP. Photos are compressed to fit
  its upload limit, but attachments are not, so a low limit restricts those.
- **Unused files** stay on the server and at their addresses. Add a way to delete them
  if that becomes a problem.
- **Map images** come from OpenTopoMap, a free service with no uptime promise. If it
  becomes unreliable, switch to another one.

## Decision needed

Who can edit? Each editor needs an `id.bherila.net` account.
