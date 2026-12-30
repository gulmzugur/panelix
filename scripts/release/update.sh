#!/bin/bash
# Only signed stable releases may replace the installed application.
set -euo pipefail
[[ $EUID == 0 && $# == 2 && $1 =~ ^[0-9]+\.[0-9]+\.[0-9]+$ && $2 =~ ^[a-f0-9]{64}$ ]] || exit 2
home=/opt/panelix
cd "$home"
exec 9> /run/lock/panelix-update.lock
flock -n 9 || exit 3
install -d -m0755 -o root -g root /var/lib/panelix-update
status=/var/lib/panelix-update/status
log=/var/lib/panelix-update/update.log
download() {
    local version=$1 digest=$2 archive=$3 url
    local -a sources=(
        "https://panelix.dev/releases/$version/panelix.tar.gz"
        "https://github.com/gulmzugur/panelix/releases/download/v$version/panelix.tar.gz"
    )
    for url in "${sources[@]}"; do
        if curl -fsSL --proto '=https' --proto-redir '=https' --connect-timeout 10 \
            --max-time 300 --max-filesize 536870912 -o "$archive" "$url" &&
            echo "$digest  $archive" | sha256sum -c -; then
            return 0
        fi
        printf 'Release unavailable or checksum mismatch at %s\n' "$url" >&2
    done
    return 1
}

update() {
    local wanted=$1 digest=$2
    work=$(mktemp -d /var/lib/panelix-update/staging-XXXXXXXX)
    trap 'rc=$?; if ((rc)); then echo failed >"$status"; fi; rm -rf "$work"' EXIT
    echo verifying > "$status"
    manifest=$(php scripts/release/feed.php)
    [[ "$manifest" == "$wanted $digest" ]]
    current=$(sed -n 's/^APP_VERSION=//p' www/.env)
    [[ "$current" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]
    php -r 'exit(version_compare($argv[1], $argv[2], ">") ? 0 : 1);' "$wanted" "$current"
    download "$wanted" "$digest" "$work/release.tgz"
    tar -xzf "$work/release.tgz" -C "$work" --no-same-owner
    repo="$work/panelix"
    grep -Fxq "APP_VERSION=$wanted" "$repo/www/.env"
    cmp scripts/release/publisher.pub "$repo/scripts/release/publisher.pub"
    bash "$repo/scripts/release/check.sh" "$repo"
    echo backup > "$status"
    bash scripts/release/snapshot.sh
    echo installing > "$status"
    # Preserve runtime data, custom templates, secrets and all tenant content.
    for component in src templates migrations translations config; do
        rsync -a --delete --exclude='/secrets' "$repo/www/$component/" "$home/www/$component/"
    done
    rsync -a "$repo/www/" "$home/www/" --exclude='/.env.local*' --exclude='/.env.*.local*' \
        --exclude='/var' --exclude='/editor' --exclude='/public/uploads' --exclude='/config/secrets'
    rsync -a --ignore-existing "$repo/data/nginx/templates/" "$home/data/nginx/templates/"
    rsync -a "$repo/services/" "$home/services/" --exclude='/nginx/ssl-certificates'
    if cmp -s "$home/mail-helper" "$home/scripts/mail/helper"; then
        rm -f "$home/mail-helper"
    fi
    rsync -a "$repo/scripts/" "$home/scripts/"
    install -m0755 "$repo/install.sh" "$home/install.sh"
    install -m0644 "$repo/LICENSE" "$repo/README.md" "$home/"
    bash "$home/install.sh" update
    nginx -t
    systemctl is-active --quiet panelix-fpm
    echo completed > "$status"
}
touch "$log" "$status"
chmod 0600 "$log"
chmod 0644 "$status"
trap '' HUP
update "$@" < /dev/null >> "$log" 2>&1 &
echo "Signed release verification started."
