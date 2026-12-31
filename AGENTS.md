# AGENTS.md

Validation contract: @TESTING.AGENTS.md

For AI coding agents working on Katherine Herila's personal website (Laravel + React/TypeScript/Vite), generated from Ben Herila's shared `x-template` starter.

## Operating principle

Make the smallest coherent change that solves the problem. Include adjacent low-risk fixes only when directly relevant. Inspect related files before editing, parallelize independent reads and checks, and run targeted validation during iteration. Avoid unrelated refactors, dependency changes, broad formatting churn, and production builds unless the task requires them.

## Project shape

- **Stack**: Laravel 13 on PHP 8.5, React 19 + TypeScript, Vite, Tailwind CSS v4.
- **Package manager**: pnpm — never use npm or npx directly.
- **Database**: MariaDB in production; SQLite for local development. Tests use SQLite in memory, and run again on a disposable MariaDB in CI. Tables: `users`, `posts`, `post_versions`, `uploads`, and `wedding_uploads`, which is kept for the retired wedding hub and is not used by any code.
- **Dependency management**: Composer (PHP) + pnpm (JS). Do not mix.
- **Sign-in**: editors sign in at `id.bherila.net` through `bherila/auth-laravel`. `site.editors` (`SITE_EDITORS`) lists the account IDs allowed in; the `edit-site` gate guards `/admin`. Match people by account ID, never by email.
- **Uploads**: files are on the `uploads` disk and served at `/media`, `/tracks` and `/files`, never linked from storage directly. Never store or serve an original photo: it may say where it was taken. The same goes for a GPX file: `app/Uploads/Track.php` hides its start and end, and nothing sent to readers may say how much is hidden.
- **Pages**: public pages are plain Blade. React is for the visual editor only (`resources/js/editor/`). A block is an entry in `blocks.json` plus a component in `blocks.tsx` and a tile in `Toolbox.tsx`; see "How the editor works" in README.md.

## Commands

```bash
# Setup
composer install && pnpm install
cp .env.example .env && php artisan key:generate
# Do not run migrations unless explicitly requested; see Database Safety.

# Development
composer dev
# Or run services separately:
php artisan serve
pnpm run dev

# Frontend checks
pnpm run type-check
pnpm run lint
pnpm run test
pnpm run build

# Backend checks
./vendor/bin/pint --test
composer test
```

## Database safety

1. Never run `php artisan migrate` or `php artisan schema:dump` unless the user explicitly requests it.
2. When explicitly requested, use SQLite only: `php artisan migrate --database=sqlite --no-interaction`.
3. For schema dumps: `php artisan schema:dump --database=sqlite` — never use `--prune`.
4. Tests may use only SQLite in memory or the disposable MariaDB in `phpunit.mariadb.xml`. Do not loosen the check in `tests/SafeTestCase.php` or point tests at any other database.

## Laravel conventions

- Typed return types on all methods.
- Use Form Requests for validation; do not inline `$request->validate()` in controllers.
- Eager-load relationships; avoid N+1 queries.
- Follow PSR-4 autoloading; keep class files in the directory matching their namespace.

## React / TypeScript conventions

- Use `interface` for component props.
- Named function declarations for components (not arrow-function const exports).
- Strict TypeScript — no `any` unless unavoidable and commented.
- Import aliases via `@/` where configured in `tsconfig.json`.
- Use existing utility and component abstractions before creating new ones.

## Context budget

Keep the active context focused on the files relevant to the change. Do not read the full documentation tree or load every config file on every task. Load specific controllers, services, tests, and config for the touched paths only.

## Session rules

- Keep workstation preferences and personal overrides out of committed files; use a local gitignored file if needed.
- Run the changed-area gate from `TESTING.AGENTS.md` before opening a PR or pushing for review.
- Use existing worktree wrappers and hooks if present in `.claude/`.
- Prefer the `gh` CLI for all GitHub interactions.
