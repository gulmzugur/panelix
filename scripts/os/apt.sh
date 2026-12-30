#!/bin/bash

dependencies() {
    local -a mail=(acl ssl-cert dovecot-core dovecot-imapd dovecot-sqlite postfix-sqlite opendkim opendkim-tools)
    case "$1" in
        tools)
            apt-get update -qq
            apt-get install -y iproute2 hostname
            ;;
        base)
            info "Installing system tools, Nginx, Redis, Postfix and SSH"
            apt-get -y install lsof gnupg2 gnupg gpgv apt-transport-https chrony redis-server nginx \
                ca-certificates openssl curl unzip cron logrotate rsyslog git rsync \
                ufw fail2ban supervisor postfix dnsutils jq sqlite3 openssh-server python3 sudo > /dev/null
            ;;
        services)
            [[ ${2:-} == --fresh ]] || apt-get update -qq
            if [[ $ID == debian ]]; then
                containers
            else
                apt-get install -y --no-remove mysql-server docker.io docker-compose-v2
                systemctl enable --now mysql
            fi
            apt-get install -y --no-remove postgresql certbot python3-venv "${mail[@]}"
            systemctl enable --now postgresql docker
            ;;
        mail) apt-get install -y postfix fail2ban rsyslog "${mail[@]}" ;;
        ftp) apt-get install -y pure-ftpd ;;
        waf)
            [[ ${2:-} == --fresh ]] || apt-get update -qq
            if [[ ${SUITE:-} == bullseye ]]; then
                library
                ruleset
                return
            fi
            apt-get install -y --no-install-recommends modsecurity-crs
            if apt-cache show libnginx-mod-http-modsecurity > /dev/null 2>&1; then
                apt-get install -y libnginx-mod-http-modsecurity
            fi
            ;;
        library) apt-get install -y build-essential autoconf automake libtool pkg-config libpcre2-dev libxml2-dev libcurl4-openssl-dev libssl-dev zlib1g-dev libyajl-dev ;;
        connector)
            apt-get install -y --no-install-recommends build-essential libpcre3-dev zlib1g-dev libssl-dev
            if [[ ${SUITE:-} != bullseye ]]; then apt-get install -y --no-install-recommends libmodsecurity-dev; fi
            ;;
        *) return 64 ;;
    esac
}

packages() {
    info "Refreshing package lists"
    apt-get update -qq
    dependencies base
    if [[ -n $REPOSITORY ]]; then
        info "Refreshing packages with $REPOSITORY"
        apt-get install -y software-properties-common > /dev/null
        add-apt-repository -y --no-update "$REPOSITORY" > /dev/null
        apt-get update -qq
    fi
    runtimes
}

upgrade() {
    if ! php -r 'exit(PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION === $argv[1] ? 0 : 1);' "$PHP" ||
        [[ ! -x "/usr/sbin/php-fpm$PHP" ]]; then
        apt-get update -qq
        runtimes
    elif ! php -r 'exit(extension_loaded("redis") ? 0 : 1);'; then
        redis "$PHP"
    fi
}

runtimes() {
    if [[ ${SUITE:-} == bullseye ]]; then
        bullseye
        return
    fi
    local version extension package index
    local -a required=() optional=() missing=()
    local -A available=()
    info "Resolving PHP ${VERSIONS[*]} and extensions"
    index=$(apt-cache pkgnames php)
    while read -r package; do
        [[ -z $package ]] || available[$package]=1
    done <<< "$index"

    for version in "${VERSIONS[@]}"; do
        required+=("php$version-"{fpm,cli,mysql,pgsql,sqlite3,gd,curl,xml,mbstring,zip,intl,bcmath,soap,readline})
        if [[ -v available[php$version-redis] ]]; then
            required+=("php$version-redis")
        else
            missing+=("$version")
        fi
        for extension in opcache memcached imagick apcu; do
            package="php$version-$extension"
            if [[ -v available[$package] ]]; then
                optional+=("$package")
            elif [[ $extension != opcache ]]; then
                warn "No package for $package"
            fi
        done
    done

    info "Installing PHP CLI, FPM and required extensions"
    apt-get -y install "${required[@]}" > /dev/null
    if ((${#optional[@]})); then
        info "Installing optional PHP extensions"
        if ! apt-get -y install "${optional[@]}" > /dev/null; then
            warn "Retrying optional extensions individually"
            for package in "${optional[@]}"; do
                apt-get -y install "$package" > /dev/null || warn "Could not install $package"
            done
        fi
    fi
    for version in "${missing[@]}"; do
        redis "$version"
    done
    for version in "${VERSIONS[@]}"; do
        "php$version" -r 'exit(extension_loaded("redis") ? 0 : 1);' || die "Redis unavailable for PHP $version"
    done
    update-alternatives --set php "/usr/bin/php$PHP"
}

redis() (
    local version="$1"
    if [[ ${SUITE:-} == bullseye ]]; then
        local prefix=/opt/panelix-runtimes/php$version
        extension "$prefix/bin/phpize" "$prefix/bin/php-config"
        echo 'extension=redis.so' > "/etc/php/$version/fpm/conf.d/50-redis.ini"
    elif apt-cache show "php$version-redis" > /dev/null 2>&1; then
        apt-get -y install "php$version-redis" > /dev/null
    elif ! "php$version" -r 'exit(extension_loaded("redis") ? 0 : 1);'; then
        info "Building Redis 6.4.0 for PHP $version"
        apt-get -y install "php$version-dev" build-essential autoconf pkg-config > /dev/null
        extension "phpize$version" "/usr/bin/php-config$version"
        echo 'extension=redis.so' > "/etc/php/$version/mods-available/redis.ini"
        phpenmod -v "$version" redis
    fi
    "php$version" -r 'exit(extension_loaded("redis") ? 0 : 1);'
)

extension() (
    local build digest
    # phpize runs generated scripts. Hardened systems often mount /tmp noexec.
    mkdir -p /usr/local/src
    build=$(mktemp -d /usr/local/src/panelix-redis.XXXXXXXX)
    trap 'rm -rf -- "$build"' EXIT
    cd "$build" || exit 1
    digest=d57629a0f312a0b5e6ff7c8b68c57774c743904682ee0e7ac13a2f050cd1a97a
    curl -fsS --connect-timeout 10 --max-time 120 --retry 3 https://pecl.php.net/get/redis-6.4.0.tgz -o redis.tgz
    echo "$digest  redis.tgz" | sha256sum -c -
    tar xzf redis.tgz
    cd redis-6.4.0 || exit 1
    "$1"
    ./configure --with-php-config="$2"
    make -j"$(workers)" > /dev/null
    install -m 0644 modules/redis.so "$("$2" --extension-dir)/redis.so"
)

cleanup() {
    apt-get clean
}

catalog() {
    local version
    for version in "${VERSIONS[@]}"; do
        printf 'php%s-fpm|PHP %s FPM|Çalışma ortamı\n' "$version" "$version"
    done
    cat << 'PACKAGES'
php-fpm|PHP FPM|Çalışma ortamı
nodejs|Node.js|Çalışma ortamı
python3|Python|Çalışma ortamı
golang-go|Go|Çalışma ortamı
mariadb-server|MariaDB|Veritabanı
postgresql|PostgreSQL|Veritabanı
redis-server|Redis|Veritabanı
mongodb-org|MongoDB|Veritabanı
mysql-server|MySQL|Veritabanı
docker.io|Docker (APT)|Altyapı
docker-compose-v2|Compose V2|Altyapı
docker-ce|Docker|Altyapı
docker-compose-plugin|Docker Compose|Altyapı
supervisor|Supervisor|Altyapı
postfix|Postfix|Posta
dovecot-core|Dovecot|Posta
fail2ban|Fail2Ban|Güvenlik
pure-ftpd|Pure-FTPd|Altyapı
phpmyadmin|phpMyAdmin|Araç
PACKAGES
}

inventory() {
    local entries
    entries=$(catalog)
    local -a names
    mapfile -t names < <(cut -d '|' -f1 <<< "$entries")
    local versions
    versions=$(LC_ALL=C /usr/bin/apt-cache policy "${names[@]}")
    awk '
        NR == FNR {
            if (/^[a-z0-9.-]+:$/) name = substr($1, 1, length($1)-1)
            if ($1 == "Installed:") installed[name] = $2
            if ($1 == "Candidate:") candidate[name] = $2
            next
        }
        { print $0 "|" installed[$1] "|" candidate[$1] }
    ' <(printf '%s\n' "$versions") FS='|' <(printf '%s\n' "$entries")
}

pending() {
    LC_ALL=C /usr/bin/apt list --upgradable 2> /dev/null |
        awk '/^[^ ]+\// { total++; if (/-security/) security++ } END { print total+0, security+0 }'
}

package() {
    local candidate
    [[ $1 =~ ^[a-z0-9][a-z0-9.-]*$ ]] || exit 64
    catalog | cut -d '|' -f1 | grep -Fx -- "$1" > /dev/null || exit 64
    case "$2" in
        '' | *[!a-zA-Z0-9:.+~_-]*) exit 64 ;;
    esac
    candidate=$(LC_ALL=C /usr/bin/apt-cache policy "$1" | /usr/bin/awk '/Candidate:/ {print $2; exit}')
    [ "$candidate" = "$2" ] || exit 65
    exec /usr/bin/apt-get --no-remove -y install "$1=$candidate"
}

updates() {
    exec /usr/bin/systemd-run --unit=panelix-apt-upgrade --collect --setenv=DEBIAN_FRONTEND=noninteractive --setenv=NEEDRESTART_MODE=l /bin/bash -ec 'apt-get update && apt-get --no-remove -o DPkg::Lock::Timeout=180 -o Dpkg::Options::=--force-confold -y upgrade'
}
