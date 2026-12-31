#!/bin/bash

CACHE=redis-server
CLOCK=chrony
SSH=ssh
SCHEDULER=cron
SUPERVISOR=supervisor
# shellcheck disable=SC2034 # scripts/package/runtimes
PYTHON=python3

fpm() {
    local config=/etc/panelix/fpm
    install -d -m 0755 "$config"/{pool.d,conf.d}
    install -m 0644 "$SERVICES/php-fpm/fpm/php-fpm.conf" "$config/php-fpm.conf"
    install -m 0644 "$SERVICES/php-fpm/conf.d/90-panelix.ini" "$config/conf.d/90-panelix.ini"
    sed -e "s|{{PHP}}|$PHP|g" -e "s|{{PANELIX_HOME}}|$ROOT|g" \
        -e "s|{{PANELIX_USER}}|$ACCOUNT|g" \
        "$SERVICES/php-fpm/fpm/pool.d/panelix.conf" > "$config/pool.d/panelix.conf"
    sed "s|{{PHP}}|$PHP|g" "$SERVICES/systemd/panelix-fpm.service" > /etc/systemd/system/panelix-fpm.service
    if declare -F labels > /dev/null; then labels; fi
    PHP_INI_SCAN_DIR="/etc/php/$PHP/fpm/conf.d:$config/conf.d" "/usr/sbin/php-fpm$PHP" -t -y "$config/php-fpm.conf"

    # Keep previous configuration available outside the site pool's include pattern.
    local old="/etc/php/$PHP/fpm"
    if grep -q "^listen = /run/panelix-php$PHP-fpm.sock$" "$old/pool.d/panelix.conf" 2> /dev/null; then
        mv "$old/pool.d/panelix.conf" "$old/pool.d/panelix.conf.previous"
    fi
    if cmp -s "$old/conf.d/90-panelix.ini" "$config/conf.d/90-panelix.ini"; then
        mv "$old/conf.d/90-panelix.ini" "$old/conf.d/90-panelix.ini.previous"
    fi
    "/usr/sbin/php-fpm$PHP" -t
    systemctl daemon-reload
    systemctl enable "${FPM:-php$PHP-fpm}" panelix-fpm
    # Updaters before 1.1.1 run inside the panel FPM service. A full restart
    # would kill the installer. ExecReload signals only the FPM master.
    if grep -Eq '/panelix-fpm\.service(/|$)' /proc/self/cgroup; then
        systemctl restart "${FPM:-php$PHP-fpm}"
        systemctl reload panelix-fpm
    else
        systemctl restart "${FPM:-php$PHP-fpm}" panelix-fpm
    fi
    systemctl is-active --quiet "${FPM:-php$PHP-fpm}" || die "Site PHP-FPM failed"
    systemctl is-active --quiet panelix-fpm || die "Panel PHP-FPM failed"
}

services() {
    local unit
    local -a units=("$CACHE" "$SCHEDULER" rsyslog fail2ban "$SUPERVISOR" postfix)
    if systemd-detect-virt --container --quiet; then
        info "Container clock is managed by the host"
    else
        units+=("$CLOCK")
    fi
    systemctl enable --now "$SSH"
    systemctl enable "${units[@]}"
    systemctl restart "${units[@]}"
    # With multiple names, is-active succeeds if any unit is active.
    for unit in "${units[@]}"; do
        systemctl is-active --quiet "$unit" || die "$unit is not active"
    done
}

allow() {
    local rule=${1/:/-}
    if [[ $ID == almalinux ]] && systemctl is-active --quiet firewalld; then
        firewall-cmd --permanent --add-port="$rule"
        firewall-cmd --add-port="$rule"
    else
        ufw allow "$@"
    fi
}

firewall() {
    local ports port
    ports=$(sshd -T | awk '$1 == "port" {print $2}')
    [[ -n "$ports" ]] || die "Cannot determine SSH ports"
    for port in $ports; do
        allow "$port/tcp"
    done
    if [[ -n "${SSH_CONNECTION:-}" ]]; then
        port=${SSH_CONNECTION##* }
        [[ "$port" =~ ^[0-9]+$ ]] || die "Invalid SSH port"
        allow "$port/tcp"
    fi
    install -m 0644 "$SERVICES/ufw/applications.d/panelix" /etc/ufw/applications.d/panelix
    printf '%s\n' $ports "$port" | sort -un > /etc/ufw/panelix-management-ports
    chmod 0644 /etc/ufw/panelix-management-ports
    # Keep the panel permission independent from editable HTTP and QUIC rules.
    allow 8443/tcp
    allow 80/tcp
    allow 443/tcp
    allow 443/udp
    if [[ $ID == almalinux ]] && systemctl is-active --quiet firewalld; then
        info "Panelix ports added to the active firewalld configuration"
        return
    fi
    ufw --force enable
    systemctl enable --now ufw
    info "UFW firewall enabled for SSH and Panelix"
}

ports() {
    if [[ $1 == ftp ]]; then
        allow 21/tcp comment 'Panelix FTPS'
        allow 31000:31049/tcp comment 'Panelix FTPS passive'
        return
    fi
    [[ $1 == mail ]] || return 64
    local port
    for port in 25 465 587 993; do
        allow "$port/tcp"
    done
}

workers() {
    local cores memory
    cores=$(nproc)
    memory=$(awk '/MemAvailable:/ {print int($2/786432)}' /proc/meminfo)
    if ((cores > memory)); then cores=$memory; fi
    if ((cores > 8)); then cores=8; fi
    if ((cores < 1)); then cores=1; fi
    echo "$cores"
}

# EL10 lacks libmodsecurity and Bullseye ships an older API.
library() (
    if [[ -s /usr/local/modsecurity/lib/libmodsecurity.so.3.0.19 ]]; then return; fi
    dependencies library
    curl -fsSL --retry 3 https://github.com/owasp-modsecurity/ModSecurity/releases/download/v3.0.19/modsecurity-v3.0.19.tar.gz -o library.tgz
    echo '4e8f62b55980e8fc922750878105be7720a8f3286faafa57a2bf8c3f5a68dc81  library.tgz' | sha256sum -c -
    mkdir library
    tar xf library.tgz --strip-components=1 -C library
    cd library || exit 1
    ./configure --prefix=/usr/local/modsecurity --libdir=/usr/local/modsecurity/lib
    make -j"$(workers)" > /dev/null
    make install > /dev/null
    echo /usr/local/modsecurity/lib > /etc/ld.so.conf.d/panelix-modsecurity.conf
    ldconfig
)

ruleset() {
    curl -fsSL --retry 3 https://codeload.github.com/coreruleset/coreruleset/tar.gz/refs/tags/v4.22.0 -o rules.tgz
    echo 'b0e3f9683ec5d39c68ccbc95677e3d77981c53161f651eac279ee706bf813dd7  rules.tgz' | sha256sum -c -
    tar xf rules.tgz
    install -d /etc/modsecurity/panelix /usr/share/panelix-crs
    if [[ ! -e /etc/modsecurity/panelix/crs-setup.conf ]]; then
        install -m 0644 coreruleset-4.22.0/crs-setup.conf.example /etc/modsecurity/panelix/crs-setup.conf
    fi
    cp -R coreruleset-4.22.0/rules /usr/share/panelix-crs/
}
