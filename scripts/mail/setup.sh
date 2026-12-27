#!/bin/bash
# Mail kurulumu: postfix + dovecot (IMAP) + opendkim + fail2ban; virtual mail.
# Lookup'lar panel DB'sindeki (SQLite panelix.sqlite3) mail_domain/mailbox/
# mail_alias tablolarını doğrudan okur:
#   - postfix: sqlite:/etc/postfix/sqlite-*.cf  (postfix-sqlite paketi)
#   - dovecot: driver = sqlite                  (dovecot-sqlite paketi)
set -eu

[ "$(id -u)" -eq 0 ] || { echo -e "[0;31m[ERROR][0m Run as root." >&2; exit 1; }

home="${PANELIX_HOME:-/opt/panelix}"
db="/opt/panelix/data/panelix.sqlite3"
group="panelix"
vmail="/var/vmail"
uid=""
gid=""

info() { echo -e "\033[0;32m[INFO]\033[0m  $1"; }
error() { echo -e "\033[0;31m[ERROR]\033[0m $1"; exit 1; }

# --- 1. Paketler ---
info "Installing mail packages..."
apt -y install postfix postfix-sqlite dovecot-core dovecot-imapd dovecot-sqlite opendkim opendkim-tools fail2ban rsyslog

# --- 2. vmail kullanıcı ---
if ! id -u vmail > /dev/null 2>&1; then
  groupadd -r vmail
  useradd -r -g vmail -d "$vmail" -s /usr/sbin/nologin vmail
fi
mkdir -p "$vmail"
chown vmail:vmail "$vmail"
chmod 750 "$vmail"
uid="$(id -u vmail)"
gid="$(id -g vmail)"

# --- 3. SQLite DB dosyası erişimi (SELECT-only SQL kullanıcısı yok; dosya izinleri) ---
# SQLite'ta kullanıcı sistemi yoktur; postfix/dovecot lookup process'leri panelix
# grubuna eklenir (DB dosyası 0660 panelix:panelix, -wal/-shm aynı izinleri alır).
# Sorgular yalnızca bu script içindeki SELECT'lerdir.
info "Configuring SQLite database access for postfix/dovecot..."
[ -f "$db" ] || error "Panel database not found: $db (install.sh çalıştırılmış olmalı)"
usermod -aG "$group" postfix
usermod -aG "$group" dovecot
chgrp "$group" "$db"
chmod 660 "$db"

# --- 4. Postfix chroot içinden SQLite erişimi (bind mount) ---
# smtpd/virtual chroot'tadır (/var/spool/postfix). Gerçek data dizini aynı
# yol üzerinden chroot içine bind mount edilir; böylece dbpath hem postmap
# (un-chrooted) hem chrooted daemon için geçerli olur.
chroot="/var/spool/postfix/opt/panelix/data"
unit="/etc/systemd/system/var-spool-postfix-opt-panelix-data.mount"

info "Bind-mounting the SQLite data directory into the Postfix chroot..."
mkdir -p "$chroot"
cat > "$unit" <<UNIT
[Unit]
Description=Bind Panelix SQLite data directory into the Postfix chroot

[Mount]
What=/opt/panelix/data
Where=$chroot
Type=none
Options=bind

[Install]
WantedBy=multi-user.target
UNIT
systemctl daemon-reload
systemctl enable --now "$(basename "$unit")"

# --- 5. Postfix SQLite lookup dosyaları (root:postfix, 0640) ---
# Seed: services/mail/postfix/sqlite-*.cf ({{PANELIX_DB_FILE}} render edilir)
render() {
    local name="$1"
    sed "s|{{PANELIX_DB_FILE}}|$db|g" "$home/services/mail/postfix/$name" > "/etc/postfix/$name"
    chown root:postfix "/etc/postfix/$name"
    chmod 0640 "/etc/postfix/$name"
}

info "Writing Postfix SQLite lookup files (domains / mailboxes / aliases)..."
render sqlite-domains.cf
render sqlite-mailboxes.cf
render sqlite-aliases.cf

postconf -e "virtual_mailbox_domains = sqlite:/etc/postfix/sqlite-domains.cf"
postconf -e "virtual_mailbox_maps = sqlite:/etc/postfix/sqlite-mailboxes.cf"
postconf -e "virtual_alias_maps = sqlite:/etc/postfix/sqlite-aliases.cf"
postconf -e "virtual_mailbox_base = $vmail"
postconf -e "virtual_uid_maps = static:$uid"
postconf -e "virtual_gid_maps = static:$gid"
postconf -e "virtual_minimum_uid = 100"
info "Postfix virtual maps point to sqlite:/etc/postfix/sqlite-*.cf"

# --- 6. Dovecot SQLite auth (passdb sql) ---
auth=/etc/dovecot/conf.d/10-auth.conf
if grep -q '^#!include auth-sql.conf.ext$' "$auth"; then
    sed -i 's|^#!include auth-sql.conf.ext$|!include auth-sql.conf.ext|' "$auth"
fi
if ! grep -q '^!include auth-sql.conf.ext$' "$auth"; then
    error "auth-sql.conf.ext is not included by 10-auth.conf; enable '!include auth-sql.conf.ext' in $auth and re-run setup."
fi

# Seed: services/mail/dovecot/auth-sql.conf.ext ({{VMAIL_UID}}/{{VMAIL_GID}}/{{VMAIL_PATH}} render edilir)
sed -e "s|{{VMAIL_UID}}|$uid|g" -e "s|{{VMAIL_GID}}|$gid|g" -e "s|{{VMAIL_PATH}}|$vmail|g" \
    "$home/services/mail/dovecot/auth-sql.conf.ext" > /etc/dovecot/auth-sql.conf.ext
chown root:root /etc/dovecot/auth-sql.conf.ext
chmod 0644 /etc/dovecot/auth-sql.conf.ext

# Seed: services/mail/dovecot/dovecot-sql.conf.ext ({{PANELIX_DB_FILE}} render edilir)
sed "s|{{PANELIX_DB_FILE}}|$db|g" \
    "$home/services/mail/dovecot/dovecot-sql.conf.ext" > /etc/dovecot/dovecot-sql.conf.ext
chown root:root /etc/dovecot/dovecot-sql.conf.ext
chmod 0600 /etc/dovecot/dovecot-sql.conf.ext
info "Dovecot sqlite auth written (dovecot-sql.conf.ext, root:root 0600)"

# --- 7. Postfix TLS + submission (master.cf) ---
info "Configuring Postfix TLS and submission..."

cert="/etc/ssl/certs/ssl-cert-snakeoil.pem"
key="/etc/ssl/private/ssl-cert-snakeoil.key"

le_cert="$(ls /etc/letsencrypt/live/mail.*/fullchain.pem 2>/dev/null | head -1)"
if [ -n "$le_cert" ]; then
    cert="$le_cert"
    key="${cert/fullchain.pem/privkey.pem}"
fi

postconf -e "smtpd_tls_cert_file = $cert"
postconf -e "smtpd_tls_key_file = $key"
postconf -e "smtpd_tls_security_level = may"
postconf -e "smtp_tls_security_level = may"
postconf -e "smtpd_tls_auth_only = yes"
postconf -e "smtpd_tls_protocols = >=TLSv1.2"
postconf -e "smtp_tls_protocols = >=TLSv1.2"
postconf -e "inet_protocols = all"
postconf -e "message_size_limit = 52428800"
postconf -e "smtpd_relay_restrictions = permit_mynetworks permit_sasl_authenticated defer_unauth_destination"
postconf -e "mynetworks = 127.0.0.0/8 [::1]/128"

# submission/smtps aktif (master.cf)
sed -i -E 's|^#(submission inet n.*y.*)|\1|' /etc/postfix/master.cf 2>/dev/null || true
sed -i -E 's|^#(smtps inet n.*y.*)|\1|' /etc/postfix/master.cf 2>/dev/null || true
# Seed: services/mail/postfix/master.cf-submission.conf (grep-guard'lı append)
if ! grep -q '^submission' /etc/postfix/master.cf; then
    cat "$home/services/mail/postfix/master.cf-submission.conf" >> /etc/postfix/master.cf
fi
info "Postfix submission/smtps configured"

# --- 8. Dovecot TLS + auth ---
if grep -q '^#ssl = yes' /etc/dovecot/conf.d/10-ssl.conf 2>/dev/null; then
    sed -i 's|^#ssl = yes|ssl = yes|' /etc/dovecot/conf.d/10-ssl.conf
fi
postconf -e "smtpd_sasl_type = dovecot"
postconf -e "smtpd_sasl_path = private/auth"
postconf -e "smtpd_sasl_auth_enable = yes"

# --- 9. OpenDKIM ---
info "Configuring OpenDKIM..."
mkdir -p /etc/opendkim/keys
touch /etc/opendkim/SigningTable /etc/opendkim/KeyTable /etc/opendkim/TrustedHosts
chown -R opendkim:opendkim /etc/opendkim
chmod 750 /etc/opendkim

# Seed: services/mail/opendkim/opendkim.conf (statik)
install -o opendkim -g opendkim -m 0644 "$home/services/mail/opendkim/opendkim.conf" /etc/opendkim.conf

# milter bağlantısı (postfix → opendkim socket). opendkim chrootsuz çalışır ve
# soketi doğrudan postfix chroot'unun içine yazar (yukarıdaki seed Socket'i);
# postfix chroot'tan unix:/run/opendkim/... aynı dosyaya ulaşır.
if grep -q 'unix:/run/opendkim/opendkim.sock' /etc/postfix/main.cf 2>/dev/null; then
    :
else
    socketdir=/var/spool/postfix/run/opendkim
    mkdir -p "$socketdir"
    chown opendkim:postfix "$socketdir"
    chmod 750 "$socketdir"
    postconf -e "milter_default_action = accept"
    postconf -e "milter_protocol = 6"
    postconf -e "smtpd_milters = unix:/run/opendkim/opendkim.sock"
    postconf -e "non_smtpd_milters = \$smtpd_milters"
fi

# panel'den eklenen domain'ler için Sign/Key tabloları
# (DKIM key üretimi + tablo satırları panel CLI'ı (mail domain ekleme akışı) tarafından yapılır)
# Seed: services/mail/opendkim/{SigningTable,KeyTable,TrustedHosts} (statik)
install -o opendkim -g opendkim -m 0644 "$home/services/mail/opendkim/SigningTable" /etc/opendkim/SigningTable
install -o opendkim -g opendkim -m 0644 "$home/services/mail/opendkim/KeyTable" /etc/opendkim/KeyTable
install -o opendkim -g opendkim -m 0644 "$home/services/mail/opendkim/TrustedHosts" /etc/opendkim/TrustedHosts

systemctl enable opendkim > /dev/null 2>&1

# --- 10. Fail2ban (postfix + dovecot jail'leri) ---
info "Configuring fail2ban jails (postfix + dovecot)..."
# Seed: services/fail2ban/jail.d/panelix-mail.local (statik)
install -m 644 "$home/services/fail2ban/jail.d/panelix-mail.local" /etc/fail2ban/jail.d/panelix-mail.local
systemctl restart fail2ban > /dev/null 2>&1 || true

# --- 11. rsyslog mail.log aktif ---
if grep -q '^#daemon\.mail' /etc/rsyslog.d/50-default.conf 2>/dev/null; then
    sed -i 's|^#daemon\.mail|daemon.mail|' /etc/rsyslog.d/50-default.conf
fi
systemctl restart rsyslog > /dev/null 2>&1 || true

# --- 12. Servisler ---
systemctl restart postfix dovecot opendkim
info "Mail lookup layer configured (postfix sqlite maps + dovecot sqlite auth + TLS + opendkim + fail2ban)."