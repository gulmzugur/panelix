#!/bin/bash
# FTP kurulumu: pure-ftpd virtual users. Kullanıcılar FtpUser.directory'ye
# chroot edilir, oturum site user olarak çalışır. Base config burada kurulur;
# virtual user'lar panel (ftp:add/delete) tarafından yönetilir.
set -euo pipefail

((EUID == 0)) || {
    echo "Run as root." >&2
    exit 1
}

home="${PANELIX_HOME:-/opt/panelix}"

info() { printf '[INFO] %s\n' "$1"; }

info "Installing pure-ftpd..."
source "${BASH_SOURCE[0]%/*}/../os/profile.sh"
dependencies ftp
install -d /etc/pure-ftpd/conf /etc/ssl/private

# Base config: seed services/pure-ftpd/conf/* (statik)
info "Configuring pure-ftpd (virtual users, chroot everyone)..."
install -m 644 "$home/services/pure-ftpd/conf/ChrootEveryone" /etc/pure-ftpd/conf/ChrootEveryone
install -m 644 "$home/services/pure-ftpd/conf/PAMAuthentication" /etc/pure-ftpd/conf/PAMAuthentication
install -m 644 "$home/services/pure-ftpd/conf/PureDB" /etc/pure-ftpd/conf/PureDB
install -m 644 "$home/services/pure-ftpd/conf/MinUID" /etc/pure-ftpd/conf/MinUID
mkdir -p /etc/pure-ftpd/auth
ln -sf /etc/pure-ftpd/conf/PureDB /etc/pure-ftpd/auth/50pure

printf 'no\n' > /etc/pure-ftpd/conf/UnixAuthentication
printf 'yes\n' > /etc/pure-ftpd/conf/NoAnonymous
printf '31000 31049\n' > /etc/pure-ftpd/conf/PassivePortRange
printf '2\n' > /etc/pure-ftpd/conf/TLS
host=$(postconf -h myhostname 2> /dev/null || hostname -f)
[[ "$host" =~ ^[a-zA-Z0-9][a-zA-Z0-9.-]*$ ]] || exit 1
printf '%s\n' "$host" > /etc/pure-ftpd/panelix-host
install -d -m 755 /etc/letsencrypt/renewal-hooks/deploy
install -m 755 "$home/scripts/ftp/certificate" /etc/letsencrypt/renewal-hooks/deploy/panelix-ftps
if [ -r "/etc/letsencrypt/live/$host/fullchain.pem" ]; then
    PANELIX_SETUP=1 RENEWED_LINEAGE="/etc/letsencrypt/live/$host" /etc/letsencrypt/renewal-hooks/deploy/panelix-ftps
elif [ ! -s /etc/ssl/private/pure-ftpd.pem ]; then
    umask 077
    openssl req -x509 -nodes -newkey rsa:3072 -days 90 -subj "/CN=$host" \
        -addext "subjectAltName=DNS:$host" -keyout /etc/ssl/private/pure-ftpd.pem \
        -out /etc/ssl/private/pure-ftpd.pem
    umask 022
fi
touch /etc/pure-ftpd/pureftpd.passwd
chmod 600 /etc/pure-ftpd/pureftpd.passwd
/usr/bin/pure-pw mkdb /etc/pure-ftpd/pureftpd.pdb -f /etc/pure-ftpd/pureftpd.passwd

if [[ $ID == almalinux ]]; then
    {
        printf 'Daemonize yes\nCertFile /etc/ssl/private/pure-ftpd.pem\n'
        for name in ChrootEveryone PAMAuthentication PureDB MinUID UnixAuthentication NoAnonymous PassivePortRange TLS; do
            printf '%s %s\n' "$name" "$(cat "/etc/pure-ftpd/conf/$name")"
        done
    } > /etc/pure-ftpd/pure-ftpd.conf
fi
systemctl enable pure-ftpd
systemctl restart pure-ftpd
systemctl is-active --quiet pure-ftpd
ports ftp
info "FTP ready (pure-ftpd, virtual users chrooted to domain paths)"
