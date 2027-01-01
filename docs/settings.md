# Site settings

The editing menu has a page for each group of settings: **General**, **Colors**, **Categories**, **Social links** and **Search and sharing**. **Save** applies that page to the public site immediately and leaves the others alone. **Discard changes** reloads the current settings. If someone saved in another tab, reload and compare your edits before trying again. Editor access stays in the server configuration.

- **General** sets the site name and the tagline on the default homepage. A custom homepage keeps its own content.
- **Colors** sets a palette, or your own accent for each theme. Links and buttons need at least 4.5 to 1 contrast against the site's surfaces. If a color fails, the form suggests a working alternative.
- **Categories** controls labels and order. Use the arrows to reorder. Renaming a label leaves its address and assigned posts intact. A new address is a single word or hyphenated phrase in lowercase, without the leading slash. Include at least one letter. Existing pages, previous addresses, pending page addresses and built-in routes take priority. Keep at least one category for new posts.
- **Shows** can put one of your published pages at a category's address, such as `/14ers`. The page's own address then redirects there. Add a **Posts by category** block to the page to keep the list of posts. To go back, choose **List of its posts**. That also happens by itself while the page is offline.
- To remove a category, remove any links from menus, change assigned posts and replace links or category lists in drafts and published content. Publish those changes before removing the category. Earlier versions remain available. If you restore one that used a removed category, update the draft before publishing.
- **Social links** appear in the public footer. Enter a readable label and an HTTPS URL for each public profile.
- **Search and sharing** sets the format of page titles, such as **Page title** · **Site name**, the fallback description and preview image, and meta tags for every public page. Leave the description blank to use the tagline. Pages and posts use their own summaries. Choose a photo from the media library only if it is suitable for public sharing. **Remove** clears the selection without deleting the photo. External services may cache earlier previews.

## Titles and meta tags

Each saved page and trip has its own **Search and sharing** section: search title, search description, whether to add the site name, **Hide from search engines** and other meta tags. Pages can also have a share image. Trips use their cover. These are part of the draft, so they go live when you publish, and restoring an earlier version brings them back.

The first of these with a value is used:

1. The page's or trip's own setting.
2. The [collection's pattern](collections.md#titles-and-meta-tags-from-fields), for trips and item pages.
3. The title, summary or first image of the page.
4. The defaults in **Search and sharing**.

Write other meta tags one per line as `name = content`, or paste a complete `<meta>` tag from another service. A page's tag replaces a site-wide tag with the same name. Tags that the site sets itself, such as `description` and `og:title`, are refused. Hidden pages get `noindex` and are left out of the sitemap, but anyone with the link can still open them.

## Implementation

The first release creates a singleton settings row. Until someone saves, the site uses the existing configuration defaults. Each request reads the row lazily. No route or configuration cache rebuild is needed after a change. Shared locks on content writes keep address and category validation consistent with a concurrent settings save. The settings revision prevents lost updates from multiple tabs.
