#!/usr/bin/env bash
# Exercise the production script with local stand-ins for Git, SSH and Artisan.
# rsync itself runs locally against disposable source and destination trees.
set -euo pipefail
export REAL_RSYNC REAL_PHP
REAL_RSYNC=$(command -v rsync)
REAL_PHP=$(command -v php)
root=$(mktemp -d /tmp/release-test.XXXXXXXX)
trap 'find "$root" -depth -delete' EXIT
export HOME="$root" PATH="$root/bin:$PATH" DEPLOY_DIR=site PHP_BIN="$root/bin/runtime"
export SSH_HOST=example.test SSH_USERNAME=operator GITHUB_EVENT_NAME=workflow_dispatch
export GITHUB_REF=refs/heads/main GITHUB_SHA=123abc EXPECTED_MIGRATIONS=002_addresses,003_details
export TRACE="$root/log" FAIL_AT=''
dest="$root/site"
mkdir -p "$root/bin" "$root/src/scripts" "$dest/storage/framework/sessions" "$dest/storage/app" "$dest/storage/logs" "$dest/database"
cp -R scripts/deploy "$root/src/scripts/"

cat > "$root/bin/git" <<'STUB'
#!/usr/bin/env bash
case $1 in
    rev-parse) echo "$GITHUB_SHA" ;;
    ls-remote) printf '%s\trefs/heads/main\n' "${TIP:-$GITHUB_SHA}" ;;
    *) exit 1 ;;
esac
STUB
cat > "$root/bin/ssh" <<'STUB'
#!/usr/bin/env bash
set -eu
[[ $5 == operator@example.test ]]
bash -c "$6"
STUB
cat > "$root/bin/rsync" <<'STUB'
#!/usr/bin/env bash
set -eu
[[ ${!#} == 'operator@example.test:~/site/' ]]
echo transfer >> "$TRACE"
args=()
while (( $# > 1 )); do
    if [[ $1 == -e ]]; then
        [[ $2 == *StrictHostKeyChecking=yes* ]]
        shift 2
    else
        args+=("$1")
        shift
    fi
done
# openrsync starts another rsync process via PATH for local transfers.
PATH=/usr/bin:/bin "$REAL_RSYNC" "${args[@]}" "$HOME/site/"
[[ -s $HOME/site/storage/framework/down && -s $HOME/site/storage/framework/maintenance.php ]]
if [[ $FAIL_AT == manifest ]]; then
    touch "$HOME/site/database/migrations/004_unexpected.php"
fi
[[ $FAIL_AT != transfer ]]
STUB
cat > "$root/bin/runtime" <<'STUB'
#!/usr/bin/env bash
set -eu
[[ $PWD == "$HOME/site" ]]
case $1 in
    -r) [[ $FAIL_AT != runtime ]]; exit ;;
    --) echo "$2" >> "$TRACE"; exec "$REAL_PHP" "$@" ;;
    artisan) ;;
    *) exit 1 ;;
esac
echo "$2" >> "$TRACE"
[[ $FAIL_AT != "$2" ]]
case $2 in
    down)
        [[ $* == *'--render=errors::503'* ]]
        echo paused > storage/framework/down
        echo paused > storage/framework/maintenance.php ;;
    config:clear|view:clear|config:cache|release:verify) ;;
    migrate)
        [[ $* == 'artisan migrate --force --no-interaction --path=database/migrations/002_addresses.php --path=database/migrations/003_details.php' ]]
        if [[ $FAIL_AT != ledger ]]; then
            printf '002_addresses\n003_details\n' >> ledger
        fi ;;
    up) unlink storage/framework/down; unlink storage/framework/maintenance.php ;;
    *) exit 1 ;;
esac
STUB
chmod +x "$root/bin/"*
cd "$root/src"
mkdir -p app bootstrap config database/migrations public/build resources routes vendor
touch artisan composer.json composer.lock vendor/autoload.php database/migrations/{001_base,002_addresses,003_details}.php
echo '{}' > public/build/manifest.json
echo 'AddHandler application/x-httpd-ea-php85 .php' > public/.htaccess
cat > bootstrap/app.php <<'PHP'
<?php
return new class extends ArrayObject {
    public function make($key) { return $this; }
    public function bootstrap() {}
    public function environment($name) { return $name === 'production'; }
    public function offsetGet(mixed $key): mixed { return $this; }
    public function get($key) { return 'file'; }
    public function isDownForMaintenance() { return file_exists('storage/framework/down'); }
    public function repositoryExists() { return true; }
    public function getRepository() { return $this; }
    public function getRan() { return file('ledger', FILE_IGNORE_NEW_LINES); }
    public function databasePath($name) { return 'database/'.$name; }
    public function getMigrationFiles($path) {
        $files = [];
        foreach (glob($path.'/*.php') as $file) $files[basename($file, '.php')] = $file;
        return $files;
    }
    public function configurationIsCached() { return getenv('FAIL_AT') !== 'cache'; }
};
PHP
cp -R public vendor bootstrap "$dest/"
for path in .env storage/framework/sessions/session storage/app/upload database/production.sqlite; do
    echo original > "$dest/$path"
done

run() {
    : > "$TRACE"
    bash scripts/deploy/release.sh > "$root/output" 2>&1
}
expect_failure() {
    if run; then echo "Unexpected success at $FAIL_AT"; exit 1; fi
}
# Nothing can start a transfer or a pause with failed preconditions.
echo 001_base > "$dest/ledger"
GITHUB_REF=refs/heads/feature expect_failure
[[ ! -s $TRACE ]]
GITHUB_EVENT_NAME=pull_request expect_failure
[[ ! -s $TRACE ]]
TIP=changed expect_failure
[[ ! -s $TRACE ]]
FAIL_AT=runtime expect_failure
[[ ! -s $TRACE ]]
EXPECTED_MIGRATIONS=none expect_failure
[[ $(cat "$TRACE") == before ]]
echo prior > "$dest/storage/framework/down"
expect_failure
[[ $(cat "$dest/storage/framework/down") == prior && ! -s $TRACE ]]
unlink "$dest/storage/framework/down"

for failure in transfer config:clear manifest migrate ledger config:cache cache release:verify; do
    echo 001_base > "$dest/ledger"
    FAIL_AT=$failure expect_failure
    [[ -s $dest/storage/framework/down && -s $dest/storage/framework/maintenance.php ]]
    case $failure in
        manifest) last=transferred ;;
        ledger|cache) last=after ;;
        *) last=$failure ;;
    esac
    if [[ $failure == manifest ]]; then
        unlink "$dest/database/migrations/004_unexpected.php"
    fi
    [[ $(tail -1 "$TRACE") == "$last" ]] || { cat "$TRACE" "$root/output"; exit 1; }
    if grep -qx up "$TRACE"; then echo "Premature reopen at $failure"; exit 1; fi
    unlink "$dest/storage/framework/down"
    unlink "$dest/storage/framework/maintenance.php"
done

echo 001_base > "$dest/ledger"
run || { cat "$root/output"; exit 1; }
[[ $(paste -sd , "$TRACE") == before,down,transfer,config:clear,view:clear,transferred,migrate,config:cache,after,release:verify,up ]]
EXPECTED_MIGRATIONS=none run || { cat "$root/output"; exit 1; }
[[ $(paste -sd , "$TRACE") == before,down,transfer,config:clear,view:clear,transferred,config:cache,after,release:verify,up ]]
for path in .env storage/framework/sessions/session storage/app/upload database/production.sqlite; do
    [[ $(cat "$dest/$path") == original ]]
done
# A push gets its plan from the live ledger and the reviewed migration
# file hashes. The dispatch inputs cannot override it.
export GITHUB_EVENT_NAME=push
echo 001_base > "$dest/ledger"
sha256sum database/migrations/002_addresses.php > scripts/deploy/reviewed.sha256
expect_failure
[[ $(cat "$TRACE") == before && ! -e $dest/storage/framework/down ]]
sha256sum database/migrations/003_details.php >> scripts/deploy/reviewed.sha256
echo "unreviewed edit" > database/migrations/003_details.php
expect_failure
[[ ! -s $TRACE && ! -e $dest/storage/framework/down ]]
: > database/migrations/003_details.php
EXPECTED_MIGRATIONS=none run || { cat "$root/output"; exit 1; }
[[ $(paste -sd , "$TRACE") == before,down,transfer,config:clear,view:clear,transferred,migrate,config:cache,after,release:verify,up ]]
# A later automatic release must leave previously applied migrations alone.
run || { cat "$root/output"; exit 1; }
[[ $(paste -sd , "$TRACE") == before,down,transfer,config:clear,view:clear,transferred,config:cache,after,release:verify,up ]]
echo "Release safeguards passed."
