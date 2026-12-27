#!/bin/bash
# Validate the source tree before synchronizing or migrating a release.
set -euo pipefail
cd "${1:?Expected the panel root}"
for file in install.sh scripts/{ftp/setup.sh,waf/setup.sh,mail/setup.sh,panel/backup.sh,release/check.sh,panel/address,node/cluster.cjs,panel/check.php,package/install,package/modules,release/update.sh,release/snapshot.sh,mail/helper,terminal/server.php,terminal/worker.php,terminal/ticket.php} \
    services/cron/cron.d/panelix \
    services/{go,nodejs,python}/environment \
    services/python/{gunicorn,uvicorn} \
    services/supervisor/conf.d/process.conf \
    services/ufw/applications.d/panelix \
    services/fail2ban/jail.d/panelix-mail.local \
    services/logrotate/panelix \
    services/mail/dovecot/auth-sql.conf.ext \
    services/mail/dovecot/dovecot-sql.conf.ext \
    services/mail/opendkim/KeyTable \
    services/mail/opendkim/opendkim.conf \
    services/mail/opendkim/SigningTable \
    services/mail/opendkim/TrustedHosts \
    services/mail/postfix/master.cf-submission.conf \
    services/mail/postfix/sqlite-aliases.cf \
    services/mail/postfix/sqlite-domains.cf \
    services/mail/postfix/sqlite-mailboxes.cf \
    services/modsecurity/modsecurity.conf \
    services/nginx/fastcgi_params \
    services/nginx/nginx.conf \
    services/nginx/proxy_params \
    services/nginx/sites-enabled/panelix.conf \
    services/php-fpm/conf.d/90-panelix.ini \
    services/php-fpm/fpm/pool.d/panelix.conf \
    services/pure-ftpd/conf/ChrootEveryone \
    services/pure-ftpd/conf/MinUID \
    services/pure-ftpd/conf/PAMAuthentication \
    services/pure-ftpd/conf/PureDB \
    services/sudo/sudoers.d/panelix \
    services/systemd/panelix-fpm.service \
    services/php-fpm/fpm/php-fpm.conf \
    services/systemd/panelix-terminal.service \
    www/translations/messages.{tr,en}.yaml \
    LICENSE README.md \
    data/nginx/templates/{php,static,nodejs,python,go,proxy}.conf \
    www/{.env,bin/console,bin/panelix,composer.json,composer.lock,config/routes.yaml,src/Kernel.php,templates/web/layout.html.twig,public/index.php} \
    www/src/Shared/Security/{PanelAccess,PanelLoginLimiter}.php \
    www/migrations/Version2026122512{01..10}00.php \
    www/public/assets/panelix/03-App/Panelix-Favicon.{png,svg} \
    www/public/errors/{502,503,504}.html www/public/assets/tailwind.config.js \
    www/public/assets/js/editor.LICENSE.txt \
    www/public/assets/js/{theme,theme-fallback,account-view,domain-view,editor,files,runtime,panel-server,terminal,charts}.js \
    www/public/assets/libraries/{tailwind.js,alpinejs.js,apexcharts.min.js,xterm.min.js,xterm.min.css}; do
    test -s "$file" || { echo "Missing release file: $file" >&2; exit 1; }
done
for script in install.sh scripts/*/*.sh scripts/package/{install,modules}; do bash -n "$script"; done
test -d www/public/assets/brands
test -d www/public/assets/panelix
test -d www/migrations
