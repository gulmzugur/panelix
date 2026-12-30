# Modüller ve HTTP rotaları

[Panelix belgeleri](readme.md) / [Geliştirme ve test](readme.md#geliştirme-ve-test)

Bir URL’yi işleyen PHP sınıfını ve yöntemi bulmak için ilgili modülü seçin.

**Bu sayfada**

- [Rota nasıl bulunur?](#rota-nasıl-bulunur) · [Yönlendirmeler](#yönlendirmeler) · [Account](#account) · [Backup](#backup)
- [Cloudflare](#cloudflare) · [CronJob](#cronjob) · [Database](#database) · [Deploy](#deploy)
- [Docker](#docker) · [Fail2ban](#fail2ban) · [FileManager](#filemanager) · [Firewall](#firewall)
- [Ftp](#ftp) · [Mail](#mail) · [Monitoring](#monitoring) · [Operation](#operation)
- [Panel](#panel) · [Redis](#redis) · [Site](#site) · [Ssh](#ssh)
- [Ssl](#ssl) · [Supervisor](#supervisor) · [WebServer](#webserver)

## Rota nasıl bulunur?

`www/config/routes.yaml` web rotalarının öneklerini belirler. `www/config/routes/` altında sunucu işlemleri modüllere ayrılır. `account.yaml` hesap kaynaklarını, `domain.yaml` ise hesaba bağlı siteleri tanımlar.

- Panel rotalarında hesap ve diğer kayıt kimlikleri UUID v4 biçimindedir. Site için alan adı kullanılır.
- Sunucu genelindeki işlemler doğrudan kökten başlar. Örneğin `/redis` sunucu ayarlarını açar.
- `/account/{account}/domain/new/proxy` hesabın altında yeni bir proxy sitesi oluşturma formunu açar.
- `/account/{account}/domain/example.org/files` yalnızca site URL’deki hesaba aitse açılır. Hesap kullanıcısının başka bir hesaba erişimi 403, yetkili olduğu hesapta bulunmayan site 404 döndürür.
- Hesaba göre filtrelenen Docker ve posta görünümleri ile siteye özel Redis profili yönetici yetkisi gerektirir.

Tablolar Symfony test ortamında kayıtlı rotaları gösterir. Bir yolu hızlıca bulmak için tarayıcıda `Ctrl+F` veya `⌘F` kullanın. Bir ekran birkaç modülden veri alabilir. Tablodaki modül isteği karşılayan sınıfı gösterir. HTTP yöntemleri rota eşleşmesini belirtir. Erişim ayrıca [güvenlik politikalarına](security.md) bağlıdır.

[İş akışları](feature.md) · [Komut dizini](cli.md) · [Dış API](api.md)

## Yönlendirmeler

Symfony RedirectController üç GET yolunu geçici olarak yönlendirir. `/` için `/dashboard`, `/mail/server` için `/mail`, `/metrics` için `/monitoring` açılır. `/metrics` bağımsız bir metrik API’si sunmaz.

## Account

Hesap, üye, kota ve tercihler · [Kaynak kodu](../www/src/Module/Account/)

Hesap ve üye yolları UUID v4 kullanır. Üye işlemleri hem hesap hem üye UUID’siyle doğrulanır. Profil ve tercihler oturumdaki kullanıcıya aittir.

Panel yöneticisi kaynak limitlerini hesap bazında kaydeder. Gönderilmeyen alanlar korunur. Boş bırakılarak gönderilen alanın limiti kaldırılır. Hesap ayarları ve kaynak limitleri ayrı CSRF anahtarları kullanır.

| Yöntem | Yol | Controller ve metot |
| --- | --- | --- |
| GET | `/api/accounts` | `AccountApiController::accounts` |
| GET, POST | `/account/new` | `AccountController::new` |
| GET, POST | `/profile` | `ProfileController::index` |
| GET | `/account/{account}` | `AccountController::view` |
| GET | `/account/{account}/activity` | `AccountController::activity` |
| GET, POST | `/account/{account}/delete` | `AccountController::delete` |
| GET | `/account/{account}/limits` | `AccountController::limits` |
| POST | `/account/{account}/limits` | `AccountController::saveLimits` |
| GET, POST | `/account/{account}/settings` | `AccountController::settings` |
| POST | `/account/{account}/user/new` | `MemberController::new` |
| POST | `/account/{account}/user/{member}/edit` | `MemberController::edit` |
| POST | `/account/{account}/user/{member}/reset` | `MemberController::reset` |
| POST | `/account/{account}/user/{member}/enable` | `MemberController::status` |
| POST | `/account/{account}/user/{member}/disable` | `MemberController::status` |
| POST | `/account/{account}/user/{member}/delete` | `MemberController::delete` |
| GET | `/account/{account}/users` | `MemberController::index` |
| GET | `/accounts` | `AccountController::index` |
| POST | `/preferences` | `ProfileController::preferences` |

## Backup

Site arşivleri, geri yükleme, planlar ve hedefler · [Kaynak kodu](../www/src/Module/Backup/)

Site ekranındaki yedekleme işlemleri için panel yöneticisi yetkisi gerekir. Sunucu, URL’deki hesap UUID’si ile alan adını birlikte doğrular. Yeni plan yalnızca bu siteyi kapsar. Geri yükleme ve mevcut planların yönetimi sunucu ekranında kalır.

Formların CSRF anahtarı işlem adresine bağlıdır. Arşiv işlemlerinde dosya adı da anahtarın parçasıdır.

| Yöntem | Yol | Controller ve metot |
| --- | --- | --- |
| POST | `/backups/plan/new` | `BackupController::savePlan` |
| POST | `/backups/plan/{plan}/edit` | `BackupController::savePlan` |
| POST | `/backups/plan/{plan}/delete` | `BackupController::planDelete` |
| POST | `/backups/plan/{plan}/run` | `BackupController::planRun` |
| GET | `/backups/plans` | `BackupController::plans` |
| POST | `/backups/target/new` | `BackupController::target` |
| POST | `/backups/target/{target}/{action}` | `BackupController::target` |
| GET | `/backups` | `BackupController::index` |
| POST | `/backups/create` | `BackupController::create` |
| POST | `/backups/delete` | `BackupController::delete` |
| POST | `/backups/download` | `BackupController::download` |
| POST | `/backups/restore` | `BackupController::restore` |
| POST | `/backups/verify` | `BackupController::verify` |
| GET | `/account/{account}/domain/{domain}/backups` | `BackupController::domainBackups` |
| POST | `/account/{account}/domain/{domain}/backups/plan/new` | `BackupController::savePlan` |
| POST | `/account/{account}/domain/{domain}/backups/create` | `BackupController::create` |
| POST | `/account/{account}/domain/{domain}/backups/delete` | `BackupController::delete` |
| POST | `/account/{account}/domain/{domain}/backups/download` | `BackupController::download` |
| POST | `/account/{account}/domain/{domain}/backups/verify` | `BackupController::verify` |

## Cloudflare

Bölgeler, DNS, analitik ve önbellek · [Kaynak kodu](../www/src/Module/Cloudflare/)

`{zone}` Panelix bölgesinin UUID v4 değeridir. Panel, Cloudflare çağrılarında bu kaydın sağlayıcı kimliğini kullanır. `{record}` bölge içindeki Cloudflare DNS kayıt kimliğidir. Panel bu kimlik için 32 küçük onaltılık karakter kabul eder. Kimlik biçimi farklıysa kayıt listelenir ve işlem düğmeleri gizlenir.

Bölge bağlama formundaki `domain` alanı site UUID’sini taşır. Panel bu sitenin tam alan adını Cloudflare’daki bölgeyle karşılaştırır. Ayarlar yanıtında yerel bölge UUID’si kullanılır. DNS listesi tüm sayfaları içerir. Proxy işlemi yalnızca `proxied` alanını değiştirir.

Analiz ekranı [Cloudflare GraphQL Analytics](https://developers.cloudflare.com/analytics/graphql-api/migration-guides/zone-analytics/) üzerinden saatlik verileri alır. Erişim veya plan kısıtlaması varsa ekran veri alınamadığını belirtir. Tekil ziyaretçi sayısı dönem toplamından alınır.

| Yöntem | Yol | Controller ve metot |
| --- | --- | --- |
| GET | `/cloudflare` | `CloudflareController::index` |
| POST | `/cloudflare/connect` | `CloudflareController::connect` |
| POST | `/cloudflare/disconnect` | `CloudflareController::disconnect` |
| POST | `/cloudflare/zones/link` | `CloudflareController::linkZone` |
| POST | `/cloudflare/{zone}/unlink` | `CloudflareController::unlinkZone` |
| GET | `/cloudflare/{zone}/analytics` | `CloudflareController::analytics` |
| POST | `/cloudflare/{zone}/cache/purge` | `CloudflareController::purgeCache` |
| GET | `/cloudflare/{zone}/dns` | `CloudflareController::dns` |
| POST | `/cloudflare/{zone}/dns/{record}/delete` | `CloudflareController::deleteDnsRecord` |
| POST | `/cloudflare/{zone}/dns/{record}/edit` | `CloudflareController::saveDnsRecord` |
| POST | `/cloudflare/{zone}/dns/new` | `CloudflareController::saveDnsRecord` |
| POST | `/cloudflare/{zone}/dns/{record}/proxy` | `CloudflareController::toggleDnsRecordProxy` |
| GET, POST | `/cloudflare/{zone}/settings` | `CloudflareController::settings` |

## CronJob

Siteye bağlı zamanlanmış görevler ve bildirim adresleri · [Kaynak kodu](../www/src/Module/CronJob/)

| Yöntem | Yol | Controller ve metot |
| --- | --- | --- |
| POST | `/account/{account}/domain/{domain}/cron/{job}/delete` | `CronJobController::delete` |
| GET, POST | `/account/{account}/domain/{domain}/cron/{job}/edit` | `CronJobController::edit` |
| POST | `/account/{account}/domain/{domain}/cron/new` | `CronJobController::new` |
| GET | `/account/{account}/domain/{domain}/cron` | `CronJobController::index` |

## Database

Sunucular, veritabanları, kullanıcılar ve aktarım · [Kaynak kodu](../www/src/Module/Database/)

Bu modülde `{account}`, `{database}` ve `{user}` UUID v4 değerleridir. `{domain}` site adıdır. Kullanıcı işlemleri yalnızca URL’deki siteye ve veritabanına bağlı kayıtları kabul eder. Silme onayı için veritabanının adı girilir.

| Yöntem | Yol | Controller ve metot |
| --- | --- | --- |
| GET | `/account/{account}/databases` | `DatabaseController::index` |
| GET | `/api/databases` | `DatabaseApiController::databases` |
| GET | `/databases` | `DatabaseController::index` |
| POST | `/account/{account}/domain/{domain}/database/{database}/delete` | `DatabaseController::deleteDatabase` |
| GET, POST | `/account/{account}/domain/{domain}/database/new` | `DatabaseController::newDatabase` |
| POST | `/account/{account}/domain/{domain}/database/{database}/user/{user}/delete` | `DatabaseController::deleteDatabaseUser` |
| GET, POST | `/account/{account}/domain/{domain}/database/{database}/user/{user}/edit` | `DatabaseController::editDatabaseUser` |
| GET, POST | `/account/{account}/domain/{domain}/database/{database}/user/new` | `DatabaseController::newDatabaseUser` |
| GET | `/account/{account}/domain/{domain}/databases` | `DatabaseController::databases` |
| GET | `/pma` | `DatabaseController::phpMyAdmin` |
| GET | `/pma/logout` | `DatabaseController::phpMyAdminLogout` |
| POST | `/account/{account}/domain/{domain}/database/{database}/user/{user}/pma` | `DatabaseController::phpMyAdmin` |

## Deploy

Depo ayarları, webhook, dağıtım geçmişi ve günlükleri · [Kaynak kodu](../www/src/Module/Deploy/)

Dağıtım geçmişi en yeni kayıtla başlar. `{deployment}` yalnızca ilgili siteye ait bir dağıtımın UUID’si olabilir. `keep_releases` saklanacak sürüm sayısını belirtir ve varsayılan değeri 5’tir.

Git bağlantılarında `{provider}` yalnızca `github` veya `gitlab` olabilir. Her sağlayıcının bağlantı ve bağlantıyı kaldırma formları ayrı CSRF anahtarları kullanır.

| Yöntem | Yol | Controller ve metot |
| --- | --- | --- |
| GET | `/account/{account}/domain/{domain}/deploy` | `DeployController::index` |
| GET | `/account/{account}/domain/{domain}/deploy/connect` | `DeployController::connect` |
| GET | `/account/{account}/domain/{domain}/deploy/history` | `DeployController::history` |
| GET | `/account/{account}/domain/{domain}/deploy/{deployment}/logs` | `DeployController::logs` |
| GET, POST | `/account/{account}/domain/{domain}/deploy/repository` | `DeployController::repository` |
| POST | `/account/{account}/domain/{domain}/deploy/run` | `DeployController::run` |
| GET, POST | `/git/{provider}/connect` | `GitController::connect` |
| POST | `/git/{provider}/disconnect` | `GitController::disconnect` |
| GET | `/github` | `GitController::github` |
| GET | `/gitlab` | `GitController::gitlab` |
| POST | `/webhook/{provider}/{key}` | `DeployController::webhook` |

## Docker

Konteyner, imaj, ağ, disk ve Compose · [Kaynak kodu](../www/src/Module/Docker/)

Hesap ekranında konteynerin veya Compose projesinin bağlı olduğu sitenin hesabı URL’deki `{account}` UUID’siyle eşleşmelidir. Root ekranında bir siteye bağlı olmayan konteynerler de yönetilebilir. `{container}` ve `{project}` yerel UUID değerleridir. `{image}` Docker tarafından verilen 12 haneli kısa imaj kimliğidir.

Docker motorunun verdiği 64 karakterlik kimlik sunucuda benzersizdir. Durum, günlük ve yönetim işlemleri bu kimliği kullanır. Aynı adla oluşturulan başka bir konteyner eski kayda bağlanmaz. Liste alınamazsa son bilinen durum korunur. Compose projesi silindiğinde yalnızca Panelix tarafından yönetilen proje dosyası kaldırılır.

| Yöntem | Yol | Controller ve metot |
| --- | --- | --- |
| GET | `/api/docker/containers` | `DockerApiController::dockerContainers` |
| GET | `/account/{account}/docker` | `DockerController::index` |
| GET | `/docker` | `DockerController::index` |
| GET | `/docker/compose` | `DockerController::compose` |
| POST | `/account/{account}/docker/compose/{project}/delete` | `DockerController::deleteCompose` |
| POST | `/account/{account}/docker/compose/new` | `DockerController::newCompose` |
| POST | `/account/{account}/docker/compose/{project}/{action}` | `DockerController::composeAction` |
| POST | `/docker/compose/{project}/delete` | `DockerController::deleteCompose` |
| POST | `/docker/compose/new` | `DockerController::newCompose` |
| POST | `/docker/compose/{project}/{action}` | `DockerController::composeAction` |
| POST | `/account/{account}/docker/container/{container}/delete` | `DockerController::deleteContainer` |
| POST | `/account/{account}/docker/container/new` | `DockerController::newContainer` |
| GET | `/account/{account}/docker/container/{container}` | `DockerController::container` |
| GET | `/account/{account}/docker/container/{container}/logs` | `DockerController::containerLogs` |
| POST | `/account/{account}/docker/container/{container}/{action}` | `DockerController::containerAction` |
| POST | `/docker/container/{container}/delete` | `DockerController::deleteContainer` |
| POST | `/docker/container/new` | `DockerController::newContainer` |
| GET | `/docker/container/{container}` | `DockerController::container` |
| GET | `/docker/container/{container}/logs` | `DockerController::containerLogs` |
| POST | `/docker/container/{container}/{action}` | `DockerController::containerAction` |
| POST | `/docker/image/{image}/delete` | `DockerController::deleteImage` |
| POST | `/docker/image/pull` | `DockerController::pullImage` |
| GET | `/docker/images` | `DockerController::images` |
| GET | `/docker/networks` | `DockerController::networks` |
| GET | `/docker/volumes` | `DockerController::volumes` |

## Fail2ban

Jail durumu ve IP engelleri · [Kaynak kodu](../www/src/Module/Fail2ban/)

Yalnızca sunucu yöneticisi erişebilir. `{jail}` sunucudaki Fail2ban yapılandırmasının adıdır.
Panel ve `fail2ban:ban`, `fail2ban:unban` komutları tek bir IPv4 veya IPv6 adresi kabul eder.
İşlem sonucu güvenlik olaylarına kaydedilir. Aynı isteğin tekrarı değişiklik yapılmadığını bildirir.
`fail2ban:status` tüm jail'leri, `--jail=sshd` seçeneği ilgili jail'in ayrıntılarını gösterir.

| Yöntem | Yol | Controller ve metot |
| --- | --- | --- |
| GET | `/fail2ban` | `Fail2banController::index` |
| GET | `/fail2ban/jail/{jail}` | `Fail2banController::jail` |
| POST | `/fail2ban/jail/{jail}/ban` | `Fail2banController::ban` |
| POST | `/fail2ban/jail/{jail}/unban` | `Fail2banController::unban` |

## FileManager

Site dosya işlemleri · [Kaynak kodu](../www/src/Module/FileManager/)

`{account}` hesap UUID’sini, `{domain}` hesaba bağlı alan adını belirtir. Göreli yollar ve `~/` site kullanıcısının ana dizininden başlar. Her POST işlemi kendi URL’sine bağlı CSRF anahtarını kullanır. Düzenleyici kaydederken `content` ve `revision` alanlarını birlikte gönderir. Dosya açıldıktan sonra değiştiyse sunucu 409 döndürür ve düzenleyici metni korur.

İzin modu seçilen öğeye uygulanır. Sahip alanı boş bırakıldığında sahiplik korunur. Klasörün altındaki dosya ve dizinlerin sahipliğini değiştirmek için site kullanıcısını girip ilgili seçeneği işaretleyin.

Dosya işlemlerinin başarılı kayıtları hesap ve site UUID’lerini içerir. Düzenlenen metin olay kaydına eklenmez. JSON uçları geçersiz isteklerde 400, geçersiz işlem parametrelerinde 422 döndürür. Sistem komutlarının çıktıları hata yanıtlarına eklenmez.

| Yöntem | Yol | Controller ve metot |
| --- | --- | --- |
| GET | `/account/{account}/domain/{domain}/files` | `FileManagerController::index` |
| POST | `/account/{account}/domain/{domain}/files/archive` | `FileManagerController::archive` |
| GET | `/account/{account}/domain/{domain}/files/content` | `FileManagerController::content` |
| POST | `/account/{account}/domain/{domain}/files/copy` | `FileManagerController::copy` |
| POST | `/account/{account}/domain/{domain}/files/create` | `FileManagerController::create` |
| POST | `/account/{account}/domain/{domain}/files/delete` | `FileManagerController::delete` |
| GET | `/account/{account}/domain/{domain}/files/download` | `FileManagerController::download` |
| GET, POST | `/account/{account}/domain/{domain}/files/permissions` | `FileManagerController::permissions` |
| POST | `/account/{account}/domain/{domain}/files/rename` | `FileManagerController::rename` |
| POST | `/account/{account}/domain/{domain}/files/save` | `FileManagerController::save` |
| GET | `/account/{account}/domain/{domain}/files/tree` | `FileManagerController::tree` |
| POST | `/account/{account}/domain/{domain}/files/upload` | `FileManagerController::upload` |

## Firewall

Güvenlik duvarı kuralları · [Kaynak kodu](../www/src/Module/Firewall/)

Kurallar sunucu genelinde uygulanır. Panel bağlantıları kuralın UUID v4 değerini kullanır. Kaynak IP veya CIDR zorunludur. 0.0.0.0/0 yalnızca IPv4, ::/0 yalnızca IPv6 trafiğini kapsar. Aynı protokol, kaynak ve port listesi için tek kayıt tutulur. Panelde 20-21 biçiminde yazılan aralık UFW’ye 20:21 olarak iletilir. Tek kuralda en fazla 15 port alanı kullanılabilir. Her aralık iki alan sayılır.

UFW eklemeyi reddederse yeni kayıt pasif kalır. Panel dışından eklenmiş eşdeğer bir kuralı UFW atladığında da panel kaydı etkinleşmez. Kaldırma başarısız olursa etkin kayıt korunur. Port sayacı paneldeki etkin kuralların kapsadığı farklı port numaralarını gösterir.

| Yöntem | Yol | Controller ve metot |
| --- | --- | --- |
| GET | `/firewall` | `FirewallController::index` |
| POST | `/firewall/disable` | `FirewallController::disable` |
| POST | `/firewall/enable` | `FirewallController::enable` |
| POST | `/firewall/rule/new` | `FirewallController::ruleNew` |
| POST | `/firewall/rule/{rule}/delete` | `FirewallController::ruleDelete` |
| POST | `/firewall/rule/{rule}/toggle` | `FirewallController::ruleToggle` |

## Ftp

Site FTP kullanıcıları ve Pure-FTPd · [Kaynak kodu](../www/src/Module/Ftp/)

| Yöntem | Yol | Controller ve metot |
| --- | --- | --- |
| GET | `/api/ftp/users` | `FtpApiController::ftpUsersList` |
| POST | `/api/ftp/users` | `FtpApiController::ftpUsersAdd` |
| DELETE | `/api/ftp/users/{user}` | `FtpApiController::ftpUsersDelete` |
| POST | `/account/{account}/domain/{domain}/user/ftp/{user}/delete` | `FtpController::deleteFtpUser` |
| POST | `/account/{account}/domain/{domain}/user/ftp/{user}/edit` | `FtpController::editFtpUser` |
| POST | `/account/{account}/domain/{domain}/user/ftp/new` | `FtpController::newFtpUser` |

## Mail

Alan adı, kutu, yönlendirme, DNS ve kuyruk · [Kaynak kodu](../www/src/Module/Mail/)

`{mailbox}` ve `{alias}` ilgili posta alanına bağlı kayıtların UUID v4 değerleridir. Kutu ayrıntılarının adresi `/mail/{domain}?tab=details&mailbox={mailbox}` biçimindedir.

[Ortak adres rotaları](../www/config/routes/addresses.yaml) hem sunucu genelindeki `/mail/{domain}` hem de hesaba bağlı `/account/{account}/domain/{domain}/mail` altında kullanılır. Hesap görünümünde site ile hesap eşleşmesi, her iki görünümde ise posta kutusu veya takma adresin alan adına bağlılığı doğrulanır. Posta kutusu şifresi, kotası ve etkinlik durumu `/mailbox/{mailbox}/edit` üzerinden güncellenir. Şifre alanı boş bırakılırsa mevcut şifre korunur.

Yeni posta kutularında ve takma adreslerde @ işaretinden önceki bölüm küçük harfle kaydedilir. Aynı alan adında döngü oluşturan yönlendirmeler reddedilir. Posta kutusu bulunan bir alan adını silmek için önce kutular ayrı ayrı kaldırılmalıdır. Böylece kutu temizliği atlanmaz.

Hesap ekranında yönetici yalnızca o hesaptaki sitelere posta hizmeti ekleyebilir. Askıdaki hesaplara posta alanı, posta kutusu veya takma adres eklenemez. SMTP aktarma ayarları ve toplu kuyruk işlemleri sunucu ekranındadır.

`{message}`, Postfix’in iletiye verdiği kuyruk kimliğidir. Durum işaretleri URL’ye eklenmez. Bir ileti, gönderen veya alıcı adreslerinden biri seçilen posta alanına aitse o alanda görünür. Hesap görünümü hesaptaki tüm siteleri kapsar. Gönderen kapsam dışındaysa yalnızca kapsamdaki alıcılar gösterilir. Kapsam dışında da alıcı varsa hata ayrıntısı gizlenir ve bu görünümden iletinin tamamı silinemez. Silme sırasında güncel kuyruk tekrar kontrol edilir. Root görünümü iletinin tüm alıcılarını kapsar.

Panel ve scripts/mail/helper birlikte güncellenir. Kurulum betiği yardımcı dosyayı /opt/panelix/scripts/mail/helper konumuna yükler. Postfix kuyruğunu okuma, yeniden deneme ve silme işlemleri bu yardımcı üzerinden yürütülür. Posta kutusu temizlenemezse panel kutu kaydını korur.

| Yöntem | Yol | Controller ve metot |
| --- | --- | --- |
| GET | `/account/{account}/mail` | `MailController::index` |
| GET | `/account/{account}/mail/logs` | `MailController::logs` |
| GET | `/account/{account}/mail/mailboxes` | `MailController::mailboxes` |
| GET | `/account/{account}/mail/queue` | `MailController::queue` |
| GET | `/account/{account}/mail/routing` | `MailController::routing` |
| GET | `/account/{account}/mail/setup` | `MailController::index` |
| POST | `/account/{account}/mail/queue/{message}/delete` | `MailController::deleteMessage` |
| GET | `/mail` | `MailController::index` |
| POST | `/mail/domain/{domain}/delete` | `MailController::deleteDomain` |
| POST | `/mail/domain/{domain}/disable` | `MailController::status` |
| POST | `/mail/domain/{domain}/enable` | `MailController::status` |
| POST | `/account/{account}/domain/{domain}/mail/new` | `MailController::newSiteMail` |
| POST | `/mail/domain/new` | `MailController::newDomain` |
| GET | `/mail/logs` | `MailController::logs` |
| GET | `/mail/mailboxes` | `MailController::mailboxes` |
| GET | `/mail/queue` | `MailController::queue` |
| POST | `/mail/queue/retry` | `MailController::retryQueue` |
| POST | `/mail/queue/clear` | `MailController::clearQueue` |
| POST | `/mail/queue/{message}/delete` | `MailController::deleteMessage` |
| POST | `/mail/{domain}/queue/{message}/delete` | `MailController::deleteMessage` |
| POST | `/mail/relay/save` | `MailController::relaySave` |
| GET | `/mail/routing` | `MailController::routing` |
| POST | `/mail/server/reboot` | `MailController::reboot` |
| GET | `/mail/setup` | `MailController::index` |
| GET | `/mail/setup/{domain}/verify/{test}` | `MailSetupController::verify` |
| GET | `/mail/setup/{domain}` | `MailSetupController::domain` |
| GET | `/mail/{domain}` | `MailController::domain` |
| POST | `/account/{account}/domain/{domain}/mail/alias/{alias}/delete` | `AddressController::deleteAlias` |
| POST | `/account/{account}/domain/{domain}/mail/alias/new` | `AddressController::newAlias` |
| POST | `/account/{account}/domain/{domain}/mail/alias/{alias}/toggle` | `AddressController::toggleAlias` |
| POST | `/account/{account}/domain/{domain}/mail/mailbox/{mailbox}/delete` | `AddressController::deleteMailbox` |
| POST | `/account/{account}/domain/{domain}/mail/mailbox/new` | `AddressController::newMailbox` |
| POST | `/account/{account}/domain/{domain}/mail/mailbox/{mailbox}/edit` | `AddressController::editMailbox` |
| POST | `/account/{account}/domain/{domain}/mail/mailbox/{mailbox}/toggle` | `AddressController::toggleMailbox` |
| POST | `/mail/{domain}/alias/{alias}/delete` | `AddressController::deleteAlias` |
| POST | `/mail/{domain}/alias/new` | `AddressController::newAlias` |
| POST | `/mail/{domain}/alias/{alias}/toggle` | `AddressController::toggleAlias` |
| POST | `/mail/{domain}/mailbox/{mailbox}/delete` | `AddressController::deleteMailbox` |
| POST | `/mail/{domain}/mailbox/new` | `AddressController::newMailbox` |
| POST | `/mail/{domain}/mailbox/{mailbox}/edit` | `AddressController::editMailbox` |
| POST | `/mail/{domain}/mailbox/{mailbox}/toggle` | `AddressController::toggleMailbox` |

## Monitoring

Sistem ve site ölçümleri, terminal, günlükler · [Kaynak kodu](../www/src/Module/Monitoring/)

Sunucu ölçümlerinde işlemci, bellek, disk, sistem yükü ve ağ örnekleri aynı zaman damgasını kullanır. Ölçümler tek işlemde kaydedilir. Üç aydan eski sunucu ve site kaynak ölçümleri `monitoring:data:clean` ile kaldırılır.

Site günlükleri ilgili Linux kullanıcısının yetkileriyle okunur. Sembolik bağlantılar kabul edilmez. Panel son 1 MiB içinden en fazla 2.000 satır, canlı takip API’si ise istek başına en fazla 256 KiB okur. Okuma başarısız olursa son konum korunur.

`monitoring:sites:collect` beş dakikada bir yerel HTTP durumunu ve sitenin Nginx erişim günlüğündeki yanıt boyutlarını kaydeder. Trafik hesabı site kullanıcısının okuyabildiği `logs/nginx/access.log` dosyasını kullanır. Okuma konumu `domain_bandwidth` tablosunda saklanır. Günlük değiştiğinde önceki dosya `access.log.1` olarak duruyorsa kalan satırlar da işlenir. Bugün ve dün dışındaki satırlar alınmaz.

Giden trafik Nginx’in `body_bytes_sent` değeridir. Gelen trafik sayacı bu işlemde değişmez. Aylık kota, hesaba bağlı tüm sitelerin gelen ve giden trafik toplamına uygulanır. Site grafiği kendi trafiğini gösterir.

| Yöntem | Yol | Controller ve metot |
| --- | --- | --- |
| GET | `/api/account/{account}/domain/{domain}/logs/{type}/tail` | `MonitoringApiController::tailDomainLog` |
| GET | `/api/logs/system/{log}/tail` | `MonitoringApiController::tailSystemLog` |
| GET | `/api/monitoring/domains` | `MonitoringApiController::monitoringDomains` |
| GET | `/api/monitoring/latest` | `MonitoringApiController::monitoringLatest` |
| GET | `/api/monitoring/processes` | `MonitoringApiController::monitoringProcesses` |
| GET, POST | `/api/monitoring/speedtest` | `MonitoringApiController::monitoringSpeedTest` |
| GET | `/api/services/status` | `MonitoringApiController::servicesStatus` |
| GET | `/api/system/info` | `MonitoringApiController::systemInfo` |
| GET | `/account/{account}/domain/{domain}/bandwidth` | `MonitoringController::bandwidth` |
| GET | `/account/{account}/domain/{domain}/logs/files` | `LogsController::loadLogfilesForService` |
| GET | `/account/{account}/domain/{domain}/logs/content` | `LogsController::logFileContent` |
| GET | `/account/{account}/domain/{domain}/logs` | `LogsController::index` |
| GET | `/account/{account}/domain/{domain}/monitoring` | `MonitoringController::domainMonitoring` |
| GET | `/account/{account}/domain/{domain}/terminal` | `TerminalController::index` |
| GET | `/logs` | `LogsController::systemLogs` |
| GET | `/monitoring` | `MonitoringController::index` |
| GET | `/monitoring/data/{type}` | `MonitoringController::data` |
| GET, POST | `/monitoring/speedtest` | `MonitoringController::speedTest` |
| GET | `/services` | `ServicesController::index` |
| POST | `/services/{service}/reload` | `ServicesController::reload` |
| POST | `/services/{service}/restart` | `ServicesController::restart` |
| POST | `/services/{service}/{operation}` | `ServicesController::switchState` |
| GET | `/terminal` | `TerminalController::index` |

## Operation

Arka plan işleri ve denemeler · [Kaynak kodu](../www/src/Module/Operation/)

İşlem geçmişi panel yöneticilerine açıktır. Liste, sayfa başına 50 kayıt gösterir. Sayfalar arasında durum filtresi korunur. Metin araması ekrandaki kayıtları süzer. İşlem çıktısı ve görev parametreleri liste sorgusuna dahil edilmez. İşlem ayrıntıları ve durum sorguları UUID kullanır. İptal ve yeniden deneme isteklerinde `_csrf_token` ilgili işlem URL’sine bağlıdır. Aynı göreve ait deneme numaraları yeniden denemelerde artmaya devam eder.

Çalışan, iki dakikalık çalışma süresini düzenli olarak yeniler. Süre dolarsa o denemenin ilerleme, çıktı ve sonuç güncellemeleri reddedilir. Kuyruğu tarayan çalışan denemeyi lease hata koduyla kapatır. Otomatik yeniden deneme hakkı varsa iş tekrar kuyruğa döner.

Çıktının son 128 KiB bölümü işlem kaydında saklanır. Otomatik denemeler aynı çıktıya eklenir. Yönetici elle yeniden denediğinde çıktı sıfırlanır ve yeni bir takip kimliği oluşturulur. Önceki denemelerin durumları, hata kodları ve süreleri korunur. İptal ve manuel yeniden deneme kayıtları eylemi yapan yöneticiyi gösterir.

Yedekleme görevi plan UUID’sini, kapsamını ve varsa hesap ile site UUID’lerini kuyruğa alındığı anda kaydeder. Çalışan, işe başlamadan önce bunları güncel planla karşılaştırır. Kapsam değiştiyse planı yeniden başlatın. İptal, henüz başlamamış adımları durdurur. Devam eden arşivleme veya aktarım tamamlanabilir.

| Yöntem | Yol | Controller ve metot |
| --- | --- | --- |
| GET | `/operations` | `OperationsController::index` |
| GET | `/operations/{operation}` | `OperationsController::view` |
| POST | `/operations/{operation}/cancel` | `OperationsController::cancel` |
| POST | `/operations/{operation}/retry` | `OperationsController::retry` |
| GET | `/operations/{operation}/status` | `OperationsController::status` |

## Panel

Kimlik, ayarlar, entegrasyonlar ve ortak ekranlar · [Kaynak kodu](../www/src/Module/Panel/)

| Yöntem | Yol | Controller ve metot |
| --- | --- | --- |
| GET | `/activity` | `ActivityController::activity` |
| POST | `/admin/app/update` | `AppController::runSelfUpdate` |
| GET | `/admin/app/version/check` | `AppController::checkAppVersion` |
| GET | `/analytics` | `InsightsController::analytics` |
| POST | `/announcement/read` | `AppController::announcementRead` |
| POST | `/token/new` | `ApiTokenController::create` |
| POST | `/token/{token}/revoke` | `ApiTokenController::revoke` |
| GET | `/tokens` | `ApiTokenController::index` |
| GET | `/audits` | `ActivityController::audits` |
| POST | `/autologin` | `AppController::autologin` |
| GET | `/backups/targets` | `InsightsController::backupTargets` |
| GET | `/catalog` | `AppsPagesController::catalog` |
| POST | `/catalog/install` | `AppsPagesController::install` |
| GET | `/changes` | `ChangesController::index` |
| GET | `/cron` | `AppsPagesController::cron` |
| GET | `/dashboard` | `DashboardController::index` |
| GET | `/deployments` | `AppsPagesController::deployments` |
| GET, POST | `/forgot` | `RecoveryController::forgot` |
| GET | `/health` | `InsightsController::health` |
| GET, POST | `/integrations` | `IntegrationsController::index` |
| GET | `/security/blocks` | `SecurityPagesController::ipBlocks` |
| POST | `/locale/change` | `RecoveryController::locale` |
| GET, POST | `/login` | `SecurityController::login` |
| POST | `/logout` | `SecurityController::logout` |
| GET, POST | `/mfa/setup` | `SecurityController::mfaSetup` |
| GET | `/notifications` | `NotificationsController::index` |
| POST | `/notifications/read` | `NotificationsController::readAll` |
| GET | `/notifications/unread` | `NotificationsController::unreadCount` |
| POST | `/notifications/{notification}/read` | `NotificationsController::read` |
| GET | `/processes` | `ServerPagesController::processes` |
| GET, POST | `/reset/{token}` | `RecoveryController::reset` |
| GET, POST | `/runtimes` | `ServerPagesController::runtimes` |
| GET | `/search` | `SearchController::index` |
| GET | `/security` | `SecurityPagesController::center` |
| GET | `/server` | `ServerPagesController::overview` |
| GET | `/settings` | `SettingsController::index` |
| POST | `/settings/save` | `SettingsController::save` |
| POST | `/settings/version/check` | `SettingsController::checkVersion` |
| GET | `/supervisors` | `AppsPagesController::supervisors` |
| GET | `/traffics` | `InsightsController::traffics` |
| GET | `/uptime` | `InsightsController::uptime` |
| GET | `/users` | `UsersController::index` |
| POST | `/user/new` | `UsersController::save` |
| POST | `/user/{member}/edit` | `UsersController::save` |

## Redis

Sunucu, veritabanı ve bağlantı profilleri · [Kaynak kodu](../www/src/Module/Redis/)

Profil oluşturma formu `/redis/profile/new` yoluna gönderilir. Kayıtlı bir profil için `{profile}` siteye bağlı profilin UUID’sidir. `{action}` alanı `edit`, `test` veya `delete` değerini alır.

| Yöntem | Yol | Controller ve metot |
| --- | --- | --- |
| GET | `/account/{account}/domain/{domain}/redis` | `RedisController::index` |
| POST | `/account/{account}/domain/{domain}/redis/profile/new` | `RedisController::profile` |
| POST | `/account/{account}/domain/{domain}/redis/profile/{profile}/{action}` | `RedisController::profile` |
| GET | `/redis` | `RedisController::index` |
| GET | `/redis/config` | `RedisController::config` |
| POST | `/redis/config/set` | `RedisController::configSet` |
| POST | `/redis/flush` | `RedisController::flush` |
| POST | `/redis/restart` | `RedisController::restart` |

## Site

Siteler, alt alanlar, çalışma ortamı ve erişim · [Kaynak kodu](../www/src/Module/Site/)

| Yöntem | Yol | Controller ve metot |
| --- | --- | --- |
| GET, POST | `/account/{account}/domain/new` | `NewDomainController::index` |
| GET, POST | `/account/{account}/domain/new/go` | `NewDomainController::index` |
| GET, POST | `/account/{account}/domain/new/nodejs` | `NewDomainController::index` |
| GET, POST | `/account/{account}/domain/new/php` | `NewDomainController::index` |
| GET, POST | `/account/{account}/domain/new/python` | `NewDomainController::index` |
| GET, POST | `/account/{account}/domain/new/proxy` | `NewDomainController::index` |
| GET, POST | `/account/{account}/domain/new/static` | `NewDomainController::index` |
| GET | `/account/{account}/sites` | `DomainController::sites` |
| GET | `/api/domains` | `DomainApiController::domains` |
| GET | `/account/{account}/domain/{domain}` | `DomainController::view` |
| GET | `/account/{account}/domain/{domain}/advanced` | `DomainController::advancedSettings` |
| POST | `/account/{account}/domain/{domain}/advanced/save` | `DomainController::advancedSettingsSave` |
| GET, POST | `/account/{account}/domain/{domain}/delete` | `DomainController::delete` |
| GET, POST | `/account/{account}/domain/{domain}/htaccess` | `DomainController::htaccess` |
| GET, POST | `/account/{account}/domain/{domain}/nginx` | `DomainController::nginxSettings` |
| GET | `/account/{account}/domain/{domain}/php` | `DomainController::php` |
| GET, POST | `/account/{account}/domain/{domain}/php/fpm` | `DomainController::phpFpm` |
| GET, POST | `/account/{account}/domain/{domain}/php/ini` | `DomainController::phpIni` |
| GET, POST | `/account/{account}/domain/{domain}/php/settings` | `DomainController::phpSettings` |
| GET, POST | `/account/{account}/domain/{domain}/settings` | `DomainController::settings` |
| POST | `/account/{account}/domain/{domain}/subdomain/{subdomain}/delete` | `DomainController::deleteSubdomain` |
| POST | `/account/{account}/domain/{domain}/subdomain/new` | `DomainController::newSubdomain` |
| GET | `/account/{account}/domain/{domain}/subdomains` | `DomainController::subdomains` |
| GET, POST | `/account/{account}/domain/{domain}/vhost` | `DomainController::vhost` |
| GET | `/domains` | `DomainController::domains` |
| GET | `/sites` | `DomainController::sites` |

## Ssh

Hesap kullanıcıları ve site SSH anahtarları · [Kaynak kodu](../www/src/Module/Ssh/)

| Yöntem | Yol | Controller ve metot |
| --- | --- | --- |
| GET | `/api/ssh/users` | `SshApiController::sshUsersList` |
| POST | `/api/ssh/users` | `SshApiController::sshUsersAdd` |
| DELETE | `/api/ssh/users/{user}` | `SshApiController::sshUsersDelete` |
| POST | `/account/{account}/domain/{domain}/ssh/key/add` | `SshController::addSshKey` |
| POST | `/account/{account}/domain/{domain}/ssh/key/delete` | `SshController::deleteSshKey` |
| GET | `/account/{account}/domain/{domain}/ssh/keys` | `SshController::sshKeys` |
| POST | `/account/{account}/domain/{domain}/user/ssh/{user}/delete` | `SshController::deleteSshUser` |
| POST | `/account/{account}/domain/{domain}/user/ssh/{user}/edit` | `SshController::editSshUser` |
| POST | `/account/{account}/domain/{domain}/user/ssh/new` | `SshController::newSshUser` |
| GET | `/account/{account}/domain/{domain}/users` | `SshController::users` |

## Ssl

Sertifika alma, kurma ve yenileme · [Kaynak kodu](../www/src/Module/Ssl/)

Etkin sertifikayı domain.active_certificate_id belirler. Panel sertifikaları UUID ile ilgili site kapsamında arar. Otomatik yenileme yalnızca etkin ve yenilemesi açık Let’s Encrypt sertifikalarını kapsar.

Acme, üretim ve deneme hesaplarının anahtarlarını ayrı tutar. İlk kullanımda mevcut açık PEM anahtarını da APP_SECRET ile şifreleyerek saklar. Yedekleri geri yüklerken aynı APP_SECRET gerekir. Deneme sırasında etkin sertifika değişmez.

`{certificate}` siteye bağlı sertifikanın UUID v4 değeridir. Otomatik yenileme ayarı yalnızca etkin Let’s Encrypt sertifikası için değiştirilebilir.

| Yöntem | Yol | Controller ve metot |
| --- | --- | --- |
| POST | `/account/{account}/domain/{domain}/certificate/{certificate}/delete` | `SslController::deleteCertificate` |
| GET, POST | `/account/{account}/domain/{domain}/certificate/import` | `SslController::importCertificate` |
| GET, POST | `/account/{account}/domain/{domain}/certificate/install` | `SslController::installCertificate` |
| POST | `/account/{account}/domain/{domain}/certificate/{certificate}/renewal` | `SslController::renewal` |
| GET | `/account/{account}/domain/{domain}/certificates` | `SslController::certificates` |
| GET, POST | `/account/{account}/domain/{domain}/certificate/issue` | `SslController::newLetsEncryptCertificate` |

## Supervisor

Uygulama ve işçi süreçleri · [Kaynak kodu](../www/src/Module/Supervisor/)

Bir sitede aynı adla tek bir süreç tanımlanabilir. Farklı siteler aynı süreç adını kullanabilir. `{process}` sürecin UUID’sidir.

| Yöntem | Yol | Controller ve metot |
| --- | --- | --- |
| GET | `/account/{account}/domain/{domain}/supervisor` | `SupervisorController::index` |
| POST | `/account/{account}/domain/{domain}/supervisor/{process}/delete` | `SupervisorController::delete` |
| GET, POST | `/account/{account}/domain/{domain}/supervisor/{process}/edit` | `SupervisorController::edit` |
| GET, POST | `/account/{account}/domain/{domain}/supervisor/new` | `SupervisorController::new` |
| POST | `/account/{account}/domain/{domain}/supervisor/{process}/restart` | `SupervisorController::restart` |

## WebServer

Nginx, vhost şablonları ve yapılandırma · [Kaynak kodu](../www/src/Module/WebServer/)

Vhosts, site yapılandırmasını yazar ve Nginx kontrolünden geçirir. Rules, IP ve bot kurallarını site ve kural UUID’siyle sınırlar. Kurallar Nginx yenilendikten sonra veritabanına kaydedilir.

İstek sınırı için her sitenin UUID’sinden ayrı bir Nginx bölgesi oluşturulur. Burst sıfırsa ek istek kotası tanımlanmaz. Özel şablonlarda {{settings}} işaretini server bloğunda ayrı bir satıra yazın.

| Yöntem | Yol | Controller ve metot |
| --- | --- | --- |
| GET | `/account/{account}/domain/{domain}/security` | `ProtectionController::security` |
| POST | `/account/{account}/domain/{domain}/security/blocked/bot/{rule}/delete` | `ProtectionController::change` |
| POST | `/account/{account}/domain/{domain}/security/blocked/bot/new` | `ProtectionController::change` |
| POST | `/account/{account}/domain/{domain}/security/blocked/ip/{rule}/delete` | `ProtectionController::change` |
| POST | `/account/{account}/domain/{domain}/security/blocked/ip/new` | `ProtectionController::change` |
