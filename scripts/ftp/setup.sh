#!/bin/bash
# FTP kurulumu: pure-ftpd virtual users. Kullanıcılar FtpUser.directory'ye
# chroot edilir, oturum site user olarak çalışır. Base config burada kurulur;
# virtual user'lar panel (ftp:add/delete) tarafından yönetilir.
set -eu

[ "$(id -u)" -eq 0 ] || { echo -e "[0;31m[ERROR][0m Run as root." >&2; exit 1; }

home="${PANELIX_HOME:-/opt/panelix}"

info() { echo -e "\033[0;32m[INFO]\033[0m  $1"; }

info "Installing pure-ftpd..."
apt -y install pure-ftpd

# Base config: seed services/pure-ftpd/conf/* (statik)
info "Configuring pure-ftpd (virtual users, chroot everyone)..."
install -m 644 "$home/services/pure-ftpd/conf/ChrootEveryone" /etc/pure-ftpd/conf/ChrootEveryone
install -m 644 "$home/services/pure-ftpd/conf/PAMAuthentication" /etc/pure-ftpd/conf/PAMAuthentication
install -m 644 "$home/services/pure-ftpd/conf/PureDB" /etc/pure-ftpd/conf/PureDB
install -m 644 "$home/services/pure-ftpd/conf/MinUID" /etc/pure-ftpd/conf/MinUID
mkdir -p /etc/pure-ftpd/auth
ln -sf /etc/pure-ftpd/conf/PureDB /etc/pure-ftpd/auth/50pure

touch /etc/pure-ftpd/pureftpd.passwd
chmod 600 /etc/pure-ftpd/pureftpd.passwd
/usr/bin/pure-pw mkdb /etc/pure-ftpd/pureftpd.pdb -f /etc/pure-ftpd/pureftpd.passwd

systemctl enable pure-ftpd > /dev/null 2>&1
systemctl restart pure-ftpd
info "FTP ready (pure-ftpd, virtual users chrooted to domain paths)"
