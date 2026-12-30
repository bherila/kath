# Composing a site

A template arranges shared components around a page's own content. The default
template includes the header, one content slot and the footer. A landing page
can use a different template. A navbar can sit inside a header, and a newsletter
invitation can appear in both the footer and individual pages.

## Editing in context

1. In page or post details, choose **Page template**. **Edit template** and the
   component shortcuts follow your selection immediately. For example, open
   **Edit Header**, then **Edit shared component** beside Navigation. In the
   visual editor, select a shared block to see its own edit link. Each opens
   another tab. Switch back to resume the original form at the same spot.
   Save before closing or refreshing a tab. Design edits have no autosave.
2. In **Design**, create a template or shared component. Use **Add element**,
   choose the element type, then move it with the up and down buttons.
   Templates need exactly one **Page content** slot. A component can contain
   another published component, provided the nesting does not loop. Removing
   an instance changes only the design you are editing.
3. Choose **Save draft and preview**. Compare the saved design with the
   published version at **Full width** and **Phone**. This is a width preview
   with a page-content placeholder and published child components. It does
   not simulate a device or combine drafts from other tabs. After publishing
   a child, save your work and refresh the parent to see the change.
4. For **Main links** or **Footer links**, open **Edit navigation links**.
   Choose a page to follow its address changes or enter an external HTTPS
   address. Use the arrows to reorder links, then check **Phone** in the
   menu preview. **Publish menus** updates both menus across the site
   immediately, independent of design drafts. Publish or discard menu changes
   before editing a design in the same tab. Save design edits first or open
   menus in another tab.
5. Check **Where it appears** for parent designs, published posts and pages,
   and site-wide uses. A page counts once even if it reuses a component.
   **Publish** updates every live use of this design. Publishing a page
   leaves its shared drafts private. If the affected designs or pages changed
   during review, review again before publishing.
6. For an earlier version, use **Restore to draft** and review it before
   publishing. Replace live uses before archiving a component or template.
   Drafts with an archived dependency need a replacement before publication.

Headings and text can include [the page's title and site fields](tags.md).

**Privacy choices** explains page view counts and lets a reader join daily
estimates. Show it as a link that opens, which suits a footer, or in full. To put
it on a page such as `/privacy`, add it to a shared component and insert that with
the **Shared component** block. If no published design shows it, the site stops
using its optional cookie.

The editor keeps its own navigation and theme switch even when the public
layout omits them. Open **Design** → **Theme colors** to adjust the site palette.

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
