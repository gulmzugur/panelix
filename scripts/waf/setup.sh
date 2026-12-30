#!/bin/bash
# Install the NGINX connector. Individual sites opt in through Web Protection.
set -euo pipefail
[[ $EUID == 0 ]]
source "${BASH_SOURCE[0]%/*}/../os/profile.sh"
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
cd "$work"
dependencies waf "${1:-}"
module=/usr/lib/nginx/modules/ngx_http_modsecurity_module.so
if [[ $ID == almalinux ]]; then module=/usr/lib64/nginx/modules/ngx_http_modsecurity_module.so; fi
if [[ ! -f $module ]]; then
    version=$(nginx -v 2>&1 | sed 's|.*/||;s/ .*//')
    case "$version" in
        1.18.0) hash=4c373e7ab5bf91d34a4f11a0c9496561061ba5eee6020db272a17a7228d35f99 ;;
        1.26.3) hash=69ee2b237744036e61d24b836668aad3040dda461fe6f570f1787eab570c75aa ;;
        1.24.0) hash=77a2541637b92a621e3ee76776c8b7b40cf6d707e69ba53a940283e30ff2f55d ;;
        *)
            echo "No verified connector source for nginx $version" >&2
            exit 1
            ;;
    esac
    dependencies connector
    curl -fsSL "https://nginx.org/download/nginx-$version.tar.gz" -o nginx.tgz
    curl -fsSL https://codeload.github.com/owasp-modsecurity/ModSecurity-nginx/tar.gz/refs/tags/v1.0.4 -o connector.tgz
    echo "$hash  nginx.tgz" | sha256sum -c -
    echo 'bb596d146ad0650014168dda9dc8d07c50a070010044c95ed0d167a9a78e63a1  connector.tgz' | sha256sum -c -
    tar xf nginx.tgz
    tar xf connector.tgz
    (cd "nginx-$version" && ./configure --with-compat --add-dynamic-module=../ModSecurity-nginx-1.0.4 && make modules -j2)
    install -D -m0644 "nginx-$version/objs/ngx_http_modsecurity_module.so" "$module"
fi
mkdir -p /etc/nginx/{modules-enabled,modsecurity}
if ! grep -qsE '^[[:space:]]*load_module .*modsecurity' /etc/nginx/modules-enabled/*.conf; then
    echo "load_module $module;" > /etc/nginx/modules-enabled/60-modsecurity.conf
fi
rules=/etc/nginx/modsecurity/panelix.conf
if [[ ! -s $rules ]]; then
    cat > "$rules" << 'RULES'
SecRuleEngine On
SecRequestBodyAccess On
SecResponseBodyAccess Off
SecAuditEngine Off
Include /etc/modsecurity/crs/crs-setup.conf
Include /usr/share/modsecurity-crs/rules/*.conf
RULES
    if [[ $ID == almalinux || ${SUITE:-} == bullseye ]]; then
        sed -i -e 's|/etc/modsecurity/crs/|/etc/modsecurity/panelix/|' \
            -e 's|/usr/share/modsecurity-crs/|/usr/share/panelix-crs/|' "$rules"
    fi
fi
cat > test.conf << EOF
include /etc/nginx/modules-enabled/*.conf;
events {}
http { server { listen 127.0.0.1:19876; modsecurity on; modsecurity_rules_file $rules; } }
EOF
nginx -t -c "$work/test.conf"
nginx -t
if systemctl is-active --quiet nginx; then systemctl reload nginx; fi
