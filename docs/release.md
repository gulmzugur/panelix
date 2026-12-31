# Dağıtım paketi ve geri dönüş

[Panelix belgeleri](readme.md) / [Sunucu yönetimi](readme.md#sunucu-yönetimi)

Yeni bir sürüm hazırlayın, paketi yalıtılmış ortamda sınayın ve yükseltme öncesinde geri dönüş planını oluşturun.

**Bu sayfada**

[Teslim ve kapsam](#teslim-ve-kapsam) · [Paketi yeniden oluşturma](#paketi-yeniden-oluşturma) · [İlk erişim](#ilk-erişim) · [Panel adresi ve uygulama servisleri](#panel-adresi-ve-uygulama-servisleri) · [Arşivle yükseltme ve geri alma](#arşivle-yükseltme-ve-geri-alma) · [Üretim öncesi açık kontroller](#üretim-öncesi-açık-kontroller)

## Teslim ve kapsam

[Beta doğrulama kaydını](beta.md) inceleyin. İlk kurulum şemaları geliştirme sırasında aynı sürüm numaralarıyla düzenlenir. Önceki bir geliştirme veritabanında bu sürümler işaretliyse yalnızca migration çalıştırmak son şemayı kurmaz. [Geliştirme verisini koruma adımlarını](migrations.md) izleyin.

`www/var/release/panelix.tar.gz` temiz kurulum için hazırlanan uygulamayı, kilitli Composer bağımlılıklarını, servis şablonlarını, panel varlıklarını, kurulum betiklerini, `LICENSE` ve `README.md` dosyalarını içerir. Yanındaki `panelix.tar.gz.sha256` dosyası ile arşivin aktarımını doğrulayın. Paket yerel `.env.local` dosyasını, oturumları, çalışma veritabanını, geliştirme testlerini ve yerel çalışma çıktılarını içermez. Arşiv hedefi `/opt/panelix` dizinidir.

[Kurulum kılavuzu](runbook.md) desteklenen Linux sunucusundaki adımları içerir. Temiz kurulumda `install.sh install` sistem paketlerini kurar ve Nginx, servisler ve güvenlik duvarı yapılandırmasını değiştirir. Bu komut mevcut sunucuda güncelleme yapmak için kullanılmaz.

## Paketi yeniden oluşturma

Arşivi üretmek için PHP, Composer ve Python gerekir. `www/` dizininden çalıştırın.

```powershell
python -B -X utf8 ../scripts/release/build.py
```

Betik `www/var/release/` altında arşivi ve SHA-256 özetini üretir. Arşivi boş bir dizine açtıktan sonra `bash panelix/scripts/release/check.sh panelix` ile içeriğini denetleyin. [Temiz kurulumu](runbook.md#temiz-kurulum) desteklenen bir dağıtımın kurulu olduğu ayrı bir sunucuda sınayın.

## İlk erişim

- Yönetici parolasını `bin/console user:add` komutunun gizli isteminde girin. İlk erişimde MFA kurulumunu tamamlayın.
- Kurulum kendinden imzalı bir başlangıç sertifikası üretir. Genel erişimden önce güvenilen TLS sertifikasını, gerçek HTTPS panel adresini içeren `DEFAULT_URI` ve çalışan `MAILER_DSN` değerini yapılandırın. Varsayılan `null://null` posta göndermez. Parola yenileme iletisini kendi test alıcınızda doğrulayın.
- `APP_SECRET` ve `www/.env.local` dosyasının korumalı kopyasını saklayın. Anahtar değişirse kayıtlı Redis parolalarını, Google Drive ve webhook bilgilerini yeniden girmeniz gerekir. Redis profilleri yerel sunucudaki mevcut kullanıcıları ve 0–15 arası veritabanlarını kullanır.
- Ayarlar → Güvenlik ekranında IP listesi başlangıçta kapalıdır. Listede geçerli istemci adresini kapsayan bir adres veya CIDR ağı bulunmalıdır. Bu ayar panelin web isteklerine uygulanır. API ve webhook erişimleri kendi kimlik doğrulamalarını kullanır. Ters proxy kullanılıyorsa etkinleştirmeden önce ekranda görünen istemci adresini doğrulayın.
- Varsayılan oturum boşta kalma süresi 4 saattir. 1 gün ve 7 gün seçenekleri de vardır. Varsayılan giriş sınırı kullanıcı ve IP çifti için dakikada 5 başarısız denemedir. Symfony aynı IP için bunun beş katını uygular. Zamanlanmış temizlik 7 günden eski oturum dosyalarını kaldırır.
- `sudo -u panelix php /opt/panelix/scripts/panel/check.php` ile PHP uzantılarını, ortamı ve veritabanı yolunu denetleyin. `www` içinde `php bin/console doctrine:migrations:up-to-date --env=prod --no-debug` ile şemayı kontrol edin. Yönetici girişi ve kullanılacak dış servisler doğrulandıktan sonra erişimi açın.

## Panel adresi ve uygulama servisleri

- Güncel `install.sh update` betiği Nginx panel şablonuyla birlikte root sahipliğindeki `/usr/local/sbin/panelix-address` aracını ve sudoers kuralını yükler. Ayarlarda panelin tam alan adını ve kullanılmayan HTTPS portunu girin. Nginx yapılandırma sınamasından sonra yeni portu dinler. Kurtarma için 8443 açık kalır. DNS kaydını, TLS sertifikasını ve güvenlik duvarı izinlerini ayrıca yönetin. Yeni adresten giriş ve parola yenileme bağlantısını kontrol edin. Kayıtlı adres yoksa parola yenileme bağlantılarında `DEFAULT_URI` kullanılır.
- Sistem yedeğine `/etc/nginx/panelix-address/active.conf` dosyasını da ekleyin. Geri dönüşte veritabanındaki adresle uyumlu dosyayı yükleyin ve Nginx yapılandırmasını doğrulayın.
- Uygulama siteleri için gerekli dil paketlerini ve Supervisor'ı önceden kurun. [Çalışma ortamı ve bağlantı ayarları](frontend.md#çalışma-ortamları-ve-bağlantılar) kullanılan komutları ve dış hesap gereksinimlerini açıklar.

## Signed stable channel

The panel checks signed manifests at `https://panelix.dev/releases/stable.json` and the latest GitHub release of `gulmzugur/panelix`. It selects the newest verified version and rejects conflicting hashes for the same version. Installation requires a super administrator to approve a newer version and confirm backups. The updater tries `https://panelix.dev/releases/<VERSION>/panelix.tar.gz` and then the matching GitHub release asset. Both must match the signed SHA-256 digest.

### Publishing from the Windows build workstation

1. Set `APP_VERSION` in `www/.env` to the next release. Run the unit tests, build and test the package in an isolated environment. Keep the signing key outside the repository. The publisher key already exists. Back up the secret in an encrypted offline location. Replacing the public key requires a separate trusted distribution step for existing installations.
2. Run these commands in PowerShell from the project root.

```powershell
python scripts/release/build.py
php scripts/release/sign.php sign "$HOME/.panelix/release.key"
php scripts/release/feed.php www/var/release/stable.json
python scripts/release/stage.py ../panelix.dev/public/releases
```

3. Staging is local. Add the OpenAPI document, update the download links, checksum and announcement, and run `node verify.cjs` in the website directory. After release approval, publish `panelix.tar.gz`, `panelix.tar.gz.sha256` and `stable.json` from `www/var/release` as assets of the matching GitHub release, tagged with `v` followed by the exact version. Publish the identical `stable.json` on panelix.dev after the assets are available. Keep the manifest cache short and never upload the private key.
4. Check the public channel from a clean environment using `php scripts/release/feed.php`. Compare the printed version and SHA-256 with the local output. On a staging server, open the panel settings, select the version check, review the target, verify backups and approve the confirmation dialog. Verify the upgraded installation and test recovery before approving the same release in production.

### Update and recovery

The root-owned updater locks the job, fetches the signed metadata again, verifies the selected version and digest, checks the package, then takes a verified application and SQLite snapshot in `/opt/panelix/backups/recovery`. It keeps runtime configuration, secrets, user uploads and database files, refreshes the application code and runs the installer in update mode. Tenant homes are outside the application tree. Store customizations outside managed source, configuration and template directories.

The panel displays the last status after refresh. Inspect `/opt/panelix/update/update.log` as root. A failure after installation starts may require restoring the server snapshot. The panel archive alone cannot recover a full system or customer databases. Preserve the failed installation and logs, stop writers, verify the backup checksum and restore the matching application and database together. Check migrations and NGINX before opening access again.

## Arşivle yükseltme ve geri alma

1. Web yazmalarını ve kuyruk tüketicilerini durdurun. Mevcut servis, cron, sudoers, Nginx ve PHP-FPM ayarlarını ayrıca yedekleyin. Arşivin özetini doğrulayın ve çalışan kurulumun dışında boş bir hazırlık dizinine çıkarın.
2. Hazırlık dizininde `bash panelix/scripts/release/check.sh panelix` ile paket bütünlüğünü denetleyin. Root ile `bash panelix/scripts/release/snapshot.sh` çalıştırın. Betik `/opt/panelix` altındaki mevcut uygulama, ayarlar, servis şablonları ve SQLite veritabanını `/opt/panelix/backups/recovery/update-*` dizinine kopyalar. Bu dizin gizli anahtarlar içerir. `sha256sum -c SHA256SUMS` komutunu kopyanın içinde çalıştırın. Eski yedeklerin saklama süresi ve boş disk alanı operatör tarafından yönetilir.
3. Doğrulanmış sürümü yerleştirirken `www/.env.local`, ortama özel ayarlar, `www/var`, SQLite dosyaları ve panel TLS sertifikalarını koruyun. Eski derlenmiş `.env.local.php` varsa etkin ayarlarla yeniden oluşturun. Güncellenmiş betikle `bash /opt/panelix/install.sh update` çalıştırın. Kurucu bekleyen şema geçişlerini uygular. Etkin kullanıcıları, oturum açmayı ve kullanılan servisleri doğrulamadan yazmaları açmayın.
4. Geri dönüş için arşivi boş bir dizine çıkarın ve `panelix.sqlite3` kopyasını kurtarma dizininin `data` dizinine yerleştirin. `PRAGMA integrity_check`, migration durumu ve kullanıcı kayıtlarını ayrı kopyada kontrol edin. Geçiş sonrası yazmaları uzlaştırın. Önceki uygulama ve veritabanını birlikte etkinleştirin. Eski sistem tanımlarını geri yükleyin ve önbelleği yeniden ısıtın. Sistem paketi değişiklikleri bu arşivle geri alınmaz.

## Üretim öncesi açık kontroller

Sunucu kurulumu, harici servisler ve cihaz kontrolleri için [kabul listesini](testing.md#manuel-kabul) kullanın. Yükseltmeden önce [SQLite şeması ve ORM eşlemelerini](migrations.md#sonucu-doğrulama) yedek kopyada denetleyin.
