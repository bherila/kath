# Plan: adventure blog and visual editor

Status: proposed on 28 December 2026. Nothing below is built yet.

## Goal

A blog of Katherine's outdoor adventures that she can write and arrange herself in
a drag-and-drop editor. The editor should be reusable for other sites later.

## What was asked for

| Request | Phase |
|---|---|
| Blog in date order, newest first, with tagged categories | 1 |
| Categories: 14ers, Trail running, Backpacking, Skiing, Adventure travel | 1 |
| Sign-in through `id.bherila.net` | 1 |
| Drag-and-drop editor | 2 |
| Widgets are React components with visually edited props | 2 |
| Web-optimized photos | 3 |
| File attachments, on local storage first and S3-compatible storage later | 3 |
| GPX uploads, shown as a map | 4 |
| Reusable as a CMS template | 6 |

Not planned: CSS editing, comments, or several people editing one post at once.

## How it would work

**Readers get plain HTML from Laravel and Blade.** They download no React. Pages
load quickly, and search engines and link previews can read them.

**React runs the editor and defines the widgets.** When a post is published, its
widgets are rendered to HTML and saved beside the post's data, and Laravel serves
that HTML. The server needs no Node.js. A widget that must be interactive for
readers, such as the map, loads its own small script on pages that use it. After a
widget's design changes, a "republish all" action refreshes older posts.

**The editor is built on [Puck](https://github.com/puckeditor/puck)**, an
MIT-licensed React page editor. Each widget is a React component plus a list of
fields, and Puck builds the editing form from that list. A trial of version 0.24.3
with React 19 rendered nested columns to plain HTML. The editor is about 340 KB
compressed and loads only for signed-in editors. Puck is not yet at 1.0, so its
version should be pinned and upgraded on purpose.

**Posts are stored in SQLite**, a database kept in one file, with no database server
to run. Files in Git were considered, to avoid a database altogether. They do not
suit this editor well: autosaved drafts would each become a commit, publishing would
have to wait for a deploy, and the shared sign-in package needs a table of users.
Each post would be saved as JSON, so it can still be exported to Git.

**Uploads go through Laravel's storage disks**, starting with the server's own disk.
Moving to S3-compatible storage later means copying the files and changing settings.

## Widgets

| Widget | What an editor can change |
|---|---|
| Text | Formatted text, headings, lists, links |
| Photo | Image, description, caption, width (normal, wide, full) |
| Gallery | Photos, order, layout |
| Columns | Two or three columns that hold other widgets |
| Trip facts | Date, peaks and elevation, distance, elevation gain, route |
| Track | GPX file, map height, elevation profile on or off |
| File | Attachment and link text |
| Callout | Text and style, such as a tip or warning |

Choices such as width come from short lists, so posts stay consistent without anyone
editing CSS.

## Phases

Each phase is a separate pull request that leaves the site working.

### 1. Blog and sign-in

- Move the public pages to Blade, with a phone menu, page titles and link previews.
- Add posts, the five categories, category pages, and a list of 14ers climbed.
- Add sign-in through `id.bherila.net`, limited to a list of approved editors.
- Default local setup to SQLite, so nobody points a laptop at production.

*Done when* an approved editor can sign in, anyone else is refused, and a post
appears in its categories.

### 2. Editor

- Add Puck with the Text, Columns, Trip facts and Callout widgets.
- Autosave drafts. Add preview, publish, unpublish and earlier versions.

*Done when* Katherine can write, rearrange and publish a post without help.

### 3. Photos and attachments

- Make WebP copies of each photo in several sizes and remove its location data.
- Add the Photo, Gallery and File widgets.
- Accept only listed file types up to a size limit. Always serve attachments as downloads.

*Done when* a photo uploaded from a phone appears quickly, the right way up, and
with no location data. This is the first version worth launching.

### 4. GPX tracks

- Work out distance, elevation gain and an elevation profile from the file.
- Show the track on a map.
- Hide the first and last stretch of a track by default, so a run from home does not
  reveal an address. Offer the original file for download only when chosen.

### 5. Launch

- Add real posts and a home page introduction.
- Back up the database file and uploads every day to another location, and test a restore.
- Add migrations to the deploy workflow, with a backup taken first.

This can come straight after phase 3, with GPX added later.

### 6. Reuse

- Keep the site's name, categories, colors and menu in one settings file from phase 1.
- Move the CMS into its own template or package once a second site needs it. Doing it
  sooner would mean guessing what that site needs.
- Add S3-compatible storage.

## Risks and things to check

- **Backups matter from the first post.** Unlike files in Git, posts and photos on the
  server would have no second copy until backups run.
- **Hosting limits.** Check the server's upload size limit, SQLite support and image
  tools before phase 3. iPhone HEIC photos may need converting in the browser.
- **Map images** come from an outside service. Pick one that covers trips outside the
  US, check its terms, and allow it in the site's security policy.
- **Old wedding code.** The retired `/wedding` hub is the only real use of React today.
  Remove it once the new gallery is confirmed complete, and keep the redirect.

## Decisions needed

1. SQLite for posts, or files in Git with the limits described above?
2. Who can edit?
3. Is everything from the old wedding hub in the new gallery, so the code can go?
