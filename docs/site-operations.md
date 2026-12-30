# Site operations

The first site uses the hostname from `APP_URL` when the site registry migration runs.
Use an HTTPS origin in production. Its editor list inherits `SITE_EDITORS` until an
operator replaces it. Other sites start with their own explicit list, which is empty
by default. Enter the sign-in provider's immutable account subjects. An email address
cannot grant access. Register each active primary's exact `/oauth/callback` URL with
the provider. Browser sessions must use host-only cookies.

The migration copies existing processed uploads into `sites/1/` on the configured
disk and checks each against its source before changing the schema. Confirm free
space and finish pending disk deletions first. Repair missing originals or interrupted
copies before retrying. Keep the original files and a tested backup of the whole
installation for recovery. There is no single-site rollback migration.

Each site starts with the default template and empty Trips and Peaks
collections. There is one editor permission and one content language per site.
If the original site has existing stories, inventory their free-text peak
names separately before adopting references. Legacy stories keep their old
editor and routes. No automatic name matching or conversion runs.

## Add a site

Provision DNS, TLS, trusted proxies and the callback first. Serve the same application
on each enrolled hostname. Verify control of the primary and aliases independently.
The command records the operator's attestation and makes no network requests.

Preview the change with synthetic hostnames and a sample identity.

```sh
php artisan sites:configure river.example.test --alias=www.river.example.test --editor=writer-1
```

Rerun with `--verified --apply` after checking every hostname and callback. Record the
returned immutable ID. Check `php artisan release:verify`, sign-in on the primary, the
alias redirect, public content and access by an editor of a different site. Use one
installation per independent storage, trust, credential or recovery boundary.

## Update one site

Always pass the intended ID when updating an existing site. These examples preview
changes for site 2. Append `--apply` to write them.

```sh
php artisan sites:configure river.example.test --site=2 --editor=writer-1 --editor=writer-2
php artisan sites:configure river.example.test --site=2 --clear-editors
php artisan sites:configure river.example.test --site=2 --disable
php artisan sites:configure water.example.test --site=2 --enable --verified
```

Omitting editor options keeps the current list. Supplying one or more replaces
the whole list. Disabling a site preserves all data and host claims. A new primary,
an added alias or re-enabling service requires fresh verification. Rotation keeps
previous verified hosts as public aliases. Keep DNS and TLS active there. Old hosts
reject admin routes, previews, callbacks and writes. Check for literal URLs in older
content before moving traffic.

## Background processing

Pass only the immutable site ID and resource IDs to a queue. Resolve an enabled site
and enter `$site->run(fn () => ...)` before loading content. The context restores
the previous site and URL origin on return or error. Serialized models require
site context even during restoration, before a job handler starts. Scheduled link
checks and analytics retention already enumerate enabled sites explicitly. Never
fall back to the first site when host or job context is missing.
