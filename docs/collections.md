# Collections

Open **Collections** to define a set of reusable items. Create a collection,
give its fields labels and publish the fields before adding items. The name
field is required. You can change its label without breaking any saved values.
An item belongs to one collection. To show related items, add **Another
collection** and choose its destination. Select **Allow several** for a list.

## Editing and publication

- The **Fields** tab shows where fields have values. Reorder fields with the
  arrow buttons. A field's unit is displayed with the number. Defaults prefill
  new forms and omitted fields on new imports. On existing records, select
  **Use default** on a blank field to opt in.
- Enter one choice per line. To rename `West`, change its line to
  `West | Western range`. After publication, editors and readers see
  **Western range**. The stored value `West` stays the same in existing
  items, defaults, filters, imports and exports. To change the label again,
  edit only the part after the separator. Remove the separator and label to
  show the stored value again. An option used by a draft or live item or
  a saved or published list filter must be disconnected before removal.
- Save fields as a draft and check the comparison before publishing. If you
  need a new required field on an existing collection, publish it as optional
  first, fill it on every published item, then require it.
- In an image field, search the library by filename or upload a new image. Write
  a description for each use. **Remove** keeps the image in the library.
- A **Map location** field takes latitude and longitude, such as
  `39.1178, -106.4454`. Most map apps can copy them. Readers see exactly that
  place, so don't use one for a home.
- A **GPX track** field takes a track from the library or a new upload. As in
  the editor, the start and end are hidden unless you choose to show them, and
  publishing makes only the chosen version public. Exports hold the upload's
  key, not the file.
- The **Items** tab lets you search by name and filter by status. Existing
  items use the current *published* fields. Save an incomplete item with a
  name as a draft. Review both versions and publish when ready. Required
  values, links, related items and uploads are checked at publication.
- To publish several items at once, choose **Publish drafts** on the **Items**
  tab and tick the ones you want, or **All**. An item that was moved back to
  drafts is in the list too. If one can't be published, none are, and the page
  says why. Each page holds up to 200 items and is published on its own.
- Use **Review & history** to restore an earlier revision as a draft. Review
  the result before publishing. Old versions retain their original definitions.
  If a field they depend on is gone, restore the corresponding fields first.
- Withdrawing an item takes it offline. Archiving also moves it out of the
  active list. To recover it, filter by **Archived** and restore a version.
  Published references must be removed before withdrawal. Draft links to
  missing items block publication. Archiving a collection requires archiving
  its items and removing incoming collection relationships first.
- Built-in collections and their required structural fields are protected.
  Trips use their existing post editor and version history.

## Showing items on a page

1. Under **Layout & cards**, connect fields in display order. Choose which
   ones appear on repeated cards. Add text around a value, for example
   `Elevation ` and ` ft`. Both disappear when the field is empty.
2. Choose a sort field and direction, up to 100 results and an optional
   filter. To list high peaks first, sort by elevation descending and
   filter elevation with `>=` and `14000`.
3. To give each published item its own page, choose a path prefix such as
   `summits`. Publishing a new prefix or item slug preserves the former
   address as a redirect. Withdrawing the item takes its redirects offline.
   Trips already use their story pages.
   An item page links back to the first published page that lists its collection.
   Its first image and long text appear in shared links and search results,
   unless you choose otherwise under **Search and sharing** below.
4. Save the draft and select a published sample. The preview shows the
   sample and up to four matching cards. Links use current live destinations.
   Check **Publishing impact** and publish the saved layout.
5. Add one of the blocks below in the visual page editor. Choose the collection,
   preview it and publish the page. All blocks for this collection share its
   card fields and filter. New publications appear automatically.

An item page draws a map for a location or track field. Cards and tables show
them as text.

### Lists, maps and progress

- **List** shows cards, or a compact table that can be grouped by a choice or
  text field. It has as many items as **Layout & cards** allows. If trips can
  choose the collection's items, the table also has the dates of those trips.
- **Map**, set to **Places from a collection**, has a pin for each item with a
  location. A filled pin has a published trip. Opening a pin shows the item's
  card fields and its trips. The same places are in a list under the map.
- **Progress** counts how many items have a published trip, such as "12 of 58
  climbed". It can also count each group, such as a range. The collection must
  be one that trips link to.

Maps and progress cover every item that passes the filter, up to 1,000. All
three change by themselves when a trip is published or taken offline. Trips
from before collections count by the name of their peak, unless two peaks share
that name. Choices keep the order they have in the field, and items without a
value come last, under **Other**.

### Titles and meta tags from fields

**Search and sharing** on **Layout & cards** sets the browser title, search
description, share image and other meta tags of every item page. Use **Insert
field** or type `{` to add [a field](tags.md):

    {Name} · {Elevation} ft
    A {Elevation} ft peak in the {Range} Range. {Notes}

- A sentence, or a part between `·`, `|` or spaced dashes, is left out when one
  of its fields is empty. If nothing is left, the page uses its automatic text.
- Renaming a field updates the pattern. A field in use cannot be removed.
- The preview uses the selected sample. Changes go live when you publish the
  layout.
- **Hide from search engines** adds `noindex` to the collection's item pages and
  leaves them out of the sitemap. Anyone with the link can still open them.

The Trips collection has the same settings for every trip that has trip fields.
A trip's own search title or description comes first, and its cover stays the
share image.

For a trip, create each peak once and choose it in the trip's details.
Equal names stay separate. The 14ers page counts distinct linked peaks at
or above 14,000 feet from published trips in that category. Peak elevations
use whole feet. Renaming a peak updates the trips that refer to it.

## Moving data

**Import & export** operates on active items, including private drafts.
Store downloads privately. JSON preserves exact field types. CSV works well
for simple values and uses JSON in cells for media, links and lists. Cells
beginning with spreadsheet operators are prefixed with an apostrophe. Open
CSV files as text to avoid converting long numbers and dates.

For a first import, use a UTF-8 CSV file with field labels in the first row.
For example, a collection with Name, Price and Notes fields can take this file.

```csv
Name,Price,Notes
East shelter,0,No reservation needed
West cabin,22.50,Reserve ahead
```

To update existing items, edit a fresh export. Keep its site, collection,
published schema version, item IDs and item revisions. Missing columns preserve
existing values. An empty cell clears a value. For a new row, omit both the
item ID and revision. A matching name alone never updates another record.

Import up to 200 rows and 2 MB per preview. Expand each changed row to
compare it with the current draft. Confirm the preview within ten minutes
to save the whole batch as drafts. No publication or deletion is automatic.
The page that follows lists the imported drafts, already ticked, so you can
check and publish them together. If the schema or an item changed, create a
new preview. Trips can be exported but must be created and updated through
the trip editor.
