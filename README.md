# Katherine Herila

Katherine Herila's personal website: a blog of 14ers, trail runs, backpacking, skiing
and adventure travel. It is live at [katherine.herila.net](https://katherine.herila.net).

The blog and sign-in described here are phase 1 of [the plan](docs/cms-plan.md).
A post has a title, date, summary, categories and peaks. Post bodies arrive with the
drag-and-drop editor in phase 2.

## What lives here

| Path | What it is |
|---|---|
| `/` | Introduction and the latest posts |
| `/blog`, `/blog/{post}` | All posts, newest trip first, and each post |
| `/14ers`, `/trail-running`, `/backpacking`, `/skiing`, `/adventure-travel` | Category pages. `/14ers` also lists the peaks climbed |
| `/admin` | Where editors write, publish and delete posts |
| `/login` | Goes to `id.bherila.net` to sign in |
| `/contact` | A "coming soon" page |
| `/wedding` | A link to the wedding gallery, which is a separate site |
| `/sitemap.xml`, `/up` | Sitemap and health check |

## Stack

- **Backend**: Laravel 13 on PHP 8.5
- **Pages**: Blade, served as plain HTML. React 19 is installed for the visual editor in phase 2
- **Styling**: Tailwind CSS v4, built by Vite
- **Database**: MariaDB in production, SQLite for local development and tests
- **Sign-in**: [`bherila/auth-laravel`](https://github.com/bherila/auth-laravel)
- **Security headers**: `spatie/laravel-csp`. Inline scripts need `@cspNonce`
- **Hosting**: a cPanel account behind Cloudflare
- **Packages**: Composer for PHP and pnpm for JavaScript (never npm)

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

The pages read posts from the database, so create the local tables once. `.env.example`
already selects a local SQLite file:

```bash
touch database/database.sqlite
php artisan migrate --database=sqlite
```

> **Do not put production database credentials in a local `.env`.**

## Signing in

Sign-in happens at `id.bherila.net`; this site stores no usable passwords. To set it up:

1. Register the site at the provider with the callback `https://katherine.herila.net/oauth/callback`,
   and give each editor access to it there.
2. Put `OAUTH_CLIENT_ID`, `OAUTH_CLIENT_SECRET` and `OAUTH_REDIRECT_URI` in the server's `.env`.
3. Ask each editor to open `/login`. They are refused and shown their account ID.
4. Add those IDs to `SITE_EDITORS`, separated by commas, and run `php artisan config:cache`.

People are matched by account ID, never by email. Removing an ID ends that person's
access on their next request. Until the client values are set, `/login` returns a 404.

## Project structure

- `config/site.php` - the site's name, tagline, categories and editors
- `routes/web.php` - every page
- `app/Models/Post.php` - posts, and the list of 14ers climbed
- `app/Auth/`, `app/Models/User.php` - who may edit
- `app/Http/Controllers/` - public pages, sign-in and the admin area
- `resources/views/` - Blade layout and pages
- `resources/css/app.css` - colors and component styles
- `tests/` - PHPUnit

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

Next is the drag-and-drop editor, then photos and attachments, then GPX maps. See
[the plan](docs/cms-plan.md).

## CI and deployment

`ci.yml` runs on every pull request: build, type-check, lint, and the Jest and
PHPUnit suites for the areas that changed.

`deploy.yml` puts the site into production. **It is manual only**: merging to
`main` does not deploy. Run it from the Actions tab. It tests, builds, copies the
app to `~/kath-laravel/` with rsync, checks the server's PHP version and rebuilds
the config cache. The deploy job runs only when the `DEPLOY_ENABLED` variable is
`true`. Secrets are listed in
[`.github/workflows/README.md`](.github/workflows/README.md).

- **It does not run migrations.** Apply them separately, on purpose. The home and blog
  pages need the `posts` table, so run `php artisan migrate` on the server straight after
  the first deploy of the blog. Until then those pages return a 500.
- **Keep the `.htaccess` step.** cPanel stores the site's PHP version in
  `public/.htaccess`, which rsync replaces. The workflow appends
  `htaccess-append.txt` first. Without it every page returns a 500 while the
  workflow still reports success.

## Wedding gallery

The wedding photos, guest uploads and ceremony video live on a separate site, a
[Vora](https://github.com/bherila/vora) instance. Here, `/wedding` only links to it.
The hub that used to run on this site was removed in December 2026.

**Do not delete the old storage buckets or the `wedding_uploads` table** because the code
is gone. The gallery may have adopted the original buckets rather than copying them. The
three `wedding_uploads` migrations stay so that the history matches production.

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
