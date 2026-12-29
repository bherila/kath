#!/usr/bin/env bash
# Only exact migration files reviewed for unattended deployment may run on push.
set -euo pipefail
reviewed=''
while read -r hash file; do
    if [[ ! $hash =~ ^[0-9a-f]{64}$ || ! $file =~ ^database/migrations/([a-zA-Z0-9_]+)\.php$ ]]; then
        echo "Invalid reviewed migration entry." >&2
        exit 1
    fi
    name=${BASH_REMATCH[1]}
    if ! printf '%s  %s\n' "$hash" "$file" | sha256sum --check --status; then
        echo "Review the changed migration before approving it again: $name" >&2
        exit 1
    fi
    reviewed="$reviewed${reviewed:+,}$name"
done < scripts/deploy/reviewed.sha256
echo "$reviewed"
