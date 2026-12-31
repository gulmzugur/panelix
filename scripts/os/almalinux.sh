#!/bin/bash
# shellcheck source=scripts/os/dnf.sh
source "${BASH_SOURCE[0]%/*}/dnf.sh"

# shellcheck disable=SC2034 # Common service settings are read by the installer.
platform() {
    if [[ ! $1 =~ ^(8|9|10)(\.[0-9]+)?$ || ${RELEASE_TYPE:-stable} != stable ]]; then
        printf 'Unsupported AlmaLinux version: %s\n' "$1" >&2
        exit 1
    fi
    MAJOR=${1%%.*}
    BUILDER=crb
    PHP=8.4
    CACHE=redis
    case $MAJOR in
        8)
            BUILDER=powertools
            PYTHON=python3.11
            ;;
        10)
            PHP=8.3
            CACHE=valkey
            ;;
    esac
    VERSIONS=("$PHP")
    SSH=sshd
    CLOCK=chronyd
    SUPERVISOR=supervisord
    SCHEDULER=crond
    FPM=php-fpm
}

layout() {
    local dir=/etc/php/$PHP file name
    getent passwd www-data > /dev/null || useradd -r -U -d /var/www -s /sbin/nologin www-data
    if [[ $CACHE == valkey ]]; then
        if [[ ! -e /usr/bin/redis-cli ]]; then ln -s /usr/bin/valkey-cli /usr/bin/redis-cli; fi
        if [[ ! -e /usr/bin/redis-server ]]; then ln -s /usr/bin/valkey-server /usr/bin/redis-server; fi
    fi
    if [[ ! -e /etc/systemd/system/redis-server.service ]]; then
        ln -s "/usr/lib/systemd/system/$CACHE.service" /etc/systemd/system/redis-server.service
    fi
    if [[ ! -e /etc/systemd/system/supervisor.service ]]; then
        ln -s /usr/lib/systemd/system/supervisord.service /etc/systemd/system/supervisor.service
    fi
    install -d /etc/supervisor/conf.d /etc/nginx/modules-enabled /etc/systemd/system/php-fpm.service.d
    if ! grep -qF '/etc/supervisor/conf.d/*.conf' /etc/supervisord.conf; then
        sed -i '/^files *=/s|$| /etc/supervisor/conf.d/*.conf|' /etc/supervisord.conf
    fi
    install -d "$dir"/{mods-available,fpm/conf.d}
    ln -sfnT /etc/php-fpm.d "$dir/fpm/pool.d"
    ln -sfnT /usr/sbin/php-fpm "/usr/sbin/php-fpm$PHP"
    ln -sfnT /usr/bin/php "/usr/bin/php$PHP"
    ln -sfnT /usr/lib/systemd/system/php-fpm.service "/etc/systemd/system/php$PHP-fpm.service"
    for file in /etc/php.d/*.ini; do
        name=${file##*/}
        [[ ! -L $dir/mods-available/${name#*-} ]] || continue
        ln -s "$file" "$dir/mods-available/${name#*-}"
        ln -s "$file" "$dir/fpm/conf.d/$name"
    done
    printf '[Service]\nEnvironment=PHP_INI_SCAN_DIR=%s/fpm/conf.d\n' "$dir" > /etc/systemd/system/php-fpm.service.d/panelix.conf
}

labels() {
    if selinuxenabled; then
        semanage fcontext -a -t httpd_sys_content_t '/opt/panelix/www(/.*)?'
        semanage fcontext -a -t httpd_sys_content_t '/opt/panelix/acme(/.*)?'
        semanage fcontext -a -t httpd_sys_content_t '/opt/panelix/update/status'
        semanage fcontext -a -t httpd_log_t '/opt/panelix/system-logs(/.*)?'
        semanage fcontext -a -t httpd_sys_rw_content_t '/opt/panelix/(data|www/var|logs)(/.*)?'
        semanage fcontext -a -t httpd_config_t '/opt/panelix/services/nginx(/.*)?'
        semanage fcontext -a -t httpd_config_t '/etc/panelix/fpm(/.*)?'
        restorecon -R /opt/panelix /etc/php /etc/nginx /etc/panelix/fpm
        setsebool -P httpd_can_network_connect on httpd_enable_homedirs on
    fi
}
