# Sistem servisleri

[Panelix belgeleri](readme.md) / [Sunucu yönetimi](readme.md#sunucu-yönetimi)

Bir servis ayarını değiştirmeden önce kaynak şablonu, sunucudaki hedef dosyayı ve onu yazan betiği bulun.

**Bu sayfada**

[Şablondan sistem dosyasına](#şablondan-sistem-dosyasına) · [Dosya eşlemeleri](#dosya-eşlemeleri) · [Şablon değişkenleri](#şablon-değişkenleri) · [Şablon değiştirme](#şablon-değiştirme) · [Çalışma sırasında oluşturulan dosyalar](#çalışma-sırasında-oluşturulan-dosyalar)

## Şablondan sistem dosyasına

[Servis şablonları](../services/) kurulum paketinde `/opt/panelix/services` altında yer alır. [Kurucu](../install.sh) ve ilgili servis betikleri, şablondaki değişkenleri sunucuya ait değerlerle doldurup dosyayı hedef dizine yazar.

Örneğin `services/nginx/sites-enabled/panelix.conf` panelin Nginx ayarlarını içerir. Kurulumdan sonra etkin dosya `/etc/nginx/sites-enabled/panelix.conf` olur. Siteye özel sanal sunucular ayrı şablonlardan üretilir.

## Dosya eşlemeleri

İlk sütundaki yollar `services/` dizinine göredir.

| Şablon | Sunucudaki hedef | Kurulum adımı | Sahip ve izin |
|---|---|---|---|
| `ufw/applications.d/panelix` | `/etc/ufw/applications.d/panelix` | `scripts/os/common.sh` `firewall` | root:root 644 |
| `supervisor/conf.d/process.conf` | `/etc/supervisor/conf.d/` altındaki uygulama tanımları | Programs | Uygulama oluşturulurken yazılır |
| `go/environment`, `nodejs/environment`, `python/environment` | Supervisor komutundaki ortam değişkenleri | RuntimeConfig | Kaynak şablon |
| `python/gunicorn`, `python/uvicorn` | WSGI ve ASGI başlatma komutları | RuntimeConfig | Kaynak şablon |
| `systemd/panelix-fpm.service` | `/etc/systemd/system/panelix-fpm.service` | `scripts/os/common.sh` `fpm` | root:root 644 |
| `php-fpm/fpm/php-fpm.conf` | `/etc/panelix/fpm/php-fpm.conf` | `scripts/os/common.sh` `fpm` | root:root 644 |
| logrotate/panelix | /etc/logrotate.d/panelix | cron | root:root 644 |
| ModSecurity / OWASP CRS | /etc/nginx/modsecurity/panelix.conf | scripts/waf/setup.sh | root:root 644 |
| `nginx/nginx.conf` | `/etc/nginx/nginx.conf` | install.sh `web` | root:root 644 |
| `nginx/fastcgi_params` | `/etc/nginx/fastcgi_params` | install.sh `web` | root:root 644 |
| `nginx/proxy_params` | `/etc/nginx/proxy_params` | install.sh `web` | root:root 644 |
| `nginx/sites-enabled/panelix.conf` | `/etc/nginx/sites-enabled/panelix.conf` | install.sh `web` | root:root 644 |
| `nginx/ssl-certificates/` *(çalışma zamanı)* | — (Kurucu kendinden imzalı panel sertifikasını burada oluşturur) | install.sh `web` | — |
| `php-fpm/fpm/pool.d/panelix.conf` | `/etc/panelix/fpm/pool.d/panelix.conf` | `scripts/os/common.sh` `fpm` | root:root 644 |
| `php-fpm/conf.d/90-panelix.ini` | `/etc/panelix/fpm/conf.d/90-panelix.ini` | `scripts/os/common.sh` `fpm` | root:root 644 |
| `systemd/panelix-terminal.service` | `/etc/systemd/system/panelix-terminal.service` | install.sh `terminal` | root:root 0644 |
| `cron/cron.d/panelix` | `/etc/cron.d/panelix` | install.sh `cron` | root:root 644 |
| `sudo/sudoers.d/panelix` | `/etc/sudoers.d/panelix` | install.sh `sudoers` (`visudo -cf` doğrulalı) | root:root 440 |
| `mail/postfix/sqlite-domains.cf` | `/etc/postfix/sqlite-domains.cf` | mail/setup.sh `render` | root:postfix 0640 |
| `mail/postfix/sqlite-mailboxes.cf` | `/etc/postfix/sqlite-mailboxes.cf` | mail/setup.sh `render` | root:postfix 0640 |
| `mail/postfix/sqlite-aliases.cf` | `/etc/postfix/sqlite-aliases.cf` | mail/setup.sh `render` | root:postfix 0640 |
| `mail/postfix/master.cf-submission.conf` | `/etc/postfix/master.cf`'e append (grep-guard'lı) | mail/setup.sh | — |
| `mail/dovecot/sql.conf` | `/etc/dovecot/conf.d/auth-sql.conf.ext` | Dovecot 2.4 için `scripts/mail/setup.sh` ve `scripts/mail/configure` | root:root 0644 |
| `mail/dovecot/auth-sql.conf.ext` | `/etc/dovecot/auth-sql.conf.ext` | mail/setup.sh | root:root 0644 |
| `mail/dovecot/dovecot-sql.conf.ext` | `/etc/dovecot/dovecot-sql.conf.ext` | mail/setup.sh | root:root 0600 |
| `mail/opendkim/opendkim.conf` | `/etc/opendkim.conf` | mail/setup.sh | opendkim:opendkim 0644 |
| `mail/opendkim/SigningTable` | `/etc/opendkim/SigningTable` | mail/setup.sh (per-domain satırları panel CLI ekler) | opendkim:opendkim 0644 |
| `mail/opendkim/KeyTable` | `/etc/opendkim/KeyTable` | mail/setup.sh (per-domain satırları panel CLI ekler) | opendkim:opendkim 0644 |
| `mail/opendkim/TrustedHosts` | `/etc/opendkim/TrustedHosts` | mail/setup.sh | opendkim:opendkim 0644 |
| `fail2ban/jail.d/panelix-mail.local` | `/etc/fail2ban/jail.d/panelix-mail.local` | mail/setup.sh | root:root 644 |
| `pure-ftpd/conf/ChrootEveryone` | `/etc/pure-ftpd/conf/ChrootEveryone` | scripts/ftp/setup.sh | root:root 644 |
| `pure-ftpd/conf/PAMAuthentication` | `/etc/pure-ftpd/conf/PAMAuthentication` | scripts/ftp/setup.sh | root:root 644 |
| `pure-ftpd/conf/PureDB` | `/etc/pure-ftpd/conf/PureDB` | scripts/ftp/setup.sh | root:root 644 |
| `pure-ftpd/conf/MinUID` | `/etc/pure-ftpd/conf/MinUID` | scripts/ftp/setup.sh | root:root 644 |

## Şablon değişkenleri

Kurulum betikleri çift süslü parantez içindeki adları aşağıdaki değerlerle değiştirir.

| Yer tutucu | Değer | Kullanıldığı dosyalar |
|---|---|---|
| `{{PHP}}` | `8.6` | Panel Nginx ve PHP-FPM soketi |
| `{{PANELIX_HOME}}` | `/opt/panelix` | cron, php-fpm pool |
| `{{PANELIX_USER}}` | `panelix` | cron, sudoers, php-fpm pool |
| `{{PANELIX_DB_FILE}}` | `/opt/panelix/data/panelix.sqlite3` | postfix sqlite-*.cf, dovecot-sql.conf.ext |
| `{{VMAIL_UID}}` / `{{VMAIL_GID}}` | kurulumda üretilen vmail kullanıcısının uid/gid'i | dovecot auth-sql.conf.ext |
| `{{VMAIL_PATH}}` | `/var/vmail` | dovecot auth-sql.conf.ext |

## Şablon değiştirme

1. Tablodan hedef dosyayı ve onu yazan betiği bulun. Yeni bir şablon ekliyorsanız betiğin bu dosyayı kullandığını doğrulayın.
2. [Depo ayarlarına](../.gitattributes) uygun olarak LF satır sonlarını koruyun.
3. Kabul sunucusunda oluşturulan dosyanın sahibini ve izinlerini kontrol edin. Nginx için `nginx -t`, sudoers için `visudo -cf /etc/sudoers.d/panelix` çalıştırın.

## Çalışma sırasında oluşturulan dosyalar

Güvenlik duvarı kurallarını kurucu `ufw allow` ile uygular. Docker Compose projeleri `$PANELIX_HOME/compose` altında tutulur. Aşağıdaki dosyalar ise site veya servis işlemleri sırasında değişebilir.

- `Vhosts`/`Subdomains` → `/etc/nginx/sites-enabled/<domain>.conf`
- `Renderer` + `data/nginx/templates/` → vhost şablonları [site türüne göre üretilir](../data/nginx/templates/)
- `PoolCreator` → `/etc/php/<sürüm>/fpm/pool.d/<domain>.conf`
- `Supervisor\Programs` → `/etc/supervisor/conf.d/panelix-<domain>-<ad>.conf`
- `WebServer\Service\Waf` → `/etc/nginx/{http.d,waf,modsecurity,modules-enabled}`
  - İstek sınırı dosyası /etc/nginx/http.d/panelix-rl_<tire içermeyen site UUID’si>.conf yoluna yazılır. Önceki sürümden kalan alan adı tabanlı dosyalar otomatik silinmez. Birden fazla site aynı eski bölgeyi kullanabileceği için temizlemeden önce etkin Nginx yapılandırmasındaki başvuruları kontrol edin.
- `Certificates` → `/etc/nginx/ssl-certificates/<domain>.crt|.key`
- `cloudflare:ips:update` komutu IPv4 ve IPv6 listelerini doğruladıktan sonra `/etc/nginx/cloudflare/ips` dosyasını tek adımda değiştirir. Dosya [Nginx erişim kurallarını](https://nginx.org/en/docs/http/ngx_http_access_module.html) içerir. Komut Nginx’i yeniden yüklemez.
- `Limits` → `/etc/nginx/limits` + systemd slice
- BasicAuth komutları → `/etc/nginx/basic-auth/<domain>`
- `DomainDeleter` → `/etc/logrotate.d/<user>` (+ silme temizliği)

Terminal için isteğe bağlı ortam dosyası `/etc/default/panelix-terminal` olur. [Kurulum ve zamanlama](runbook.md) ile [erişim kontrollerini](security.md) birlikte inceleyin.
