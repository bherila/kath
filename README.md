# Katherine Herila

Katherine Herila's personal website, live at
[katherine.herila.net](https://katherine.herila.net). It is a Laravel app that
started from [`x-template`](https://github.com/bherila/x-template). There is no
login and no admin area.

## What lives here

| Path | What it is today |
|---|---|
| `/` | Home, with a short "just getting started" message |
| `/blog`, `/contact` | "Coming soon" placeholders |
| `/wedding` | Retired. Production redirects it to the separate Event gallery (see [Retired wedding hub](#retired-wedding-hub)) |
| `/up` | Laravel health check |

## Stack

- **Backend**: Laravel 13 on PHP 8.5
- **Pages**: Blade layouts. Page content and the navbar are currently mounted by React 19 (TypeScript)
- **Styling**: Tailwind CSS v4, built by Vite
- **Storage**: Cloudflare R2, through the `r2` and `r2_hls` disks in `config/filesystems.php`
- **Security headers**: `spatie/laravel-csp`. Inline scripts need `@cspNonce`
- **Hosting**: a cPanel account behind Cloudflare
- **Packages**: Composer for PHP and pnpm for JavaScript (never npm)

**Direction:** render pages in Blade, and use React only where a page needs real
interactivity. The Home, Blog, Contact and navbar components are static or nearly
so. The only substantial React feature is the retired wedding hub.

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

Home, Blog and Contact do not use the database, and sessions and cache use files,
so the placeholder values in `.env` are fine for working on them.

> **Do not put production database credentials in a local `.env`.**
> `.env.example` selects MySQL, and `composer setup` runs `migrate --force`
> against whatever `.env` names. If you need local tables, first set
> `DB_CONNECTION=sqlite` and delete the `DB_DATABASE` line.

## Project structure

- `routes/web.php` - every page and the legacy wedding API
- `resources/views/` - Blade layout and pages
- `resources/js/` - React entry points: `navbar.tsx`, `home.tsx`, `blog.tsx`, `contact.tsx` and `wedding.tsx`
- `resources/js/components/ui/` - shadcn-style components from the template, mostly unused
- `resources/css/app.css` - Tailwind entry point and color tokens
- `app/**/Wedding/` - the retired wedding hub
- `database/migrations/` - one table, `wedding_uploads`
- `tests/` - PHPUnit; `resources/js/**/*.test.ts(x)` - Jest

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

Tests always use SQLite in-memory. This is enforced in two places:

1. `phpunit.xml` sets `DB_CONNECTION=sqlite` and `DB_DATABASE=:memory:`.
2. `Tests\SafeTestCase` verifies the active test database at runtime.

This keeps tests away from any persistent or shared database, whatever `.env`
says.

## Where this is going

Neither of these is built yet:

1. **A Markdown blog** made of photos and videos, with media in R2.
2. **Optional login and a small CMS**: pages made of text, image and container
   widgets, where a container (such as "Two columns") can hold other widgets.

## CI and deployment

`ci.yml` runs on every pull request: build, type-check, lint, and the Jest and
PHPUnit suites for the areas that changed.

`deploy.yml` puts the site into production. **It is manual only**: merging to
`main` does not deploy. Run it from the Actions tab. It tests, builds, copies the
app to `~/kath-laravel/` with rsync, checks the server's PHP version and rebuilds
the config cache. The deploy job runs only when the `DEPLOY_ENABLED` variable is
`true`. Secrets are listed in
[`.github/workflows/README.md`](.github/workflows/README.md).

- **It does not run migrations.** Apply them separately, on purpose.
- **Keep the `.htaccess` step.** cPanel stores the site's PHP version in
  `public/.htaccess`, which rsync replaces. The workflow appends
  `htaccess-append.txt` first. Without it every page returns a 500 while the
  workflow still reports success.

## Retired wedding hub

`/wedding` was where guests watched the ceremony and shared photos and videos.
The Event gallery, a separate [Vora](https://github.com/bherila/vora) instance,
has replaced it. The old code is still here, switched off by two settings:

- `WEDDING_EXTERNAL_URL` is the Event gallery's HTTPS origin. When set, old pages
  redirect to its `/events` page, old API and write requests return 410 with the
  new location, and the maintenance commands do nothing.
- `WEDDING_MIGRATION_FROZEN=true` returns 503 for the old routes and stops
  maintenance. It is for use during a migration, before the redirect is set.

Leave both unset in development and tests. Do not unset `WEDDING_EXTERNAL_URL` in
production: only one app may manage the uploaded media.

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
