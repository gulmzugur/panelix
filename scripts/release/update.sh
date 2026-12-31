#!/bin/bash
# Only signed stable releases may replace the installed application.
set -euo pipefail
[[ $EUID == 0 && ( $# == 2 || ( $# == 3 && ( $3 == --verify-only || $3 == --worker ) ) ) &&
    $1 =~ ^[0-9]+\.[0-9]+\.[0-9]+$ && $2 =~ ^[a-f0-9]{64}$ ]] || exit 2
home=/opt/panelix
cd "$home"
# PHP-FPM is restarted by the installer. Run the upgrade in its own cgroup
# and acknowledge the request only once the worker has locked and set status.
if (( $# == 2 )); then
    exec /usr/bin/systemd-run --quiet --collect --unit=panelix-update.service \
        --property=Type=notify --property=NotifyAccess=all --property=TimeoutStartSec=8s \
        /bin/bash "$home/scripts/release/update.sh" "$1" "$2" --worker
fi
exec 9> /run/lock/panelix-update.lock
flock -n 9 || exit 3
install -d -m0755 -o root -g root /opt/panelix/update
status=/opt/panelix/update/status
log=/opt/panelix/update/update.log
mode=$3
phase() {
    printf '[%s] %s %s\n' "$(date -Is)" "$wanted" "$1"
    if [[ $mode == --verify-only && $1 != verified ]]; then return; fi
    printf '%s\n' "$1" > "$status.tmp"
    chmod 0644 "$status.tmp"
    mv -f "$status.tmp" "$status"
}

finish_update() {
    local rc=$?
    trap - EXIT
    set +e
    if ((rc)); then
        printf 'Update failed during %s (exit %d)\n' "$(cat "$status")" "$rc"
        phase failed
        result=error
    else
        phase completed
        result=success
    fi
    # Write as the application account, never load application code as root.
    runuser -u panelix -- sqlite3 -bail data/panelix.sqlite3 ".timeout 5000" \
        "INSERT INTO notification(title,message,type,created_at,source)
         SELECT 'Panelix $wanted', CASE '$result' WHEN 'success' THEN 'Güncelleme tamamlandı.' ELSE 'Güncelleme başarısız. Güncelleme günlüğünü inceleyin.' END, '$result', datetime('now'), 'event:update:' || lower(hex(randomblob(8)))
         WHERE NOT EXISTS (SELECT 1 FROM config WHERE config_key='notify_event_update' AND config_value='0');" ||
        echo 'Could not save update notification.'
    if [[ -n ${work:-} ]]; then rm -rf -- "$work"; fi
    exit "$rc"
}

version_of() {
    sed -n 's/\r$//;s/^APP_VERSION=//p' "$1"
}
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

verify_release() {
    work=$(mktemp -d /opt/panelix/update/staging-XXXXXXXX)
    manifest=$(php scripts/release/feed.php)
    [[ "$manifest" == "$wanted $digest" ]] || { echo 'Signed manifest mismatch'; exit 1; }
    current=$(version_of www/.env)
    [[ "$current" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || { echo 'Invalid installed APP_VERSION'; exit 1; }
    echo "Installed: $current, requested: $wanted"
    php -r 'exit(version_compare($argv[1], $argv[2], ">") ? 0 : 1);' "$wanted" "$current"
    phase downloading
    download "$wanted" "$digest" "$work/release.tgz"
    tar -xzf "$work/release.tgz" -C "$work" --no-same-owner
    repo="$work/panelix"
    [[ $(version_of "$repo/www/.env") == "$wanted" ]] || { echo 'Package version mismatch'; exit 1; }
    cmp scripts/release/publisher.pub "$repo/scripts/release/publisher.pub"
    bash "$repo/scripts/release/check.sh" "$repo"
    echo 'Signed release and package checks passed.'
}

update() {
    trap 'printf "Failed at line %s (exit %s)\n" "$LINENO" "$?" >&2' ERR
    verify_release
    phase backup
    bash scripts/release/snapshot.sh
    phase installing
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
    systemctl is-active --quiet panelix-terminal
    systemctl is-active --quiet nginx
}
wanted=$1
digest=$2
work=''
if [[ $mode == --verify-only ]]; then
    trap 'if [[ -n $work ]]; then rm -rf -- "$work"; fi' EXIT
    verify_release
    phase verified
    exit 0
fi
touch "$log"
chmod 0600 "$log"
exec </dev/null >>"$log" 2>&1
trap finish_update EXIT
phase verifying
/usr/bin/systemd-notify --ready
update
