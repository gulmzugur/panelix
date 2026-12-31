#!/bin/bash
set -euo pipefail

ROOT=/opt/panelix
ACCOUNT=panelix
DATABASE="$ROOT/data/panelix.sqlite3"
SERVICES="$ROOT/services"
SCRIPTS="$ROOT/scripts"

info() { printf '[INFO] %s\n' "$1"; }
warn() { printf '[WARN] %s\n' "$1" >&2; }
die() {
    printf '[ERROR] %s\n' "$1" >&2
    exit 1
}

step() {
    local start=$SECONDS
    stage=$1
    shift
    printf '\n[%d] %s\n' "$((++number))" "$stage"
    "$@"
    printf '[OK] %s (%ds)\n' "$stage" "$((SECONDS - start))"
}

finish() {
    local status=$1
    if (( status )); then
        printf '[FAILED] %s (exit %d, elapsed %ds)\n' "$stage" "$status" "$SECONDS" >&2
    else
        printf '[DONE] Panelix %s completed in %ds\n' "$mode" "$SECONDS"
    fi
}

detect() {
    source "$SCRIPTS/os/profile.sh"
    info "$PRETTY_NAME · PHP $PHP"
}

requirements() {
    local free host listeners
    free=$(df -Pk / | awk 'NR == 2 {print $4}')
    (( free >= 12000000 )) || die "At least 12,000,000 KiB free on / is required"
    if ! command -v ss >/dev/null || ! command -v hostname >/dev/null; then
        dependencies tools
    fi
    listeners=$(ss -H -ltnp '( sport = :80 or sport = :443 or sport = :8443 )')
    [[ -z "$listeners" ]] || die "Free TCP ports 80, 443 and 8443 before installation:
$listeners"

    host=$(hostname)
    if ! getent hosts "$host" >/dev/null; then
        printf '127.0.0.1 %s\n' "$host" >> /etc/hosts
    fi
}

bootstrap() (
    [[ ! -f /usr/local/bin/composer ]] || return 0
    local installer expected
    installer=$(mktemp)
    trap 'rm -f "$installer"' EXIT
    expected=$(curl -fsSL --connect-timeout 10 --max-time 60 --retry 3 https://composer.github.io/installer.sig)
    curl -fsSL --connect-timeout 10 --max-time 60 --retry 3 https://getcomposer.org/installer -o "$installer"
    printf '%s  %s\n' "$expected" "$installer" | sha384sum -c - || die "Composer checksum mismatch"
    php "$installer" --install-dir=/usr/local/bin --filename=composer
)

database() {
    mkdir -p "$ROOT/data"

    # Only WAL persists across SQLite connections.
    php -r '
$pdo = new PDO("sqlite:" . $argv[1]);
$pdo->exec("PRAGMA journal_mode = WAL");
$pdo->exec("PRAGMA foreign_keys = ON");
$pdo->exec("PRAGMA busy_timeout = 5000");
$pdo->exec("PRAGMA synchronous = NORMAL");
$pdo->exec("PRAGMA secure_delete = ON");
$pdo = null;
' "$DATABASE" || die "Cannot initialize SQLite"

    info "SQLite database ready at $DATABASE"
}

account() {
    if ! id "$ACCOUNT" > /dev/null 2>&1; then
        useradd --system --home-dir "$ROOT" --shell /bin/bash "$ACCOUNT"
        info "System user '$ACCOUNT' created"
    fi
}

storage() {
    local path
    for path in "$ROOT" "$ROOT"/{backups,system-logs,runtimes,acme,update} "$ROOT/backups/"{sites,recovery}; do
        [[ ! -L $path && (! -e $path || -d $path) ]] || die "Invalid storage directory: $path"
    done
    if [[ $mode == update ]]; then migrate_storage check; fi
    install -d -o root -g root -m 0755 "$ROOT/backups"
    if [[ $mode == update ]]; then migrate_storage move; fi
    install -d -o root -g root -m 0700 "$ROOT/system-logs" "$ROOT/backups/"{sites,recovery}
    install -d -o root -g root -m 0755 "$ROOT"/{runtimes,acme,update}
}

migrate_storage() {
    local phase=$1 recovery="$ROOT/backups/recovery"
    # A manual pre-update snapshot may already occupy the new location.
    if [[ -d $recovery ]]; then recovery+=/legacy; fi
    # Preserve absolute paths used by venvs, PHP builds, Certbot and the running updater.
    relocate "$phase" /opt/panelix-runtimes "$ROOT/runtimes" link
    relocate "$phase" /var/lib/panelix-acme "$ROOT/acme" link
    relocate "$phase" /var/lib/panelix-update "$ROOT/update" link
    relocate "$phase" /var/backups/panelix "$recovery"
    relocate "$phase" /home/panelix/backups "$ROOT/backups/sites"
}

relocate() {
    local phase=$1 old=$2 new=$3
    if [[ -L $old && $(readlink "$old") == "$new" && -d $new ]]; then return; fi
    if [[ ! -e $old && ! -L $old ]]; then return; fi
    [[ -d $old && $(realpath "$old") == "$old" && $(stat -c %u "$old") == 0 ]] ||
        die "Unsafe storage path: $old"
    [[ ! -e $new && ! -L $new ]] || die "Both $old and $new exist. Refusing to overwrite data."
    if [[ $phase == check ]]; then return; fi
    mv -T -- "$old" "$new"
    if [[ ${4:-} == link ]] && ! ln -sT -- "$new" "$old"; then
        mv -T -- "$new" "$old"
        die "Cannot link $old to $new"
    fi
}

directories() {
    mkdir -p "$ROOT"/{www,logs/{nginx,php},scripts,resources/etc,compose}
    mkdir -p "$ROOT"/.data/etc
    mkdir -p /etc/nginx/{sites-enabled,ssl-certificates,basic-auth,global,limits,cloudflare,http.d,waf,modsecurity}
    mkdir -p /var/vmail /etc/fail2ban/jail.d
    touch /etc/nginx/cloudflare/ips /etc/nginx/global_settings

    info "Directory structure created at $ROOT"
}

helpers() {
    install -o root -g root -m 0755 "$SCRIPTS/package/modules" /usr/local/sbin/panelix-modules || die "Cannot install PHP module helper"
    install -o root -g root -m 0755 "$SCRIPTS/package/upgrade" /usr/local/sbin/panelix-upgrade
    install -o root -g root -m 0755 "$SCRIPTS/package/install" /usr/local/sbin/panelix-package || die "Cannot install package helper"


    install -o root -g root -m 0755 "$SCRIPTS/panel/optimize" /usr/local/sbin/panelix-optimize
    local helper="$SCRIPTS/mail/helper"
    test -f "$helper" || die "Missing mail helper"
    chown root:root "$helper"
    chmod 755 "$helper"
    if cmp -s "$helper" "$ROOT/mail-helper"; then
        rm -f "$ROOT/mail-helper"
    fi
}

application() {
    local app="$ROOT/www"

    info "Setting application ownership and permissions"
    chown root:root "$ROOT" "$ROOT/install.sh" || die "Cannot set installation owner"
    chmod 755 "$ROOT" "$ROOT/install.sh" || die "Cannot set installation mode"
    chown -R root:root "$SERVICES" "$SCRIPTS" || die "Cannot set helper owner"
    chmod -R go-w "$SERVICES" "$SCRIPTS" || die "Cannot protect service files"
    chmod 755 "$app/bin/panelix"
    ln -sfn "$app/bin/panelix" /usr/local/bin/panelix
    chmod 755 "$SCRIPTS/"*/*.sh || die "Cannot set script mode"
    install -d -o "$ACCOUNT" -g "$ACCOUNT" -m 0700 "$ROOT/.composer" "$ROOT/.cache" "$ROOT/.ssh" "$ROOT/.config"
    chown -R "$ACCOUNT:$ACCOUNT" "$app" "$ROOT"/{data,logs,resources,.data,compose} || die "Cannot set application owner"

    # SQLite veritabanı izinleri (postfix/dovecot lookup'ları panelix grubuyla erişir)
    chmod 750 "$ROOT/data"
    chmod 660 "$DATABASE"

    if [ ! -f "$app/.env.local" ]; then
        local secret
        secret=$(openssl rand -hex 32) || die "Secret generation failed"
        (umask 077; cat > "$app/.env.local" << EOF
APP_ENV=prod
APP_DEBUG=0
APP_SECRET=$secret
DATABASE_URL=sqlite:///$DATABASE
MAILER_DSN=sendmail://default
EOF
        ) || die "Cannot create application environment"
    fi
    chown "$ACCOUNT:$ACCOUNT" "$app/.env.local" || die "Cannot set environment owner"
    chmod 600 "$app/.env.local" || die "Cannot protect application environment"

    info "Installing Composer dependencies"
    su -s /bin/bash "$ACCOUNT" -c "cd $app && APP_ENV=prod APP_DEBUG=0 composer install --no-dev --optimize-autoloader --no-interaction --no-scripts" || die "composer install failed"
    su -s /bin/bash "$ACCOUNT" -c "cd $app && php ../scripts/panel/check.php" || die "Invalid application environment"
    local command
    for command in 'cache:clear --no-warmup' 'doctrine:migrations:migrate -n' 'doctrine:migrations:up-to-date' 'assets:install public' 'cache:warmup' 'lint:container'; do
        info "Symfony $command"
        su -s /bin/bash "$ACCOUNT" -c "cd $app && php bin/console $command --env=prod --no-debug" || die "Failed to run $command"
    done

    info "Panel app installed and database schema created"
}

web() {
    install -o root -g root -m 0755 "$SCRIPTS/panel/hostname" /usr/local/sbin/panelix-hostname
    install -o root -g root -m 0755 "$SCRIPTS/panel/address" /usr/local/sbin/panelix-address
    # Updates preserve live sites and certificate bindings.
    if [[ $mode == update ]]; then
        if [[ ! -s /etc/nginx/modsecurity/panelix.conf ]]; then
            info "Installing missing ModSecurity configuration"
            bash "$SCRIPTS/waf/setup.sh"
        fi
        nginx -t
        return
    fi

    install -d -o root -g root -m 0755 /etc/nginx/panelix-address
    cp "$SERVICES/nginx/nginx.conf" /etc/nginx/nginx.conf
    cp "$SERVICES/nginx/fastcgi_params" /etc/nginx/fastcgi_params
    cp "$SERVICES/nginx/proxy_params" /etc/nginx/proxy_params

    mkdir -p "$SERVICES/nginx/ssl-certificates"
    if [ ! -f "$SERVICES/nginx/ssl-certificates/cert.crt" ]; then
        openssl req -new -x509 -days 3650 -nodes \
            -subj "/CN=panelix.local" \
            -keyout "$SERVICES/nginx/ssl-certificates/private.key" \
            -out "$SERVICES/nginx/ssl-certificates/cert.crt"
    fi

    sed "s|{{PHP}}|$PHP|g" "$SERVICES/nginx/sites-enabled/panelix.conf" > /etc/nginx/sites-enabled/panelix.conf

    rm -f /etc/nginx/sites-enabled/default

    nginx -t
    systemctl enable nginx
    systemctl restart nginx
}

cron() {
    install -D -o root -g root -m 0644 "$SERVICES/logrotate/panelix" /etc/logrotate.d/panelix || die "Cannot install log rotation"
    sed -e "s|{{PANELIX_USER}}|$ACCOUNT|g" -e "s|{{PANELIX_HOME}}|$ROOT|g" \
        "$SERVICES/cron/cron.d/panelix" > /etc/cron.d/panelix
    chmod 644 /etc/cron.d/panelix
    info "Cron jobs installed"
}

terminal() {
    install -o root -g root -m 0644 "$SERVICES/systemd/panelix-terminal.service" /etc/systemd/system/panelix-terminal.service || die "Cannot install terminal service"
    install -o "$ACCOUNT" -g "$ACCOUNT" -d -m 0700 "$ROOT/www/var/terminal/tokens"
    systemctl daemon-reload || die "Cannot reload systemd"
    systemctl enable panelix-terminal || die "Cannot enable terminal"
    systemctl restart panelix-terminal || die "Cannot start terminal"
}

sudoers() {
    local candidate
    candidate=$(mktemp /etc/sudoers.d/.panelix.XXXXXX)
    sed "s|{{PANELIX_USER}}|$ACCOUNT|g" "$SERVICES/sudo/sudoers.d/panelix" > "$candidate"
    chmod 440 "$candidate"
    visudo -cf "$candidate" || die "sudoers validation failed"
    mv -f "$candidate" /etc/sudoers.d/panelix
    info "Sudoers configured"
}

summary() {
    local address
    address="$(hostname -I | awk '{print $1}')"
    echo ""
    warn "Configure trusted TLS, DEFAULT_URI and MAILER_DSN before public access."
    info "Panel: https://${address:-<server-ip>}:8443"
    info "Create admin user: sudo -u $ACCOUNT php $ROOT/www/bin/console user:add --email='admin@yourdomain.com' --first='Admin' --last='User' --role=super-admin"
    echo ""
}

main() {
    case "$mode" in
        install|update) ;;
        *) die "Usage: ./install.sh [install|update]" ;;
    esac
    (( EUID == 0 )) || die "Please run as root."
    SECONDS=0
    number=0
    trap 'finish "$?"' EXIT
    step "Detect operating system" detect
    step "Validate Panelix release" bash "$SCRIPTS/release/check.sh" "$ROOT"

    if [[ $mode == install ]]; then
        step "Check disk space, ports and hostname" requirements
        step "Prepare Panelix storage" storage
        step "Install system and PHP packages" packages
        step "Prepare Composer" bootstrap
        step "Initialize SQLite" database
        step "Prepare Panelix account" account
    else
        step "Migrate Panelix storage" storage
        step "Check PHP $PHP and Redis" upgrade
    fi

    step "Prepare directories" directories
    step "Deploy application and migrate database" application
    step "Install package and mail helpers" helpers
    step "Configure PHP $PHP FPM pools" fpm
    step "Configure and validate Nginx" web
    if [[ $mode == install ]]; then
        step "Install ModSecurity" bash "$SCRIPTS/waf/setup.sh" --fresh
    fi
    step "Configure cron and log rotation" cron
    if [[ $mode == install ]]; then
        step "Start and verify core services" services
        step "Configure firewall and preserve SSH access" firewall
    fi
    step "Validate and install sudoers rules" sudoers
    step "Start Panelix terminal" terminal

    if [[ $mode == install ]]; then
        step "Install database servers, Docker and mail packages" bash "$SCRIPTS/package/services" --fresh
        step "Configure database accounts" bash "$SCRIPTS/package/databases"
        step "Install application runtimes" bash "$SCRIPTS/package/runtimes"
        step "Configure mail services" bash "$SCRIPTS/mail/setup.sh" --installed
        step "Configure FTPS" bash "$SCRIPTS/ftp/setup.sh"
        step "Open mail ports" ports mail
        step "Clean package cache" cleanup
        summary
    fi
}

if [[ ${BASH_SOURCE[0]} == "$0" ]]; then
    mode=${1:-install}
    main
fi
