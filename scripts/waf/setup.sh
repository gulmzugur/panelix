#!/bin/bash
# WAF kurulumu (opsiyonel): ModSecurity v3 + OWASP CRS. Root olarak:
#   bash /opt/panelix/scripts/waf/setup.sh
# Paketleri kurar (Ubuntu deposunda nginx modülü yoksa connector'u kaynaktan
# derler), /etc/nginx/modsecurity/ altına temel konfig yazar, nginx'i
# doğrulayıp reload eder. Domain bazlı toggle panelde: Domain > Security > WAF.

set -eu

RED='\033[0;31m'; GREEN='\033[0;32m'; YELLOW='\033[1;33m'; NC='\033[0m'
info() { echo -e "${GREEN}[INFO]${NC} $1"; }
warn() { echo -e "${YELLOW}[WARN]${NC} $1"; }
die()  { echo -e "${RED}[ERROR]${NC} $1"; exit 1; }

[[ $EUID -eq 0 ]] || die "Run as root."

# --- 1. Paketler ---
export DEBIAN_FRONTEND=noninteractive
apt-get update -qq

# libnginx-mod-http-modsecurity Debian'da paketli; Ubuntu (22.04/24.04) depolarında
# YOK — distro paketi bulunamazsa nginx connector'u kaynaktan derlenir.
if apt-cache show libnginx-mod-http-modsecurity > /dev/null 2>&1; then
    apt-get install -y -qq libnginx-mod-http-modsecurity libmodsecurity3 modsecurity-crs \
        || die "ModSecurity packages could not be installed"
    info "ModSecurity distro packages installed"
else
    apt-get install -y -qq libmodsecurity3 libmodsecurity-dev modsecurity-crs \
        build-essential git libpcre3-dev zlib1g-dev libssl-dev ca-certificates \
        || die "ModSecurity packages could not be installed"

    if [ ! -f /usr/share/nginx/modules/ngx_http_modsecurity_module.so ]; then
        info "Distro nginx module not available — compiling ModSecurity-nginx connector..."
        build=$(mktemp -d /root/modsec-build.XXXXXX)
        version=$(nginx -v 2>&1 | grep -oE '[0-9]+\.[0-9]+\.[0-9]+')
        curl -fsSL -o "$build/nginx.tar.gz" "https://nginx.org/download/nginx-${version}.tar.gz" \
            || die "nginx source download failed"
        tar xzf "$build/nginx.tar.gz" -C "$build"
        git clone -q --depth 1 -b v1.0.3 https://github.com/owasp-modsecurity/ModSecurity-nginx.git "$build/ModSecurity-nginx"
        (cd "$build/nginx-${version}" \
            && ./configure --with-compat --add-dynamic-module="$build/ModSecurity-nginx" > /dev/null \
            && make modules -j"$(nproc)") || die "ModSecurity connector build failed"
        mkdir -p /usr/share/nginx/modules
        cp "$build/nginx-${version}/objs/ngx_http_modsecurity_module.so" /usr/share/nginx/modules/ \
            || die "module copy failed"
        rm -rf "$build"
    fi

    if [ ! -f /etc/nginx/modules-enabled/60-modsecurity.conf ]; then
        echo "load_module modules/ngx_http_modsecurity_module.so;" > /etc/nginx/modules-enabled/60-modsecurity.conf
    fi
    info "ModSecurity connector built and loaded"
fi

# --- 2. Temel konfig ---
mkdir -p /etc/nginx/modsecurity

# Distro CRS kurulumunda dosyalar /usr/share/modsecurity-crs/ altındadır,
# beklenen yola sembolik link verilir
if [ -d /usr/share/modsecurity-crs ] && [ ! -d /etc/modsecurity/owasp-crs ]; then
    mkdir -p /etc/modsecurity
    ln -sfn /usr/share/modsecurity-crs /etc/modsecurity/owasp-crs
    cp -n /usr/share/modsecurity-crs/crs-setup.conf.example /etc/modsecurity/owasp-crs/crs-setup.conf 2>/dev/null || true
    info "OWASP CRS linked to /etc/modsecurity/owasp-crs"
fi

# Temel modsec ayarları (CRS include'unu panel üretir: panelix.conf)
mkdir -p /etc/modsecurity
home=${PANELIX_HOME:-/opt/panelix}
if [ ! -s /etc/modsecurity/modsecurity.conf ]; then
    install -m 0644 "$home/services/modsecurity/modsecurity.conf" /etc/modsecurity/modsecurity.conf
fi

info "ModSecurity base config written (DetectionOnly)"

# --- 3. Panel konfigini üret + nginx doğrula ---
home=${PANELIX_HOME:-/opt/panelix}

if [ -x "$home/www/bin/panelix" ]; then
    sudo -u panelix php "$home/www/bin/panelix" waf:config:write || warn "panelix waf:config:write failed (write manually)"
fi

nginx -t || die "nginx config test failed after WAF install"
systemctl reload nginx

info "WAF setup complete. Enable ModSecurity per domain from the panel."
warn "Review blocked requests before switching SecRuleEngine to 'On' in /etc/modsecurity/modsecurity.conf"
