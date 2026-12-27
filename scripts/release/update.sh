#!/bin/bash
# Panel içinden güncelleme (Settings > Version > Update now, sudo ile çağrılır).
# İlk çağrı kendini nohup ile arka plana alıp hemen döner; gerçek iş
# /opt/panelix/logs/update.log'a yazılır. Repo dizini PANELIX_REPO_DIR
# ile değiştirilebilir (varsayılan /root/panelix).

set -uo pipefail

[ "$(id -u)" -eq 0 ] || { echo "[ERROR] Run as root (sudo)." >&2; exit 1; }

home=${PANELIX_HOME:-/opt/panelix}
repo=${PANELIX_REPO_DIR:-/root/panelix}

update() {
    exec 9>/run/lock/panelix-update.lock || exit 1
    flock -n 9 || { echo "[ERROR] Another update is running"; exit 1; }
    echo "=== Panelix self-update started: $(date) ==="

    if [ ! -d "$repo/.git" ]; then
        echo "[ERROR] Repository directory not found: $repo"
        echo "        Set PANELIX_REPO_DIR or clone the repo there."
        exit 1
    fi

    cd "$repo" || exit 1

    echo "--- git pull"
    git pull --ff-only || { echo "[ERROR] git pull failed"; exit 1; }

    bash "$repo/scripts/release/check.sh" "$repo" || exit 1
    [ "$home" = /opt/panelix ] || { echo "[ERROR] Expected installation at /opt/panelix"; exit 1; }
    bash "$repo/scripts/release/snapshot.sh" || exit 1

    echo "--- sync www"
    rsync -a --delete "$repo/www/" "$home/www/" \
        --exclude '/.env.local' --exclude '/.env.*.local' --exclude '/var' \
        --exclude '/editor' --exclude '/vendor' --exclude '/config/secrets/prod/prod.decrypt.private.php' || exit 1

    echo "--- sync data/services/scripts and license files"
    install -o root -g root -m 0644 "$repo/LICENSE" "$repo/README.md" "$home/" || exit 1
    # data: repo'dan silinen şablon/seed düşsün diye --delete; panel DB'si
    # runtime dosyasıdır (panelix.sqlite3*) — exclude, asla dokunulmaz.
    rsync -a --delete "$repo/data/" "$home/data/" --exclude '/panelix.sqlite3*' || exit 1
    # services rsync --delete ile senkronlanır — repo'dan silinen seed'ler
    # sunucudan da kalksın; ssl-certificates hariç: self-signed panel
    # sertifikası runtime'da üretilir, silinirse panel vhost (8443) düşer.
    rsync -a --delete "$repo/services/" "$home/services/" \
        --exclude '/nginx/ssl-certificates/*' || exit 1
    rsync -a --delete "$repo/scripts/" "$home/scripts/" || exit 1

    install -o root -g root -m 0755 "$repo/install.sh" "$home/install.sh" || exit 1
    echo "--- install.sh update"
    bash "$home/install.sh" update || { echo "[ERROR] install.sh update failed"; exit 1; }

    echo "=== Panelix self-update finished: $(date) ==="
}

# İlk çağrı: arka plana alıp hemen dön (panel sudo çağrısı hızlı kesilir)
if [ "${1:-}" != "--run" ]; then
    mkdir -p "$(dirname "$home/logs/update.log")"
    nohup "$0" --run > "$home/logs/update.log" 2>&1 &
    echo "Update started in background. Log: $home/logs/update.log"
    exit 0
fi

update
