#!/bin/bash
#
# Panelix installer — Ubuntu only (22.04 / 24.04)
set -euo pipefail

RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[0;33m'
NC='\033[0m'

# --- Config ---
PANELIX_HOME="/opt/panelix"
PANELIX_USER="panelix"
PANELIX_DB_FILE="/opt/panelix/data/panelix.sqlite3"
SERVICES="$PANELIX_HOME/services"
PHP_VERSIONS=("8.2" "8.3" "8.4" "8.5" "8.6")
DEFAULT_PHP_VERSION="8.6"
NGINX_USER="www-data"

info()  { echo -e "${GREEN}[INFO]${NC}  $1"; }
warn()  { echo -e "${YELLOW}[WARN]${NC}  $1"; }
error() { echo -e "${RED}[ERROR]${NC} $1"; }
die()   { error "$1"; exit 1; }

# --------------------------------------------------------------------------
# 1. OS
# --------------------------------------------------------------------------
setOSInfo() {
    if [ ! -f /etc/lsb-release ]; then
        die "Only Ubuntu is supported."
    fi

    . /etc/lsb-release

    if [ "$DISTRIB_ID" != "Ubuntu" ]; then
        die "Only Ubuntu is supported."
    fi

    case "$DISTRIB_RELEASE" in
        "22.04"|"24.04") ;;
        *) die "Unsupported Ubuntu version: $DISTRIB_RELEASE (supported: 22.04, 24.04)";;
    esac

    OS_CODE_NAME="$DISTRIB_CODENAME"
    info "Ubuntu $DISTRIB_RELEASE ($OS_CODE_NAME) detected"
}

# --------------------------------------------------------------------------
# 2. Requirements
# --------------------------------------------------------------------------
checkRequirements() {
    [ "$(id -u)" -ne 0 ] && die "Please run as root."

    apt-get update -qq || die "Failed to refresh packages"
    apt-get -y install lsof curl gnupg2 > /dev/null || die 'Cannot install prerequisites'

    # Port conflicts
    PORTS_IN_USE="$(lsof -i:80 -i:443 -i:8443 -P -n -sTCP:LISTEN 2>/dev/null | grep -v COMMAND || true)"
    if [ -n "$PORTS_IN_USE" ]; then
        error "Port 80/443/8443 is already in use:"
        echo "$PORTS_IN_USE"
        die "Free the ports and try again."
    fi

    # Hostname resolution
    if ! getent hosts "$(hostname)" > /dev/null 2>&1; then
        echo "127.0.0.1 $(hostname)" >> /etc/hosts
    fi

    # Disk space (min 4GB)
    FREE_KB="$(df -k / | awk 'NR==2 {print $4}')"
    [ "$FREE_KB" -ge 4000000 ] || die "At least 4GB free space on / is required."
}

# --------------------------------------------------------------------------
# 3. Packages
# --------------------------------------------------------------------------
# Some PHP releases reach the PPA before the corresponding Redis module.
installRedisExtension() (
    set -e
    local v="$1" build digest
    if apt-cache show "php$v-redis" >/dev/null 2>&1; then
        apt-get -y install "php$v-redis" >/dev/null
    elif ! "php$v" -r 'exit(extension_loaded("redis") ? 0 : 1);'; then
        info "Building Redis 6.4.0 for PHP $v"
        apt-get -y install "php$v-dev" build-essential autoconf pkg-config >/dev/null
        # phpize runs generated scripts. Hardened systems often mount /tmp noexec.
        mkdir -p /usr/local/src
        build=$(mktemp -d /usr/local/src/panelix-redis.XXXXXXXX)
        trap 'rm -rf -- "$build"' EXIT
        cd "$build"
        digest=d57629a0f312a0b5e6ff7c8b68c57774c743904682ee0e7ac13a2f050cd1a97a
        curl -fsS --retry 3 https://pecl.php.net/get/redis-6.4.0.tgz -o redis.tgz
        echo "$digest  redis.tgz" | sha256sum -c -
        tar xzf redis.tgz
        cd redis-6.4.0
        "phpize$v"
        ./configure --with-php-config="/usr/bin/php-config$v"
        make -j2 >/dev/null
        install -m 0644 modules/redis.so "$("php-config$v" --extension-dir)/redis.so"
        echo 'extension=redis.so' > "/etc/php/$v/mods-available/redis.ini"
        phpenmod -v "$v" redis
    fi
    "php$v" -r 'exit(extension_loaded("redis") ? 0 : 1);'
)

installPhp() {
    local v extension
    export DEBIAN_FRONTEND=noninteractive
    for v in "${PHP_VERSIONS[@]}"; do
        apt-get -y install "php${v}-fpm" "php${v}-cli" \
            "php${v}-mysql" "php${v}-pgsql" "php${v}-sqlite3" \
            "php${v}-gd" "php${v}-curl" "php${v}-xml" "php${v}-mbstring" \
            "php${v}-zip" "php${v}-intl" "php${v}-bcmath" \
            "php${v}-soap" "php${v}-readline" \
            > /dev/null || die "PHP $v installation failed"
        installRedisExtension "$v"
        for extension in opcache memcached imagick apcu; do
            if apt-cache show "php$v-$extension" >/dev/null 2>&1; then
                apt-get -y install "php$v-$extension" >/dev/null || warn "Optional PHP extension unavailable: $extension"
            fi
        done
    done

    update-alternatives --set php "/usr/bin/php$DEFAULT_PHP_VERSION" || die "Cannot select PHP CLI"
}

installPackages() {
    export DEBIAN_FRONTEND=noninteractive

    apt-get -y install gnupg gpgv apt-transport-https chrony redis-server nginx \
        software-properties-common curl unzip cron logrotate rsyslog git rsync > /dev/null || die 'Failed to install core packages'

    # ondrej/php PPA — çoklu PHP sürümleri
    add-apt-repository -y ppa:ondrej/php > /dev/null || die 'Cannot add PHP repository'
    apt-get update -qq || die 'Cannot refresh PHP repository'

    installPhp

    # Composer
    if [ ! -f /usr/local/bin/composer ]; then
        local installer expected
        installer=$(mktemp) || die "Cannot create Composer installer"
        expected=$(curl -fsSL https://composer.github.io/installer.sig) || die "Cannot fetch Composer checksum"
        curl -fsSL https://getcomposer.org/installer -o "$installer" || die "Cannot fetch Composer installer"
        printf '%s  %s\n' "$expected" "$installer" | sha384sum -c - || die "Composer checksum mismatch"
        php "$installer" --install-dir=/usr/local/bin --filename=composer || die "Composer installation failed"
        rm -f "$installer"
    fi

    # Yardımcı araçlar
    apt-get -y install ufw fail2ban supervisor postfix dnsutils jq sqlite3 openssh-server sudo > /dev/null || die "Failed to install service packages"
}

# --------------------------------------------------------------------------
# 4. Database (SQLite — panelin kendi veritabanı)
# --------------------------------------------------------------------------
installDatabase() {
    local DB_DIR="$PANELIX_HOME/data"

    mkdir -p "$DB_DIR"

    # SQLite dosyası + güvenli/güncel pragmalar (WAL dosyada kalıcı yazılır)
    php -r '
$pdo = new PDO("sqlite:" . $argv[1]);
$pdo->exec("PRAGMA journal_mode = WAL");
$pdo->exec("PRAGMA foreign_keys = ON");
$pdo->exec("PRAGMA busy_timeout = 5000");
$pdo->exec("PRAGMA synchronous = NORMAL");
$pdo->exec("PRAGMA secure_delete = ON");
$pdo = null;
' "$PANELIX_DB_FILE" || die "Cannot initialize SQLite"

    info "Panel SQLite database created at $PANELIX_DB_FILE (WAL + foreign_keys)"
}

# --------------------------------------------------------------------------
# 5. System user + directory structure
# --------------------------------------------------------------------------
createSystemUser() {
    if ! id "$PANELIX_USER" > /dev/null 2>&1; then
        useradd --system --home-dir "$PANELIX_HOME" --shell /bin/bash "$PANELIX_USER"
        info "System user '${PANELIX_USER}' created"
    fi
}

setupDirectoryStructure() {
    mkdir -p "$PANELIX_HOME"/{www,logs/{nginx,php},backups,scripts,resources/etc,compose}
    mkdir -p "$PANELIX_HOME"/.data/etc
    mkdir -p /etc/nginx/{sites-enabled,ssl-certificates,basic-auth,global,limits,cloudflare,http.d,waf,modsecurity}
    mkdir -p /etc/nginx/limits
    mkdir -p /var/vmail
    mkdir -p /etc/fail2ban/jail.d
    touch /etc/nginx/cloudflare/ips /etc/nginx/global_settings

    info "Directory structure created at $PANELIX_HOME"
}

# --------------------------------------------------------------------------
# Mail helper (privileged PHP script — /opt/panelix/mail-helper)
# --------------------------------------------------------------------------
setupMailHelper() {
    if [ -f "$PANELIX_HOME/scripts/mail/helper" ]; then
        cp "$PANELIX_HOME/scripts/mail/helper" /opt/panelix/mail-helper
        chown root:root /opt/panelix/mail-helper
        chmod 755 /opt/panelix/mail-helper
        info "Mail helper installed at /opt/panelix/mail-helper"
    else
        warn "mail-helper script not found — mail helper features disabled"
    fi
}

# --------------------------------------------------------------------------
# 6. Panel app (Symfony)
# --------------------------------------------------------------------------
installPanelApp() {
    local APP_DIR="$PANELIX_HOME/www"

    # Panelix kaynak kodu zaten bu dizine kopyalanmış olmalı (repo www)
    [ -f "$APP_DIR/composer.json" ] || die "Panel app not found at $APP_DIR — copy repository first."

    bash "$PANELIX_HOME/scripts/release/check.sh" "$PANELIX_HOME" || die "Incomplete panel release"
    chown root:root "$PANELIX_HOME" "$PANELIX_HOME/install.sh" || die "Cannot set installation owner"
    chmod 755 "$PANELIX_HOME" "$PANELIX_HOME/install.sh" || die "Cannot set installation mode"
    chown -R root:root "$SERVICES" "$PANELIX_HOME/scripts" || die "Cannot set helper owner"
    chmod -R go-w "$SERVICES" "$PANELIX_HOME/scripts" || die "Cannot protect service files"
    chmod 755 "$APP_DIR/bin/panelix"
    ln -sfn "$APP_DIR/bin/panelix" /usr/local/bin/panelix
    chmod 755 "$PANELIX_HOME/scripts/"*/*.sh || die "Cannot set script mode"
    install -d -o "$PANELIX_USER" -g "$PANELIX_USER" -m 0700 "$PANELIX_HOME/.composer" "$PANELIX_HOME/.cache" "$PANELIX_HOME/.ssh" "$PANELIX_HOME/.config"
    chown -R "$PANELIX_USER:$PANELIX_USER" "$APP_DIR" "$PANELIX_HOME"/{data,logs,resources,.data,compose} || die "Cannot set application owner"

    # SQLite veritabanı izinleri (postfix/dovecot lookup'ları panelix grubuyla erişir)
    chmod 750 "$PANELIX_HOME/data"
    chmod 660 "$PANELIX_DB_FILE"

    if [ ! -f "$APP_DIR/.env.local" ]; then
        local app_secret
        app_secret=$(openssl rand -hex 32) || die "Secret generation failed"
        (umask 077; cat > "$APP_DIR/.env.local" << EOF
APP_ENV=prod
APP_DEBUG=0
APP_SECRET=$app_secret
DATABASE_URL=sqlite:///$PANELIX_DB_FILE
MAILER_DSN=null://null
EOF
        ) || die "Cannot create application environment"
    fi
    chown "$PANELIX_USER:$PANELIX_USER" "$APP_DIR/.env.local" || die "Cannot set environment owner"
    chmod 600 "$APP_DIR/.env.local" || die "Cannot protect application environment"

    su -s /bin/bash "$PANELIX_USER" -c "cd $APP_DIR && APP_ENV=prod APP_DEBUG=0 composer install --no-dev --optimize-autoloader --no-interaction --no-scripts" || die "composer install failed"
    su -s /bin/bash "$PANELIX_USER" -c "cd $APP_DIR && php ../scripts/panel/check.php" || die "Invalid application environment"
    local step
    for step in 'cache:clear --no-warmup' 'doctrine:migrations:migrate -n' 'doctrine:migrations:up-to-date' 'assets:install public' 'cache:warmup' 'lint:container'; do
        su -s /bin/bash "$PANELIX_USER" -c "cd $APP_DIR && php bin/console $step --env=prod --no-debug" || die "Failed to run $step"
    done

    info "Panel app installed and database schema created"
}

# --------------------------------------------------------------------------
# 7. Nginx
# --------------------------------------------------------------------------
configureNginx() {
    install -d -o root -g root -m 0755 /etc/nginx/panelix-address
    install -o root -g root -m 0755 "$PANELIX_HOME/scripts/panel/address" /usr/local/sbin/panelix-address
    cp "$SERVICES/nginx/nginx.conf" /etc/nginx/nginx.conf
    cp "$SERVICES/nginx/fastcgi_params" /etc/nginx/fastcgi_params
    cp "$SERVICES/nginx/proxy_params" /etc/nginx/proxy_params

    # Panel vhost (8443)
    mkdir -p "$SERVICES/nginx/ssl-certificates"
    if [ ! -f "$SERVICES/nginx/ssl-certificates/cert.crt" ]; then
        openssl req -new -x509 -days 3650 -nodes \
            -subj "/CN=panelix.local" \
            -keyout "$SERVICES/nginx/ssl-certificates/private.key" \
            -out "$SERVICES/nginx/ssl-certificates/cert.crt"
    fi

    sed "s|{{PHP}}|$DEFAULT_PHP_VERSION|g" "$SERVICES/nginx/sites-enabled/panelix.conf" > /etc/nginx/sites-enabled/panelix.conf

    # Varsayılan site'ı kaldır
    rm -f /etc/nginx/sites-enabled/default

    nginx -t || die "nginx config test failed"
}

setupNginx() {
    configureNginx
    systemctl enable nginx > /dev/null 2>&1
    systemctl restart nginx > /dev/null 2>&1 || die "Nginx restart failed"

    info "Nginx configured (panel: https://<server-ip>:8443)"
}

# --------------------------------------------------------------------------
# 8. PHP-FPM (panel havuzu)
# --------------------------------------------------------------------------
configurePhpFpm() {
    local PHP="$DEFAULT_PHP_VERSION"

    local config=/etc/panelix/fpm
    install -d -m 0755 "$config"/{pool.d,conf.d}
    install -m 0644 "$SERVICES/php-fpm/fpm/php-fpm.conf" "$config/php-fpm.conf"
    install -m 0644 "$SERVICES/php-fpm/conf.d/90-panelix.ini" "$config/conf.d/90-panelix.ini"
    sed -e "s|{{PHP}}|$PHP|g" -e "s|{{PANELIX_HOME}}|$PANELIX_HOME|g" \
        -e "s|{{PANELIX_USER}}|$PANELIX_USER|g" \
        "$SERVICES/php-fpm/fpm/pool.d/panelix.conf" > "$config/pool.d/panelix.conf"
    sed "s|{{PHP}}|$PHP|g" "$SERVICES/systemd/panelix-fpm.service" > /etc/systemd/system/panelix-fpm.service
    PHP_INI_SCAN_DIR="/etc/php/$PHP/fpm/conf.d:$config/conf.d" "/usr/sbin/php-fpm$PHP" -t -y "$config/php-fpm.conf"

    # Keep previous configuration available outside the site pool's include pattern.
    local old="/etc/php/$PHP/fpm"
    if grep -q "^listen = /run/panelix-php$PHP-fpm.sock$" "$old/pool.d/panelix.conf" 2>/dev/null; then
        mv "$old/pool.d/panelix.conf" "$old/pool.d/panelix.conf.previous"
    fi
    if cmp -s "$old/conf.d/90-panelix.ini" "$config/conf.d/90-panelix.ini"; then
        mv "$old/conf.d/90-panelix.ini" "$old/conf.d/90-panelix.ini.previous"
    fi
    "/usr/sbin/php-fpm$PHP" -t
}

setupPhpFpm() {
    local PHP="$DEFAULT_PHP_VERSION"
    configurePhpFpm
    systemctl daemon-reload
    systemctl enable "php$PHP-fpm" panelix-fpm
    systemctl restart "php$PHP-fpm"
    systemctl restart panelix-fpm
    systemctl is-active --quiet panelix-fpm || die "Panel PHP-FPM failed"
    info "Panel and site PHP-FPM services configured (PHP $PHP)"
}

# --------------------------------------------------------------------------
# 9. Cron + monitoring
# --------------------------------------------------------------------------
setupCronJobs() {
    install -D -o root -g root -m 0644 "$SERVICES/logrotate/panelix" /etc/logrotate.d/panelix || die "Cannot install log rotation"
    install -o root -g root -m 0755 "$PANELIX_HOME/scripts/package/modules" /usr/local/sbin/panelix-modules || die "Cannot install PHP module helper"
    install -o root -g root -m 0755 "$PANELIX_HOME/scripts/package/install" /usr/local/sbin/panelix-package || die "Cannot install package helper"
    sed -e "s|{{PANELIX_USER}}|$PANELIX_USER|g" -e "s|{{PANELIX_HOME}}|$PANELIX_HOME|g" \
        "$SERVICES/cron/cron.d/panelix" > /etc/cron.d/panelix
    chmod 644 /etc/cron.d/panelix
    info "Cron jobs installed"
}

# --------------------------------------------------------------------------

# --------------------------------------------------------------------------
# 9b. Core services — apt postinst baslatmayabilir (policy-rc.d engelli ortamlar)
# --------------------------------------------------------------------------
enableServices() {
    local unit
    for unit in redis-server cron rsyslog chrony fail2ban supervisor postfix ssh; do
        if [[ "$unit" == chrony ]] && systemd-detect-virt --container --quiet; then
            info "Container clock is managed by the host"
            continue
        fi
        systemctl enable "$unit"
        systemctl restart "$unit"
        systemctl is-active --quiet "$unit" || die "$unit is not active"
    done
    info "Core services enabled and started"
}

# 10. Firewall + security
# --------------------------------------------------------------------------
setupFirewall() {
    local ports port
    ports=$(sshd -T | awk '$1 == "port" {print $2}')
    [[ -n "$ports" ]] || die "Cannot determine SSH ports"
    for port in $ports; do
        ufw allow "$port/tcp"
    done
    if [[ -n "${SSH_CONNECTION:-}" ]]; then
        port=${SSH_CONNECTION##* }
        [[ "$port" =~ ^[0-9]+$ ]] || die "Invalid SSH port"
        ufw allow "$port/tcp"
    fi
    install -m 0644 "$SERVICES/ufw/applications.d/panelix" /etc/ufw/applications.d/panelix
    ufw allow Panelix
    ufw --force enable
    systemctl enable --now ufw
    info "UFW firewall enabled for SSH and Panelix"
}

# --------------------------------------------------------------------------
# 11. Sudoers
# --------------------------------------------------------------------------
setupTerminal() {
    install -o root -g root -m 0644 "$SERVICES/systemd/panelix-terminal.service" /etc/systemd/system/panelix-terminal.service || die "Cannot install terminal service"
    install -o "$PANELIX_USER" -g "$PANELIX_USER" -d -m 0700 "$PANELIX_HOME/www/var/terminal/tokens"
    systemctl daemon-reload || die "Cannot reload systemd"
    systemctl enable panelix-terminal || die "Cannot enable terminal"
    systemctl restart panelix-terminal || die "Cannot start terminal"
}

setupSudoers() {
    local candidate
    candidate=$(mktemp /etc/sudoers.d/.panelix.XXXXXX)
    sed "s|{{PANELIX_USER}}|$PANELIX_USER|g" "$SERVICES/sudo/sudoers.d/panelix" > "$candidate"
    chmod 440 "$candidate"
    visudo -cf "$candidate" || die "sudoers validation failed"
    mv -f "$candidate" /etc/sudoers.d/panelix
    info "Sudoers configured"
}

# --------------------------------------------------------------------------
# 12. Cleanup + summary
# --------------------------------------------------------------------------
cleanUp() {
    apt-get clean
}

printSummary() {
    SERVER_IP="$(hostname -I | awk '{print $1}')"
    echo ""
    info "Panelix successfully installed."
    warn "Configure trusted TLS, DEFAULT_URI and MAILER_DSN before public access."
    info "Panel: https://${SERVER_IP:-<server-ip>}:8443"
    info "Create admin user: sudo -u ${PANELIX_USER} php ${PANELIX_HOME}/www/bin/console user:add --email='admin@yourdomain.com' --first='Admin' --last='User' --role=admin"
    echo ""
}

# --------------------------------------------------------------------------
# main
# --------------------------------------------------------------------------
if [[ "${BASH_SOURCE[0]}" != "$0" ]]; then return 0; fi
case "${1:-}" in
    ""|"install")
        bash "$PANELIX_HOME/scripts/release/check.sh" "$PANELIX_HOME"
        setOSInfo
        checkRequirements
        installPackages
        installDatabase
        createSystemUser
        setupDirectoryStructure
        installPanelApp
        setupMailHelper
        setupPhpFpm
        setupNginx
        setupCronJobs
        enableServices
        setupFirewall
        setupSudoers
        setupTerminal
        cleanUp
        printSummary
        ;;
    "update")
        [ "$(id -u)" -eq 0 ] || die "Please run as root."
        info "Updating Panelix..."
        if ! php -r 'exit(PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION === $argv[1] ? 0 : 1);' "$DEFAULT_PHP_VERSION" || [ ! -x "/usr/sbin/php-fpm$DEFAULT_PHP_VERSION" ]; then
            apt-get update -qq || die "Cannot refresh PHP repository"
            installPhp
        elif ! php -r 'exit(extension_loaded("redis") ? 0 : 1);'; then
            export DEBIAN_FRONTEND=noninteractive
            installRedisExtension "$DEFAULT_PHP_VERSION"
        fi
        setupDirectoryStructure
        installPanelApp
        setupMailHelper
        setupPhpFpm
        setupNginx
        setupCronJobs
        setupSudoers
        setupTerminal

        info "Panelix updated."
        ;;
    *)
        die "Usage: ./install.sh [install|update]"
        ;;
esac
