# Fields in text

Text can include values that the site already knows, such as a trip's date or the
number of 14ers climbed. Type `{` or choose **Insert field**, then pick a field.
It appears as a tag that you can move, copy, paste or delete with the text around it.

| Where | Fields |
| --- | --- |
| Story text, headings, captions, link text and trip facts | This trip's fields, or the page's title, and site fields |
| Summary, search title, description and meta tags | The same |
| Search and sharing in a collection's layout | The collection's fields and site fields |
| Headings and text in templates and shared components | The title of the page they appear on, and site fields |
| Page titles, tagline and default description in Settings | Site fields. Page titles use the page's title and the site name |

Names, addresses, menu labels and photo descriptions are plain text.

- **Values stay current.** Readers get the value at the time they open the page. Change
  a trip's date once and every mention follows.
- **Empty fields** show nothing. The review page lists them before you publish. In
  search text, the sentence or part around an empty field is left out too.
- **Copied text** has the names in braces, such as `{Trip date}`. Pasting it into
  another text box here turns them back into tags.
- **A dashed red tag** is not available in that text box, or its field was removed.

## Storage

Saved text holds IDs, such as `{happened_on}` or `{site.name}`, so renaming a field is
safe. `App\View\Tags` lists the fields for each place and fills them. To add a site field,
add it to `Tags::SITE` and `Tags::siteValues()`. Braces around anything else are ordinary
text. `resources/js/editor/tagField.ts` is the text box, built on Tiptap. Forms turn it on
with `data-tags` and the page editor uses `TagInput`.
