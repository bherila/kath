# Composing a site

A template arranges shared components around a page's own content. The default
template includes the header, one content slot and the footer. A landing page
can use a different template. A navbar can sit inside a header, and a newsletter
invitation can appear in both the footer and individual pages.

## Editing in context

1. Open a page. Selecting a shared instance shows its name and **Edit component**.
   Follow the breadcrumb from page to template to header to navbar. Going back
   preserves unsaved work and returns to the same context.
2. Edit links right there. Internal links keep their target IDs and resolve
   current routes. External links keep URLs. Provide an ordered keyboard-accessible
   alternative to dragging and a mobile preview.
3. A change belongs to the selected definition. Show **Used on** with a count,
   links to affected pages and layouts, and representative previews. One navbar
   shared through multiple headers should count each affected page once.
4. Saving a component creates a draft. Publishing a page never implicitly
   publishes a shared draft. Publishing the component advances its live revision
   everywhere, including existing pages, without copying HTML into each page.
   Recheck conflicts and dependencies before committing. Resolve and cache by
   site, definition ID and publication revision. Restoring creates a new draft.
5. Removing an instance changes only its parent. Archive definitions only after
   replacing published uses. Reject recursive composition, including indirect
   loops. A broken draft can be repaired but cannot go live.

Keep editor navigation, authentication and privacy controls available even when
a public template omits navigation. Support light, dark and system preference.
Use the shared Blade and React component library's accent tokens, preserve custom
site colors and keep the editor shell legible while previewing another theme.
Test contrast, keyboard focus, reduced motion and phone layouts in both themes.

## Collections

A site editor can draft and publish schemas and items. Each item has one owning
collection. Field and choice identities survive renames, label changes and
reordering. Values use stable field IDs in JSON. Keep site ownership, versions,
addresses and relationships relational. Use typed single and multiple references
to items, pages or trips. Derive reverse links from the same relationship.
Bind one compatible field per element. An absent value hides its surrounding
text. Zero and false remain meaningful.

Support text, Markdown, numbers with units, dates, datetimes, single and multiple
choices, booleans, images, galleries, files, links and references. Allow a label,
help, required flag and compatible default. Require a lossless conversion for
a type change. Block destructive schema changes while values or dependencies
remain. Show the affected items, layouts, filters and templates. Preserve old
schemas with history. Archiving must never silently discard values. Validate
older drafts against the live schema before publication. Keep a tombstone for
archived IDs so a later record with the same name cannot inherit old links.

The first consumers are Trips and Peaks. Keep trip story blocks, dates, covers,
category routes and history intact. Link to peak IDs. Use reverse links for
climbs and numeric elevation for ordering and the inclusive 14,000-foot filter.
Never merge two mountains just because names match. Recheck for new records
before release and stop for reconciliation if any legacy data appeared.

## Storage and delivery

Use the same application services for browser edits, reviewed CSV and JSON
imports and individually confirmed MCP operations. JSON is the initial storage
format. Keep physical column names out of bindings, filter definitions, exports
and public URLs. If measured workloads require a dedicated table later, build
a typed read projection for a single collection keyed by site and item. Backfill
from versioned JSON, catch up concurrent edits, compare results and switch reads
behind a reversible configuration change. Never run DDL from the editor.

Release together after the [site isolation checks](multisite-and-languages.md#rollout-and-acceptance-checks)
and synthetic end-to-end tests. Keep deployment separate from implementation.
Defer granular roles, translation workflows, cross-site sharing, a site directory
UI, formulas, package extraction and a plugin marketplace.
