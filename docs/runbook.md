# Kurulum ve işletim

[Panelix belgeleri](readme.md) / [Sunucu yönetimi](readme.md#sunucu-yönetimi)

Yeni bir Ubuntu sunucusuna Panelix kurun. Mevcut sunucularda güncelleme, yedekleme ve arıza teşhisi bölümlerini kullanın.

**Bu sayfada**

[Temiz kurulum](#temiz-kurulum) · [Güncelleme ve geri dönüş](#güncelleme-ve-geri-dönüş) · [Zamanlanmış görevler](#zamanlanmış-görevler) · [İsteğe bağlı servisler](#isteğe-bağlı-servisler) · [Yedek ve kurtarma](#yedek-ve-kurtarma) · [Günlük kontroller ve teşhis](#günlük-kontroller-ve-teşhis)

## Betik dizinleri

| Dizin | İşlev |
| --- | --- |
| scripts/release | build.py dağıtım arşivini oluşturur. check.sh dosyaları ve Bash sözdizimini denetler. snapshot.sh güncellemeden önce kurtarma kopyası alır. update.sh kaynakları eşitler ve güncellemeyi başlatır. |
| scripts/panel | check.php ortamı doğrular. address panelin adresini ve portunu yönetir. backup.sh uygulamayı ve SQLite veritabanını yedekler. |
| scripts/package | install yalnızca izin verilen paketin doğrulanmış aday sürümünü kurar. |
| scripts/node | cluster.cjs Node.js çalışanlarını başlatır. |
| scripts/ftp, scripts/waf, scripts/mail | setup.sh ilgili hizmeti kurar. mail/helper posta yönetimi işlemlerini yürütür. |
| scripts/terminal | server.php WebSocket bağlantısını, ticket.php erişim biletini, worker.php süreç çıktısını yönetir. |

PHP-FPM ve CLI için varsayılan sürüm 8.6. PHP paketleri Ondřej PHP deposundan kurulur. İlgili PHP sürümü için Redis paketi yoksa ve uzantı yüklü değilse kurucu derleme araçlarını yükler, PECL üzerinden Redis 6.4.0 kaynak arşivini indirir ve sabit SHA-256 değeriyle doğrular. Uzantıyı o sürümün phpize ve php-config araçlarıyla derler. Kaynaktan kurulan uzantıyı PHP yükseltmelerinde ayrıca denetleyin. Mevcut sitelerin sürümleri korunur. Panelin FPM soket adı sürümü içerir. Panelin PHP süreçlerini panelix-fpm, siteleri ise sürüme göre php8.6-fpm gibi ayrı servisler yönetir. Çalışma Ortamı ekranındaki isteğe bağlı PHP eklentileri aynı FPM sürümündeki tüm sitelere uygulanır. CLI ayarları değişmez. İşlemi yönetici onaylar. Güncellemeden önce eklentiye ihtiyaç duyan diğer siteleri kontrol edin.

## Temiz kurulum

Ubuntu 22.04 veya 24.04 üzerinde bu iş için ayrılmış bir sunucu kullanın. Kurucu root ister, kök bölümde 4.000.000 KiB boş alanı ve 80, 443, 8443 TCP dinleyicilerini kontrol eder. UFW için sshd yapılandırmasındaki portları, varsa geçerli SSH bağlantısının sunucu portunu ve Panelix profilini (80, 443, 8443 TCP ve 443 UDP) açar. Özel SSH portunuz varsa erişimi ve kurtarma konsolunu önceden doğrulayın.

[Arşivi ve özetini](release.md) aynı dizine aktarın. Aşağıdaki adımları yeni sunucuda root olarak çalıştırın. Herhangi bir hata alırsanız sonraki adıma geçmeyin.

```bash
set -e
sha256sum -c panelix.tar.gz.sha256
test ! -e /opt/panelix
tar -xzf panelix.tar.gz -C /opt
bash /opt/panelix/scripts/release/check.sh /opt/panelix
bash /opt/panelix/install.sh install
sudo -u panelix php /opt/panelix/www/bin/console user:add \
  --email=admin@example.org --first=Panel --last=Admin --role=admin
```

E-posta adresini değiştirin, parolayı gizli istemde girin. Kurucu sistem paketlerini ve PHP 8.2–8.6 sürümlerini kurar, `panelix` kullanıcısını, SQLite dosyasını ve yerel ortamı hazırlar. Composer bağımlılıklarını kurup migration, varlık, önbellek ve servis denetimlerini çalıştırır. PHP-FPM, Nginx, cron, sudoers ve terminal tanımlarını yerleştirir.

İlk erişim `https://SUNUCU:8443` üzerinden kendinden imzalı sertifika ile yapılır. MFA kurulumunu tamamlayın. Genel erişimden önce [TLS, panel adresi ve posta](release.md) ayarlarını doğrulayın. `DEFAULT_URI` ve `MAILER_DSN` için parola yenileme iletisini gerçek bir test alıcısında sınayın.

## Güncelleme ve geri dönüş

Arşiv kullanan sunucularda [arşivle yükseltme](release.md#arşivle-yükseltme-ve-geri-alma) adımlarını izleyin. `install.sh update` yerleştirilmiş kaynakları kullanır. Yeni sürüm indirmez.

Git yöntemi için root tarafından yönetilen ayrı ve temiz bir kaynak kopyası gerekir. Varsayılan yol `/root/panelix` olup dizinin doğrudan içinde `install.sh`, `scripts/` ve `www/` bulunmalıdır. Web yazmalarını ve kuyruk tüketimini durdurun. Sistem ayarlarını ayrıca yedekleyin.

```bash
PANELIX_REPO_DIR=/root/panelix bash /root/panelix/scripts/release/update.sh --run
```

Betik kilit alır, `git pull --ff-only` çalıştırır, dosyaları denetler ve `/var/backups/panelix/update-*` altına doğrulanmış anlık kopya alır. `rsync --delete` kaynakta bulunmayan dosyaları silebilir. Özel dosyaları önceden yedekleyin. Betik yerel ortamı, `var`, `vendor`, panel SQLite dosyalarını ve Nginx sertifika dizini içeriğini eşitleme dışında tutar. `--run` olmadan arka planda çalışır ve `/opt/panelix/logs/update.log` dosyasına yazar. Güncellemeden sonra giriş, şema ve servis durumunu kontrol edin.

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
systemctl status nginx panelix-fpm php8.6-fpm cron panelix-terminal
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
