# Kurulum ve işletim

[Panelix belgeleri](readme.md) / [Sunucu yönetimi](readme.md#sunucu-yönetimi)

Yeni bir Linux sunucusuna Panelix kurun. Mevcut sunucularda güncelleme, yedekleme ve arıza teşhisi bölümlerini kullanın.

**Bu sayfada**

[Temiz kurulum](#temiz-kurulum) · [Güncelleme ve geri dönüş](#güncelleme-ve-geri-dönüş) · [Zamanlanmış görevler](#zamanlanmış-görevler) · [İsteğe bağlı servisler](#isteğe-bağlı-servisler) · [Yedek ve kurtarma](#yedek-ve-kurtarma) · [Günlük kontroller ve teşhis](#günlük-kontroller-ve-teşhis)

## Betik dizinleri

| Dizin | İşlev |
| --- | --- |
| scripts/os | Dağıtım ve sürüm algılama, paket yönetimi ve ortak servis ayarları. |
| scripts/reset | [Çalışma alanı sıfırlama](reset.md) için SSH önizlemesi, karantina ve manifest doğrulaması. |
| scripts/release | build.py dağıtım arşivini oluşturur. check.sh dosyaları ve Bash sözdizimini denetler. snapshot.sh güncellemeden önce kurtarma kopyası alır. update.sh kaynakları eşitler ve güncellemeyi başlatır. |
| scripts/panel | check.php ortamı doğrular. address panelin adresini ve portunu yönetir. backup.sh uygulamayı ve SQLite veritabanını yedekler. |
| scripts/package | install yalnızca izin verilen paketin doğrulanmış aday sürümünü kurar. |
| scripts/node | cluster.cjs Node.js çalışanlarını başlatır. |
| scripts/ftp, scripts/waf, scripts/mail | setup.sh ilgili hizmeti kurar. mail/helper posta yönetimi işlemlerini yürütür. |
| scripts/terminal | server.php WebSocket bağlantısını, ticket.php erişim biletini, worker.php süreç çıktısını yönetir. |

Ubuntu 22.04 ve 24.04 için PHP-FPM ve CLI varsayılanı 8.6 olup paketler Ondřej PHP deposundan kurulur. Ubuntu 26.04, dağıtımın kendi PHP 8.5 paketlerini ve Dovecot 2.4 ayarlarını kullanır. İlgili PHP sürümü için Redis paketi yoksa ve uzantı yüklü değilse kurucu derleme araçlarını yükler, PECL üzerinden Redis 6.4.0 kaynak arşivini indirir ve sabit SHA-256 değeriyle doğrular. Uzantıyı o sürümün phpize ve php-config araçlarıyla derler. Kaynaktan kurulan uzantıyı PHP yükseltmelerinde ayrıca denetleyin. Mevcut sitelerin sürümleri korunur. Panelin FPM soket adı sürümü içerir. Panelin PHP süreçlerini panelix-fpm, siteleri ise sürüme göre php8.6-fpm gibi ayrı servisler yönetir. Çalışma Ortamı ekranındaki isteğe bağlı PHP eklentileri aynı FPM sürümündeki tüm sitelere uygulanır. CLI ayarları değişmez. İşlemi yönetici onaylar. Güncellemeden önce eklentiye ihtiyaç duyan diğer siteleri kontrol edin.

Kurulum ve güncellemede her adımın numarası, adı ve süresi görünür. Hata durumunda kurucu durur ve başarısız adımı, çıkış kodunu ve toplam süreyi bildirir.

`install.sh`, `scripts/os/profile.sh` üzerinden `/etc/os-release` dosyasındaki `ID` ve `VERSION_ID` değerlerini okur. Desteklenmeyen dağıtım ve sürümlerde paket kurmadan durur. AlmaLinux için ana sürümü esas alır. Örneğin 9.9, AlmaLinux 9 akışını kullanır.

| Dağıtım | Panel PHP sürümü | Kaynak |
|---|---|---|
| Ubuntu 22.04 ve 24.04 | 8.6 | Ondřej PHP |
| Ubuntu 26.04 | 8.5 | Ubuntu |
| Debian 11 | 8.4 | SHA-256 ile doğrulanan kaynak kod |
| Debian 12 | 8.2 | Debian |
| Debian 13 | 8.4 | Debian |
| AlmaLinux 8 ve 9 | 8.4 | Remi ve EPEL |
| AlmaLinux 10 | 8.3 | AppStream ve EPEL |

**Debian 11 için uyarı** — [Ücretsiz LTS süresi](https://www.debian.org/releases/) 31 Ağustos 2026 tarihinde doldu. Yeni sunucular için daha güncel bir sürüm seçin. Kurucu eski güvenlik deposunu gerektiğinde imzalı arşivden okur. Debian 11'de PHP ve ModSecurity, AlmaLinux 10'da ModSecurity derlenir. Bu bileşenlerin güvenlik güncellemeleri için kaynak sürümleri ve SHA-256 değerleri ayrıca takip edilmelidir.

Debian ve AlmaLinux üzerinde MySQL 8.4, MariaDB ve MongoDB gibi Docker içinde ayrı bir veri birimi kullanır. MySQL yalnızca `127.0.0.1:3306` üzerinde yayımlanır. PostgreSQL dağıtım paketlerinden kurulur. AlmaLinux 10'da Redis uyumlu Valkey kullanılır. Kurucu etkin firewalld servisinin varsayılan bölgesine portları ekler. Diğer sistemlerde UFW kullanır. Panelin UFW ekranı firewalld kurallarını yönetmez.

Sürümler ve paket kaynakları `ubuntu.sh`, `debian.sh` ve `almalinux.sh` dosyalarındadır. Paket yönetimi, katalog ve güncelleme işlemleri `apt.sh` ve `dnf.sh` içinde bulunur. Ortak PHP-FPM, servis ve güvenlik duvarı adımları `common.sh` içindedir. Yeni bir dağıtım eklerken `profile.sh` izin listesini ve `scripts/release/check.sh` dosya denetimini güncelleyin.

## Temiz kurulum

Ubuntu 22.04, 24.04 ve 26.04, Debian 11, 12 ve 13 veya AlmaLinux 8, 9 ve 10 üzerinde bu iş için ayrılmış bir sunucu kullanın. Kurucu root ister, kök bölümde 12.000.000 KiB boş alanı ve 80, 443, 8443 TCP dinleyicilerini kontrol eder. UFW için sshd yapılandırmasındaki portları, varsa geçerli SSH bağlantısının sunucu portunu ve Panelix profilini (80, 443, 8443 TCP ve 443 UDP) açar. Özel SSH portunuz varsa erişimi ve kurtarma konsolunu önceden doğrulayın.

[Arşivi ve özetini](release.md) aynı dizine aktarın. Aşağıdaki adımları yeni sunucuda root olarak çalıştırın. Herhangi bir hata alırsanız sonraki adıma geçmeyin.

```bash
set -e
sha256sum -c panelix.tar.gz.sha256
test ! -e /opt/panelix
tar -xzf panelix.tar.gz -C /opt
bash /opt/panelix/scripts/release/check.sh /opt/panelix
bash /opt/panelix/install.sh install
sudo -u panelix php /opt/panelix/www/bin/console user:add \
  --email=admin@example.org --first=Panel --last=Admin --role=super-admin
```

E-posta adresini değiştirin, parolayı gizli istemde girin. Kurucu sistem paketlerini ve dağıtıma uygun PHP sürümlerini kurar, `panelix` kullanıcısını, SQLite dosyasını ve yerel ortamı hazırlar. Composer bağımlılıklarını kurup migration, varlık, önbellek ve servis denetimlerini çalıştırır. PHP-FPM, Nginx, cron, sudoers ve terminal tanımlarını yerleştirir.

İlk erişim `https://SUNUCU:8443` üzerinden kendinden imzalı sertifika ile yapılır. MFA kurulumunu tamamlayın. Genel erişimden önce [TLS, panel adresi ve posta](release.md) ayarlarını doğrulayın. `DEFAULT_URI` ve `MAILER_DSN` için parola yenileme iletisini gerçek bir test alıcısında sınayın.

### Kurulumdan sonra

İlk yöneticiye `super-admin` rolünü verin. Sunucu Genel Bakış ekranında **Güncelle** düğmesi APT paketlerini kaldırma yapmadan günceller. İşlemi `journalctl -u panelix-apt-upgrade` ile izleyin. Gerekirse yeniden başlatmayı ayrıca planlayın.

MySQL 3306 ve PostgreSQL 5432 yerel servislerdir. MariaDB 3307 ve MongoDB 27017 yerel Docker portları üzerinden çalışır. Verileri ayrı Docker birimlerinde tutulur. `scripts/package/databases` yönetim bağlantılarını Panelix'e kaydeder. Sunucu kimlik bilgileri yalnızca root tarafından okunabilen `/etc/panelix/databases` altındadır. Bu dizini güvenli biçimde yedekleyin. Panel SQLite yedeği site veritabanlarını veya Docker birimlerini içermez.

Node.js, Python ve Go sürümleri `/opt/panelix/runtimes` altında yan yana kurulur. Sistem Python'u korunur. Yeni sitelerde boş dizin veya / doğrudan htdocs anlamına gelir. Alt alan adının ayrı bir htdocs dizini bulunur. Eski Unix hesaplarının ev dizinleri yerinde kalır. Bu dizinler ayrıca taşınacaksa dosyaları, kullanıcı ev dizinini, PHP havuzlarını ve Nginx kökünü birlikte güncelleyin.

`/opt/panelix` altında site yedekleri `backups/sites`, kurtarma kopyaları `backups/recovery`, güncelleme dosyaları `update`, panel sertifikasının doğrulama dosyaları `acme` dizinindedir. Root tarafından yazılan cron, sıfırlama ve FPM günlükleri `system-logs` altındadır. Önceki günlükler yerinde kalır.

`bash /opt/panelix/install.sh update` eski dizinleri taşır. Mevcut sanal ortamlar, servisler, sertifika yenilemeleri ve devam eden güncelleme için eski runtime, ACME ve güncelleme yollarında sembolik bağlantı bırakır. Yeni kurulumlarda bu bağlantılar oluşturulmaz. Elle alınan bir anlık kopya varsa önceki kurtarma kopyaları `backups/recovery/legacy` altına taşınır. Hedefte çakışma varsa kurucu durur.

FQDN için genel DNS kaydını bu sunucuya yöneltin. Beş dakikada bir çalışan görev HTTP-01 ile panelin HTTPS sertifikasını alır. 8443 kurtarma erişimi korunur. Yeni sitelerde `ssl:pending` DNS hazır değilse 15 dakika sonra tekrar dener. Başarısız ACME istekleri arasındaki süre kademeli olarak uzar. Haftalık panel yedeği pazar günü sunucu saatine göre 02.15'te çalışır.

Posta istemcileri için FQDN sertifikasını, Postfix ve Dovecot ayarlarını doğrulayın. Bulut ve sunucu güvenlik duvarında yalnız kullanılacak portları açın. Cloudflare aktarımında önceden tanımlı kayıtlar korunur. Harici teslimat, MX, DKIM ve ters DNS ayrıca sınanmalıdır.

## Güncelleme ve geri dönüş

Arşiv kullanan sunucularda [arşivle yükseltme](release.md#arşivle-yükseltme-ve-geri-alma) adımlarını izleyin. `install.sh update` yerleştirilmiş kaynakları kullanır. Yeni sürüm indirmez.

İmzalı sürümler için süper yönetici hesabınızla Ayarlar bölümünden sürüm denetimini başlatın. Yedeklerinizi doğrulayıp hedef sürümü onayladıktan sonra kurulum arka planda çalışır. Panel kendiliğinden kurulum başlatmaz.

Kurucu, imzayı ve arşiv özetini denetler. `/opt/panelix/backups/recovery/update-*` dizininde uygulama ile SQLite anlık kopyasını oluşturur. Sistem ayarlarını ve müşteri verilerini ayrıca yedekleyin. Durumu `/opt/panelix/update/status` dosyasından, ayrıntıları root olarak `/opt/panelix/update/update.log` dosyasından izleyin. Ardından panel girişini, şemayı ve servisleri doğrulayın.

## Zamanlanmış görevler

[Kurulan cron dosyası](../services/cron/cron.d/panelix) sunucunun cron saatine göre çalışır. Çıktılar `/opt/panelix/logs/` altındadır.

| Sıklık | Komut | Günlük |
| --- | --- | --- |
| Her dakika | `monitoring:data:collect` | `monitoring.log` |
| Her dakika, kilitli | `operation:work --idle` | `operations.log` |
| Her 5 dakika, kilitli | `monitoring:sites:collect` | `monitoring.log` |
| Her 5 dakika | `backup:plans:run` | `backup-plans.log` |
| Saat başı | `account:limits:apply` | `limits.log` |
| Her gün 03.00 | `ssl:renew` etkin ve otomatik yenilemesi açık Let’s Encrypt sertifikalarını son 30 günde, süre dolduğunda veya bitiş tarihi bilinmiyorsa yeniler. | `lets-encrypt.log` |
| Her gün 03.30 | `session:cleanup` | `sessions-cleanup.log` |
| Pazar 02.00 | `backup:create` | `backup.log` |

## İsteğe bağlı servisler

- Posta için `bash /opt/panelix/scripts/mail/setup.sh` Postfix, Dovecot, OpenDKIM ve ilgili Fail2ban ayarlarını hazırlar. Posta alanları, kutular ve takma adlar panel SQLite dosyasından okunur. MX, SPF, DKIM ve DMARC kayıtlarını kontrol edin.
- FTP için `bash /opt/panelix/scripts/ftp/setup.sh` ile Pure-FTPd ve PureDB ayarlarını uygulayın. Site hesabı ve dizin erişimini doğrulayın.
- Web uygulamalarında dil paketlerini, Supervisor ve portları [çalışma ortamı kılavuzuna](frontend.md#çalışma-ortamları-ve-bağlantılar) göre hazırlayın. Otomatik yayın için [push webhook](api.md#dağıtım-webhooku) ayarlarını kullanın.

## Yedek ve kurtarma

Site yedekleri için `backup:create`, `backup:restore` ve plan komutlarını [CLI kılavuzundan](cli.md) inceleyin. Hedefe aktarım sonrası arşivi ayrı ortamda açarak site dosyalarını, veritabanı dökümlerini ve vhost ayarlarını sınayın.

`scripts/panel/backup.sh` uygulamayı ve SQLite kopyasını `/opt/panelix/backups/panel/` altına alır. Bütünlüğü doğrulanmış son üç panel kopyasını tutar. Diğer yedek dizinlerini etkilemez. `scripts/release/snapshot.sh` güncelleme öncesi ayrı bir kurtarma kopyası oluşturur. Çalışan SQLite dosyasını tek başına kopyalamayın. [.backup ve bütünlük kontrolü](database.md) kullanın.

## Günlük kontroller ve teşhis

```bash
cd /opt/panelix/www
sudo -u panelix php ../scripts/panel/check.php
sudo -u panelix php bin/console doctrine:migrations:up-to-date --env=prod --no-debug
sudo -u panelix php bin/console lint:container --env=prod --no-debug
nginx -t
visudo -cf /etc/sudoers.d/panelix
systemctl status nginx panelix-fpm "php$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')-fpm" cron panelix-terminal
```

- **502 veya 504** durumunda Nginx hata günlüğü, FPM havuzu ve soketini kontrol edin. Site uygulamalarında Supervisor ve yerel portu da sınayın.
- **Kuyruk ilerlemiyorsa** `/etc/cron.d/panelix`, `operations.log`, çalışan işçi ve `www/var/operations.lock` kilidini inceleyin.
- **Terminal bağlanmıyorsa** `journalctl -u panelix-terminal`, 127.0.0.1:8085, Nginx WebSocket aktarımı ve bilet dizini izinlerini inceleyin.
- **SQLite yazılamıyorsa** dosya ve üst dizin sahipliğini, disk alanını ve uzun yazma işlemlerini kontrol edin. WAL ve SHM dosyalarını çalışan veritabanından silmeyin.

## Site adları ve www

Panelix, yeni bir site için NGINX yapılandırmasına tam alan adını ve aynı adın `www.` ön ekli karşılığını yazar. Örneğin `example.org` ve `www.example.org` aynı siteye gider. Başında zaten `www.` bulunan adlara ikinci bir ön ek eklenmez. Alt alan adı kayıtları yalnızca tanımlandıkları tam adla eşleşir.

- DNS sağlayıcısında ana ad ve `www` için doğru kayıtları oluşturun. IPv6 kullanıyorsanız AAAA kayıtlarını da kontrol edin.
- HTTPS için sertifikada iki adın da bulunduğunu doğrulayın. HTTPS yönlendirmesini bundan sonra açın.
- Mevcut sitelerde özel NGINX değişikliklerini yedekleyin. Site ayarlarını kaydetmek üretilen yapılandırmayı yeniler. Özel sanal sunucu dosyalarını kaydetmeden önce karşılaştırın.
- Aynı adı başka bir siteye veya alt alan adına atamadan önce eski atamayı kaldırın. `nginx -t` çıktısında `conflicting server name` uyarısı varsa çakışan adları düzeltin. Varsayılan sunucu tanımsız adlara 404 döndürür.
