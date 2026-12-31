#!/bin/bash
# Capture the installed release before the updater replaces any files.
set -euo pipefail
umask 077
test "$(id -u)" -eq 0
cd /opt/panelix
test -s www/.env.local
test -s data/panelix.sqlite3
install -d -o root -g root -m 0700 /opt/panelix/backups/recovery
snapshot=$(mktemp -d /opt/panelix/backups/recovery/update-XXXXXXXX)
sqlite3 -bail -readonly data/panelix.sqlite3 ".timeout 10000" ".backup '$snapshot/panelix.sqlite3'"
test "$(sqlite3 -readonly "$snapshot/panelix.sqlite3" 'PRAGMA integrity_check')" = ok
files=(www data services scripts install.sh)
for notice in LICENSE README.md; do
    if [ -f "$notice" ]; then files+=("$notice"); fi
done
# Older installations kept license notices under docs.
if [ -d docs/brands ]; then files+=(docs/brands); fi
tar -czf "$snapshot/panel.tar.gz" --exclude=www/var --exclude='data/panelix.sqlite3*' \
    "${files[@]}"
tar -tzf "$snapshot/panel.tar.gz" > /dev/null
(cd "$snapshot" && sha256sum panel.tar.gz panelix.sqlite3 > SHA256SUMS)
echo "Verified pre-update snapshot: $snapshot"
