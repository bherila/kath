# Site settings

Open **Settings** in the editing menu. **Save settings** applies the whole form to the public site immediately. **Discard changes** reloads the current settings. If someone saved in another tab, reload and compare your edits before trying again. Editor access stays in the server configuration.

- **Site identity** sets the site name and the tagline on the default homepage. A custom homepage keeps its own content. Choose an accent for each theme. Links and buttons need at least 4.5 to 1 contrast against the site's surfaces. If a color fails, the form suggests a working alternative.
- **Categories** controls labels and order. Use the arrows to reorder. Renaming a label leaves its address and assigned posts intact. A new address is a single word or hyphenated phrase in lowercase, without the leading slash. Include at least one letter. Existing pages, previous addresses, pending page addresses and built-in routes take priority. Keep at least one category for new posts.
- To remove a category, remove any links from menus, change assigned posts and replace links or category lists in drafts and published content. Publish those changes before removing the category. Earlier versions remain available. If you restore one that used a removed category, update the draft before publishing.
- **Social links** appear in the public footer. Enter a readable label and an HTTPS URL for each public profile.
- **Search and sharing** sets the fallback description and preview image. Leave the description blank to use the tagline. Pages and posts use their own summaries. Choose a photo from the media library only if it is suitable for public sharing. **Remove** clears the selection without deleting the photo. External services may cache earlier previews.

## Implementation

The first release creates a singleton settings row. Until someone saves, the site uses the existing configuration defaults. Each request reads the row lazily. No route or configuration cache rebuild is needed after a change. Shared locks on content writes keep address and category validation consistent with a concurrent settings save. The settings revision prevents lost updates from multiple tabs.
