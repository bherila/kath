#!/usr/bin/env bash
# Run from the repository root on the release runner.
set -euo pipefail
export LC_ALL=C

fail() { echo "$1" >&2; exit 1; }
[[ $GITHUB_REF == refs/heads/main ]] || fail "Select main before deploying."
[[ $DEPLOY_DIR =~ ^[a-zA-Z0-9_-]+$ && $PHP_BIN =~ ^/[a-zA-Z0-9_./-]+$ ]] || fail "Invalid release settings."
case $GITHUB_EVENT_NAME in
    push)
        reviewed=$(bash scripts/deploy/reviewed.sh)
        EXPECTED_MIGRATIONS="reviewed:$reviewed" ;;
    workflow_dispatch)
        [[ $EXPECTED_MIGRATIONS =~ ^[a-zA-Z0-9_]+(,[a-zA-Z0-9_]+)*$ ]] || fail "Use comma-separated migration names without extensions, or none." ;;
    *) fail "Unsupported release event." ;;
esac
[[ $(git rev-parse HEAD) == "$GITHUB_SHA" ]] || fail "Checkout differs from the tested revision."

manifest=''
for file in database/migrations/*_*.php; do
    name=$(basename "$file" .php)
    [[ -f $file && $name =~ ^[a-zA-Z0-9_]+$ ]] || fail "Missing or invalid migration file."
    manifest="$manifest${manifest:+,}$name"
done

target="$SSH_USERNAME@$SSH_HOST"
handler='^[[:space:]]*AddHandler[[:space:]]+application/x-httpd-ea-php85[[:space:]]'
grep -Eq "$handler" public/.htaccess || fail "Missing PHP handler in release."
[[ -s public/build/manifest.json ]] || fail "Missing asset manifest."

remote() {
    ssh -o BatchMode=yes -o StrictHostKeyChecking=yes "$target" "cd ~/$DEPLOY_DIR && $1"
}

# Keep framework exceptions and database diagnostics out of the Actions log.
operate() {
    echo "$1"
    remote "(umask 077 && : >> storage/logs/deployment.log) && ( $2 ) >> storage/logs/deployment.log 2>&1"
}

plan() {
    echo "Checking migration plan ($1)" >&2
    remote "$PHP_BIN -- '$1' '$2' '$manifest'" < scripts/deploy/check-plan.php
}

paused='test -s storage/framework/down && test -s storage/framework/maintenance.php'
online='test ! -e storage/framework/down && test ! -e storage/framework/maintenance.php'
runtime="test -s .env && $PHP_BIN -r 'exit(PHP_MAJOR_VERSION === 8 && PHP_MINOR_VERSION === 5 ? 0 : 1);' && grep -Eq '$handler' public/.htaccess"
artisan="$PHP_BIN artisan"

# Recheck main after the build and any environment approval delay.
tip=$(git ls-remote --exit-code origin refs/heads/main)
[[ ${tip%%[[:space:]]*} == "$GITHUB_SHA" ]] || fail "Main changed. Start a new release."
remote "$online && $runtime"
if [[ $GITHUB_EVENT_NAME == push ]]; then
    # Resolve only the pending subset of the reviewed files. Freeze that
    # exact list for the second check after transfer, before running Artisan.
    if ! selected=$(plan before "$EXPECTED_MIGRATIONS"); then
        fail "$selected"
    fi
    [[ $selected =~ ^[a-zA-Z0-9_]+(,[a-zA-Z0-9_]+)*$ ]] || fail "Unexpected migration plan response."
    EXPECTED_MIGRATIONS=$selected
    echo "Reviewed pending migrations: $EXPECTED_MIGRATIONS"
else
    plan before "$EXPECTED_MIGRATIONS"
fi

# Never automatically reopen a partially transferred or migrated installation.
trap 'echo "Release interrupted. Check maintenance and migration state before reopening. See the recovery guide." >&2' ERR
operate "Entering maintenance" "$online && $artisan down --render=errors::503 --retry=30 --no-interaction && $paused"

# Storage, including both maintenance markers, is deliberately outside the sync.
# The webroot and its symlink are independently managed.
echo "Transferring release files"
rsync -a --checksum --delete --exclude='.env' --exclude='/database/*.sqlite*' \
    --exclude='/public/storage' --exclude='/public/.well-known' \
    -e "ssh -o BatchMode=yes -o StrictHostKeyChecking=yes" \
    app bootstrap config database public resources routes vendor artisan composer.json composer.lock \
    "$target:~/$DEPLOY_DIR/"

operate "Checking runtime and clearing stale caches" "$paused && $runtime && $artisan config:clear --no-interaction && $artisan view:clear --no-interaction"
plan transferred "$EXPECTED_MIGRATIONS"
if [[ $EXPECTED_MIGRATIONS != none ]]; then
    IFS=, read -ra migrations <<< "$EXPECTED_MIGRATIONS"
    paths=''
    for migration in "${migrations[@]}"; do
        paths+=" --path=database/migrations/$migration.php"
    done
    operate "Applying approved migrations" "$paused && $artisan migrate --force --no-interaction$paths"
fi

operate "Rebuilding configuration" "$paused && $artisan config:cache --no-interaction"
plan after none
operate "Verifying public rendering and reopening" "$paused && $artisan release:verify --no-interaction && $paused && $artisan up --no-interaction && $online"
trap - ERR
echo "Release verified and online."
