#!/bin/bash
# Validate the source tree before synchronizing or migrating a release.
set -euo pipefail
cd "${1:?Expected the panel root}"
for file in install.sh \
    scripts/reset/{reset.sh,manifest,workspace.py} \
    scripts/os/{profile,common,apt,ubuntu,debian,almalinux,dnf}.sh \
    scripts/panel/{address,backup.sh,check.php,hostname,optimize} \
    scripts/ftp/{setup.sh,certificate} \
    scripts/mail/{setup.sh,helper,configure,dkim,keeper.py} \
    scripts/terminal/{bridge.py,server.php,worker.php,ticket.php} \
    scripts/package/{install,modules,services,upgrade,runtimes,databases,register.php} \
    scripts/release/{check.sh,update.sh,snapshot.sh,feed.php,publisher.pub} \
    scripts/{waf/setup.sh,node/cluster.cjs} \
    services/cron/cron.d/panelix \
    services/{go,nodejs,python}/environment \
    services/python/{gunicorn,uvicorn} \
    services/supervisor/conf.d/process.conf \
    services/ufw/applications.d/panelix \
    services/fail2ban/jail.d/panelix-mail.local \
    services/logrotate/panelix \
    services/mail/dovecot/sql.conf \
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
    services/systemd/panelix-mail-db.service services/systemd/panelix-terminal.service \
    www/translations/messages.{tr,en}.yaml \
    LICENSE README.md \
    data/nginx/templates/{php,static,nodejs,python,go,proxy}.conf \
    www/{.env,bin/console,bin/panelix,composer.json,composer.lock,config/routes.yaml,src/Kernel.php,templates/web/layout.html.twig,public/index.php} \
    www/src/Shared/Security/{PanelAccess,PanelLoginLimiter}.php \
    www/migrations/Version2026122512{01..10}00.php www/migrations/Version20261229210000.php \
    www/migrations/Version20261230{11,12}0000.php \
    www/config/packages/assistant.yaml \
    www/src/Module/AiAssistant/Controller/Web/Assistant{,Settings}Controller.php \
    www/templates/web/AiAssistant/{index,settings,_activity,_capabilities,_guides,_icons,_limits,_tasks}.html.twig \
    www/src/Module/Panel/Service/{ReleaseState,UpdateLog,Notifications}.php \
    www/templates/web/Panel/{_assistant-access,_release-status,notifications,settings,server,update}.html.twig \
    www/public/assets/js/live-notifications.js \
    www/public/assets/{assistant,assistant-settings,assistant-access}.css www/public/assets/js/{assistant,assistant-settings}.js \
    www/public/assets/panelix/03-App/Panelix-Favicon.{png,svg} \
    www/public/errors/{502,503,504}.html www/public/assets/tailwind.config.js \
    www/public/assets/js/editor.LICENSE.txt \
    www/public/assets/js/{theme,theme-fallback,account-view,domain-view,editor,files,runtime,panel-server,terminal,charts}.js \
    www/public/assets/libraries/{tailwind.js,alpinejs.js,apexcharts.min.js,xterm.min.js,xterm.min.css}; do
    test -s "$file" || {
        echo "Missing release file: $file" >&2
        exit 1
    }
done
for script in install.sh scripts/*/*.sh scripts/package/{install,modules,services,upgrade,runtimes,databases} \
    scripts/mail/{configure,dkim} scripts/ftp/certificate scripts/panel/{hostname,optimize}; do
    bash -n "$script"
done
(cd services && sha256sum --quiet -c ../scripts/reset/manifest)
test -d www/public/assets/brands
test -d www/public/assets/panelix
test -d www/migrations
