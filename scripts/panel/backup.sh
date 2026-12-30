#!/bin/bash
# Keep the three newest verified panel backups in a dedicated directory.
set -euo pipefail
umask 077
cd /opt/panelix
install -d -m 0700 backups/panel
exec 9> backups/panel/.lock
flock -n 9
stage=$(mktemp -d backups/panel/.pending-XXXXXXXX)
trap 'rm -rf -- "$stage"' EXIT
mkdir -p "$stage/app/data"
cp -a www "$stage/app/"
database="$stage/app/data/panelix.sqlite3"
sqlite3 -bail -readonly data/panelix.sqlite3 ".timeout 10000" ".backup '$database'"
test "$(sqlite3 -readonly "$database" 'PRAGMA integrity_check')" = ok
mv -T "$stage" "backups/panel/$(date -u +%Y%m%dT%H%M%SZ)-$BASHPID"
trap - EXIT
find backups/panel -mindepth 1 -maxdepth 1 -type d -regextype posix-extended \
    -regex 'backups/panel/[0-9]{8}T[0-9]{6}Z-[0-9]+' -print0 |
    sort -zr | tail -z -n +4 | xargs -0r rm -rf --
