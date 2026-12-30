#!/bin/bash

dependencies() {
    local -a mail=(acl dovecot postfix postfix-sqlite opendkim opendkim-tools fail2ban rsyslog)
    case "$1" in
        tools) dnf -y install iproute hostname ;;
        base)
            dnf -y install iproute hostname lsof gnupg2 chrony "$CACHE" nginx unzip cronie logrotate rsyslog git rsync \
                ufw fail2ban supervisor postfix bind-utils jq sqlite openssh-server openssl sudo \
                python3 "$PYTHON" policycoreutils-python-utils libselinux-utils tar gzip which procps-ng
            ;;
        services)
            if [[ ! -s /etc/yum.repos.d/docker-ce.repo ]]; then
                dnf config-manager --add-repo https://download.docker.com/linux/centos/docker-ce.repo
            fi
            dnf -y install docker-ce docker-ce-cli containerd.io docker-compose-plugin \
                postgresql-server postgresql certbot mariadb "$PYTHON-pip" "${mail[@]}"
            if [[ ! -e /var/lib/pgsql/data/PG_VERSION ]]; then
                runuser -u postgres -- initdb -D /var/lib/pgsql/data -E UTF8 --auth-local=peer --auth-host=scram-sha-256
                echo "password_encryption = 'scram-sha-256'" >> /var/lib/pgsql/data/postgresql.conf
            fi
            systemctl enable --now postgresql docker
            ;;
        mail) dnf -y install "${mail[@]}" ;;
        ftp) dnf -y install pure-ftpd ;;
        waf)
            case $MAJOR in
                9) dnf -y install nginx-mod-modsecurity ;;
                8) dnf -y install libmodsecurity-devel ;;
                10) library ;;
            esac
            ruleset
            ;;
        library) dnf -y install gcc-c++ make autoconf automake libtool pcre2-devel libxml2-devel curl-devel openssl-devel zlib-devel ;;
        connector) dnf -y install gcc make pcre2-devel zlib-devel openssl-devel ;;
        *) return 64 ;;
    esac
}

packages() {
    info "Enabling EPEL and $BUILDER"
    dnf -y install epel-release dnf-plugins-core ca-certificates
    dnf config-manager --set-enabled "$BUILDER"
    if [[ $MAJOR == 8 ]]; then
        dnf -y module enable nginx:1.24 postgresql:15
    fi
    if [[ $MAJOR != 10 ]]; then
        dnf -y install "https://rpms.remirepo.net/enterprise/remi-release-$MAJOR.rpm"
        dnf -y module enable "php:remi-$PHP"
    fi
    info "Installing Nginx, $CACHE, Postfix and system tools"
    dependencies base
    upgrade
}

upgrade() {
    info "Checking PHP $PHP CLI, FPM and extensions"
    dnf -y install php-cli php-fpm php-common php-mysqlnd php-pgsql php-gd php-xml php-mbstring \
        php-pecl-zip php-intl php-bcmath php-soap php-opcache php-sodium php-pecl-redis6
    php -r 'exit(PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION === $argv[1] && extension_loaded("redis") ? 0 : 1);' "$PHP"
    layout
}

cleanup() {
    dnf clean packages
}

catalog() {
    cat << PACKAGES
php-fpm|PHP $PHP FPM|Çalışma ortamı
nodejs|Node.js|Çalışma ortamı
$PYTHON|Python|Çalışma ortamı
golang|Go|Çalışma ortamı
postgresql-server|PostgreSQL|Veritabanı
$CACHE|$CACHE|Veritabanı
docker-ce|Docker|Altyapı
docker-compose-plugin|Docker Compose|Altyapı
supervisor|Supervisor|Altyapı
postfix|Postfix|Posta
dovecot|Dovecot|Posta
fail2ban|Fail2Ban|Güvenlik
pure-ftpd|Pure-FTPd|Altyapı
PACKAGES
}

candidates() {
    LC_ALL=C dnf -q repoquery --available --latest-limit=1 --arch="$(uname -m),noarch" --qf '%{name}|%{evr}' "$@"
}

inventory() {
    local entries versions installed
    local -a names
    entries=$(catalog)
    mapfile -t names < <(cut -d '|' -f1 <<< "$entries")
    versions=$(candidates "${names[@]}")
    installed=$(rpm -qa --qf '%{NAME}|%{EPOCHNUM}:%{VERSION}-%{RELEASE}\n')
    awk -F'|' '
        FILENAME == ARGV[1] { sub(/^0:/, "", $2); current[$1]=$2; next }
        FILENAME == ARGV[2] { sub(/^0:/, "", $2); available[$1]=$2; next }
        { print $0 "|" current[$1] "|" available[$1] }
    ' <(echo "$installed") <(echo "$versions") <(echo "$entries")
}

pending() {
    local total security
    total=$(dnf -q repoquery --upgrades --latest-limit=1 | wc -l)
    security=$(dnf -q repoquery --upgrades --latest-limit=1 --security | wc -l)
    echo "$total $security"
}

package() {
    [[ $1 =~ ^[a-z0-9][a-z0-9.-]*$ && $2 =~ ^[a-zA-Z0-9:.+~_-]+$ ]] || exit 64
    catalog | cut -d '|' -f1 | grep -Fx -- "$1" > /dev/null || exit 64
    candidates "$1" | sed 's/|0:/|/' | grep -Fx -- "$1|$2" > /dev/null || exit 65
    exec /usr/bin/dnf -y install "$1-$2"
}

updates() {
    exec /usr/bin/systemd-run --unit=panelix-dnf-upgrade --collect /usr/bin/dnf -y --refresh upgrade
}
