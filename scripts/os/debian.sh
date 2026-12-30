#!/bin/bash
# shellcheck source=scripts/os/apt.sh
source "${BASH_SOURCE[0]%/*}/apt.sh"

platform() {
    REPOSITORY=''
    case "$1" in
        11)
            PHP=8.4
            SUITE=bullseye
            ;;
        12)
            PHP=8.2
            SUITE=bookworm
            ;;
        13)
            PHP=8.4
            SUITE=trixie
            ;;
        *)
            printf 'Unsupported Debian version: %s\n' "$1" >&2
            exit 1
            ;;
    esac
    VERSIONS=("$PHP")
    export DEBIAN_FRONTEND=noninteractive
}

# Keep the host's APT configuration intact when the old security mirror returns 404.
apt-get() {
    local list=/etc/apt/panelix-bullseye.list
    if [[ $SUITE == bullseye ]] && grep -Eq '^deb +https?://(deb|security)\.debian\.org/debian-security/? +bullseye-security ' /etc/apt/sources.list; then
        if [[ ! -f $list ]]; then
            sed -E 's#https?://(deb|security)\.debian\.org/debian-security#http://archive.debian.org/debian-security#' /etc/apt/sources.list > "$list"
        fi
        command apt-get -o "Dir::Etc::sourcelist=$list" "$@"
    else
        command apt-get "$@"
    fi
}

# Bullseye's native PHP 7.4 cannot run Symfony 7.4.
bullseye() (
    local build prefix=/opt/panelix-runtimes/php8.4 dir=/etc/php/8.4/fpm
    warn "Debian 11 free LTS has ended. Maintain source-built PHP and ModSecurity separately."
    info "Building PHP 8.4.29 for Debian 11"
    apt-get -y install build-essential autoconf pkg-config xz-utils libxml2-dev libsqlite3-dev \
        libssl-dev libcurl4-openssl-dev libonig-dev libicu-dev libzip-dev libpng-dev libjpeg-dev \
        libfreetype-dev libpq-dev libsodium-dev libsystemd-dev libreadline-dev
    mkdir -p /usr/local/src
    build=$(mktemp -d /usr/local/src/panelix-php.XXXXXXXX)
    trap 'rm -rf -- "$build"' EXIT
    cd "$build" || exit 1
    curl -fsSL --retry 3 https://www.php.net/distributions/php-8.4.29.tar.xz -o php.tar.xz
    echo 'f9b561a9990affaf48d0bec376a6b8c15c3324db0eac178b2a90a31bd285db47  php.tar.xz' | sha256sum -c -
    tar xf php.tar.xz
    cd php-8.4.29 || exit 1
    CFLAGS="-O2 -g0" ./configure --prefix="$prefix" --with-config-file-scan-dir="$dir/conf.d" \
        --enable-fpm --with-fpm-systemd --with-fpm-user=www-data --with-fpm-group=www-data \
        --with-openssl --with-curl --with-zlib --with-zip --with-sodium --with-readline \
        --enable-intl --enable-mbstring --enable-bcmath --enable-soap --enable-gd --with-jpeg \
        --with-freetype --with-pdo-mysql --with-mysqli --with-pdo-pgsql --with-pgsql \
        --enable-sockets --enable-pcntl --enable-exif
    make -j"$(workers)" > /dev/null
    make install > /dev/null
    install -d "$dir"/{pool.d,conf.d} "$prefix/etc/php-fpm.d"
    install -m 0644 php.ini-production "$prefix/lib/php.ini"
    ln -sfnT "$prefix/bin/php" /usr/bin/php8.4
    ln -sfnT "$prefix/sbin/php-fpm" /usr/sbin/php-fpm8.4
    update-alternatives --install /usr/bin/php php /usr/bin/php8.4 84
    update-alternatives --set php /usr/bin/php8.4
    echo 'zend_extension=opcache' > "$dir/conf.d/10-opcache.ini"
    sed -e 's|^listen = .*|listen = /run/php8.4-fpm.sock|' "$prefix/etc/php-fpm.d/www.conf.default" > "$dir/pool.d/www.conf"
    printf '[global]\npid = /opt/panelix-runtimes/php8.4/var/run/php-fpm.pid\ninclude=%s/pool.d/*.conf\n' "$dir" > "$prefix/etc/php-fpm.conf"
    install -m 0644 sapi/fpm/php-fpm.service /etc/systemd/system/php8.4-fpm.service
    redis "$PHP"
    php -r 'exit(extension_loaded("redis") ? 0 : 1);'
)

containers() {
    install -d -m 0755 /etc/apt/keyrings
    curl -fsSL --retry 3 https://download.docker.com/linux/debian/gpg -o /etc/apt/keyrings/panelix-docker.asc
    chmod 0644 /etc/apt/keyrings/panelix-docker.asc
    echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/panelix-docker.asc] https://download.docker.com/linux/debian $SUITE stable" > /etc/apt/sources.list.d/panelix-docker.list
    apt-get update -qq
    apt-get install -y --no-remove default-mysql-client docker-ce docker-ce-cli containerd.io docker-compose-plugin
}
