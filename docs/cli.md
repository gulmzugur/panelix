# Komut satırı

[Panelix belgeleri](readme.md) / [Komutlar ve entegrasyonlar](readme.md#komutlar-ve-entegrasyonlar)

Bir işlemi komut satırından yürütmek için ilgili komutu ve seçeneklerini bulun. Komut adları doğrudan PHP sınıflarına bağlanır.

**Bu sayfada**

- [Optimizasyon](#optimizasyon) · [Komut çalıştırma](#komut-çalıştırma) · [Uygulama komutları](#uygulama-komutları) · [Hesaplar ve siteler](#hesaplar-ve-siteler) · [Panel ve arka plan işleri](#panel-ve-arka-plan-işleri)
- [Veritabanları ve Redis](#veritabanları-ve-redis) · [Yedekleme](#yedekleme) · [Dağıtım ve süreçler](#dağıtım-ve-süreçler) · [Erişim ve güvenlik](#erişim-ve-güvenlik)
- [İzleme ve web sunucusu](#izleme-ve-web-sunucusu)

## Optimizasyon

Aşağıdaki komutlar paneldeki düğmelerle aynı işlemleri yapar. Hesap ve veritabanı kimlikleri UUID biçimindedir.

```bash
panelix server:optimize
panelix disk:optimize
panelix site:optimize --account=HESAP_UUID --domain=example.org
panelix database:optimize --account=HESAP_UUID --domain=example.org --database=VERITABANI_UUID
```

- Sunucu Genel Bakış sayfasında süper yönetici, Panelix’in varsayılan Nginx gzip düzeyini 8’den 5’e indirip PNG, GIF ve JPEG için tekrar sıkıştırmayı kapatabilir. Bu işlem CPU yükünü azaltmayı amaçlar. Metin yanıtlarının boyutu artabilir.
- Disk Kullanımı bölümünde süper yönetici kök dosya sisteminde TRIM çalıştırabilir. Bu işlem boş blokları depolama cihazına bildirir. Desteklemeyen disklerde hata verir. Büyük disklerde düşük trafikli saatleri tercih edin.
- Site özetinde metin sıkıştırmasını açabilirsiniz. Elle düzenlenmiş Nginx dosyası korunur. Site ayarlarından gzip seçimini geri alabilirsiniz.
- Veritabanı satırındaki Optimize Et düğmesi MySQL ve MariaDB için `ANALYZE LOCAL TABLE`, PostgreSQL için `ANALYZE` çalıştırır. Büyük veritabanlarında sorgu yükü oluşturabilir. MongoDB bu işlemi desteklemez.

## Komut çalıştırma

Kurucu /usr/local/bin/panelix bağlantısını oluşturur. Komut açıklamaları, seçenekler ve Panelix işlem mesajları ortak Türkçe ve İngilizce katalogları kullanır. Panel dili seçilmediyse varsayılan Türkçedir. Tek çalıştırma için PANELIX_LOCALE kullanabilirsiniz.

    sudo -u panelix env PANELIX_LOCALE=en panelix user:add --help
    sudo -u panelix env PANELIX_LOCALE=tr panelix list --raw

Komut, seçenek, UUID, durum kodu ve JSON alan adları dilden bağımsızdır. Symfony ortak yardım başlıklarını, sistem araçları kendi günlük ve tanılama çıktılarını üretir.

Sunucuda uygulama komutlarını panel kullanıcısıyla çalıştırın. Kurulum ve cron görevleri `bin/console` girişini kullanır. Aynı konsolu başlatan `bin/panelix` ek olarak `$HOME/.env.custom` okuyabilir.

```bash
cd /opt/panelix/www
sudo -u panelix php bin/console list --raw
sudo -u panelix php bin/console help user:add
sudo -u panelix php bin/console token:list
sudo -u panelix php bin/console doctrine:migrations:status
```

İlk yönetici için [kurulumu](runbook.md), süreli ve kapsamlı anahtarlar için [API örneğini](api.md) izleyin. Parolayı mümkün olduğunda gizli istemden girin. Silme, yükleme, servis ve kuyruk komutları gerçek sistem durumunu değiştirir.

## Uygulama komutları

Seçeneklerin zorunluluğu ve varsayılanları için `php bin/console help KOMUT` kullanın.

Docker konteynerine ortam değişkeni iletmek için `--container-env='MODE=prod,PORT=8080'` kullanın. `--env` Symfony çalışma ortamını seçer. `php bin/console app:list` kayıtlı panel komutlarını seçenekleriyle gösterir.

## Hesaplar ve siteler

Hesap seçen komutlarda `--account` değeri, `account:add` çıktısındaki UUID v4 değeridir. Site oluşturma, SSH ve yedek planı komutları da aynı değeri alır. `account:limits:apply` hesap belirtilmediğinde tüm hesapları işler. Boş veya geçersiz bir UUID girildiğinde işlem durur.

`domain:add` komutları paneldeki hesap durumu, site kotası, alan adı ve kök dizin kontrollerini kullanır. Alt alan adı eklerken `subdomain:add --account=HESAP_UUID --domain=example.org --host=blog.example.org` biçimini kullanabilirsiniz. Komut yeni kaydın UUID’sini gösterir.

`subdomain:delete --account=HESAP_UUID --domain=example.org --subdomain=ALT_ALAN_UUID` yalnızca belirtilen hesaba ve siteye bağlı kaydı siler. `--subdomain` yerine `--host=blog.example.org` da kullanılabilir. `--account` ve silme işlemindeki `--domain` isteğe bağlıdır. Kapsam verilmezse arama sunucu genelinde yapılır.

`auth:enable` kullanıcı adı en fazla 64 karakter olabilir. İki nokta ve kontrol karakterleri kabul edilmez. Bcrypt parolası en fazla 72 bayt olabilir. Komut, Nginx yapılandırması başarıyla yüklendikten sonra veritabanına yazar.

`config:set` için `--value` zorunludur. `--value=0` ve `--value=` geçerli değerlerdir. `config:get` değeri biçimlendirmeden yazdırır. Geçersiz anahtar veya eksik seçenek komutun hata koduyla sonlanmasına yol açar. `update:channel` ve `config:set --key=release_channel` yalnızca `stable` ve `beta` kabul eder.

`user:list` panel kullanıcılarını e-posta sırasına göre listeler ve her satırın sonunda kullanıcı UUID’sini gösterir.

`account:user:list` hem hesabın hem üyenin UUID’sini gösterir. Üye silmek için `account:user:delete --account=HESAP_UUID --member=ÜYE_UUID` kullanın. Hesap sahibi bu komutla silinemez. Hesap silinmeden önce bağlı siteler ve SSH kullanıcıları kaldırılmalıdır.

`backup:plan:list` çıktısındaki plan UUID’si, çalıştırma ve silme komutlarında `--plan` seçeneğine verilir. Plan oluştururken `--account` ve `--domain` birlikte kullanılamaz.

Site oluştururken PHP, Python veya Node.js sürümünü `--runtime-version` ile seçin. Genel `--version` seçeneği konsol sürümünü gösterir.

| Modül | Komut | Seçenekler |
| --- | --- | --- |
| Account | [`account:add`](../www/src/Module/Account/Command/AccountAddCommand.php) | `--name`, `--disk`, `--bandwidth`, `--domains`, `--mailboxes`, `--databases`, `--containers` |
| Account | [`account:delete`](../www/src/Module/Account/Command/AccountDeleteCommand.php) | `--account` |
| Account | [`account:limits:apply`](../www/src/Module/Account/Command/AccountLimitsApplyCommand.php) | `--account` |
| Account | [`account:user:add`](../www/src/Module/Account/Command/AccountUserAddCommand.php) | `--account`, `--email`, `--first`, `--last`, `--password`, `--role` |
| Account | [`account:user:delete`](../www/src/Module/Account/Command/AccountUserDeleteCommand.php) | `--account`, `--member` |
| Account | [`account:user:list`](../www/src/Module/Account/Command/AccountUserListCommand.php) | `--account` |
| Site | [`domain:add:nodejs`](../www/src/Module/Site/Command/DomainAddNodejsCommand.php) | `--domain`, `--root`, `--runtime-version`, `--port`, `--start`, `--password`, `--account` |
| Site | [`domain:add:php`](../www/src/Module/Site/Command/DomainAddPhpCommand.php) | `--domain`, `--root`, `--runtime-version`, `--password`, `--keys`, `--account` |
| Site | [`domain:add:python`](../www/src/Module/Site/Command/DomainAddPythonCommand.php) | `--domain`, `--root`, `--runtime-version`, `--port`, `--start`, `--password`, `--account` |
| Site | [`domain:add:reverse-proxy`](../www/src/Module/Site/Command/DomainAddReverseProxyCommand.php) | `--domain`, `--upstream`, `--password`, `--account` |
| Site | [`domain:add:static`](../www/src/Module/Site/Command/DomainAddStaticCommand.php) | `--domain`, `--root`, `--password`, `--keys`, `--account` |
| Site | [`domain:delete`](../www/src/Module/Site/Command/DomainDeleteCommand.php) | `--domain`, `--account` |
| Site | [`subdomain:add`](../www/src/Module/Site/Command/SubdomainAddCommand.php) | `--account`, `--domain`, `--host`, `--type`, `--root`, `--url`, `--upstream` |
| Site | [`subdomain:delete`](../www/src/Module/Site/Command/SubdomainDeleteCommand.php) | `--account`, `--domain`, `--subdomain`, `--host` |

## Panel ve arka plan işleri

| Modül | Komut | Seçenekler |
| --- | --- | --- |
| Panel | [`app:list`](../www/src/Module/Panel/Command/ListCommand.php) | — |
| Panel | [`auth:disable`](../www/src/Module/Panel/Command/PanelixDisableBasicAuthCommand.php) | `--domain` |
| Panel | [`auth:enable`](../www/src/Module/Panel/Command/PanelixEnableBasicAuthCommand.php) | `--domain`, `--user`, `--password` |
| Panel | [`config:get`](../www/src/Module/Panel/Command/ConfigGetCommand.php) | `--key` |
| Panel | [`config:set`](../www/src/Module/Panel/Command/ConfigSetCommand.php) | `--key`, `--value` |
| Operation | [`operation:work`](../www/src/Module/Operation/Command/WorkCommand.php) | `--once`, `--idle`, `--sleep` |
| FileManager | [`permission:reset`](../www/src/Module/FileManager/Command/ResetCommand.php) | — |
| Panel | [`service:restart`](../www/src/Module/Panel/Command/ServiceRestartCommand.php) | `--service` |
| Panel | [`session:cleanup`](../www/src/Module/Panel/Command/AppCleanupSessionsCommand.php) | `--age` |
| Panel | [`test`](../www/src/Module/Panel/Command/TestCommand.php) | — |
| Panel | [`token:add`](../www/src/Module/Panel/Command/ApiTokenAddCommand.php) | `--email`, `--description`, `--days`, `--scopes` |
| Panel | [`token:list`](../www/src/Module/Panel/Command/ApiTokenListCommand.php) | — |
| Panel | [`token:revoke`](../www/src/Module/Panel/Command/ApiTokenRevokeCommand.php) | `--token` |
| Panel | [`update:channel`](../www/src/Module/Panel/Command/UpdateChannelCommand.php) | `--channel` |
| Panel | [`user:add`](../www/src/Module/Panel/Command/UserAddCommand.php) | `--email`, `--first`, `--last`, `--password`, `--role` |
| Panel | [`user:delete`](../www/src/Module/Panel/Command/UserDeleteCommand.php) | `--email` |
| Panel | [`user:list`](../www/src/Module/Panel/Command/UserListCommand.php) | — |
| Panel | [`user:mfa:disable`](../www/src/Module/Panel/Command/UserDisableMfaCommand.php) | `--email` |
| Panel | [`user:password:reset`](../www/src/Module/Panel/Command/UserResetPasswordCommand.php) | `--email`, `--password` |

## Veritabanları ve Redis

`redis:flush` seçilen veritabanındaki tüm anahtarları kalıcı olarak siler. `--db` ile 0–15 arasında bir dizin ve `--confirm=evet` ile açık onay gerekir. Aynı dizini kullanan tüm siteler etkilenir. Temizleme, anahtar sayımı ve bağlantı testi için PHP Redis uzantısı gerekir. Seçilen veritabanı doğrulanamazsa işlem durur.

`redis:config:set` yalnızca maxmemory, maxmemory-policy, appendonly, save, timeout ve tcp-keepalive ayarlarını çalışma anında değiştirir.

Site işlemlerinde `--account` hesap UUID’sini, `--domain` alan adını alır. `database:add` oluşturduğu veritabanının UUID’sini yazdırır. İsteğe bağlı `--type` ile mysql (varsayılan), postgresql veya mongodb seçilebilir. Uyumlu etkin sunuculardan varsayılan olarak işaretlenene öncelik verilir. Silme, yedekleme, içe ve dışa aktarma komutlarına bu değeri `--database` ile verin. `database:backup` için `--file` isteğe bağlıdır. SQL aktarımı MySQL, MariaDB ve PostgreSQL sunucularında kullanılabilir.

| Modül | Komut | Seçenekler |
| --- | --- | --- |
| Database | [`database:add`](../www/src/Module/Database/Command/DatabaseAddCommand.php) | `--account`, `--domain`, `--name`, `--type`, `--user`, `--password` |
| Database | [`database:backup`](../www/src/Module/Database/Command/DatabaseBackupCommand.php) | `--account`, `--domain`, `--database`, `--file` |
| Database | [`database:credentials`](../www/src/Module/Database/Command/DatabaseShowMasterCredentialsCommand.php) | — |
| Database | [`database:delete`](../www/src/Module/Database/Command/DatabaseDeleteCommand.php) | `--account`, `--domain`, `--database` |
| Database | [`database:export`](../www/src/Module/Database/Command/DatabaseExportCommand.php) | `--account`, `--domain`, `--database`, `--file` |
| Database | [`database:import`](../www/src/Module/Database/Command/DatabaseImportCommand.php) | `--account`, `--domain`, `--database`, `--file` |
| Database | [`database:phpmyadmin:install`](../www/src/Module/Database/Command/DatabaseToolsInstallPhpMyAdminCommand.php) | — |
| Redis | [`redis:config:set`](../www/src/Module/Redis/Command/RedisConfigSetCommand.php) | `--name`, `--value` |
| Redis | [`redis:flush`](../www/src/Module/Redis/Command/RedisFlushCommand.php) | `--db`, `--confirm` |
| Redis | [`redis:info`](../www/src/Module/Redis/Command/RedisInfoCommand.php) | `--section`, `--json` |

## Yedekleme

`backup:create` seçenek verilmediğinde tüm siteleri yedekler. `--account` ile hesap UUID’sini vererek kapsamı o hesabın siteleriyle sınırlayabilirsiniz. `--domain` tek site seçer. Her iki seçeneği birlikte kullandığınızda site belirtilen hesaba bağlı olmalıdır.

`backup:plan:add` ile SFTP hedefi oluştururken mutlak bir dizin yolu verin. Port belirtilmezse `22` kullanılır. S3 için HTTPS adresi gereklidir. Ortak hedefi panelde düzenlediğinizde değişiklik o hedefe bağlı tüm planlara uygulanır.

Yeni arşivler `<alan-adı>_<hesap-uuid>_<site-uuid>_YYYY-MM-DD_HH-MM-SS.tar.gz` biçiminde adlandırılır. Yerel disk, SFTP ve S3 için saklama sınırı aynı alan adı, hesap ve siteye ait arşivlere uygulanır. Sınır `0` ise otomatik silme yapılmaz. Google Drive’da plan UUID’si de kapsama dahildir.

Eski ad biçimindeki arşivler sunucu düzeyinde listelenir. Site listesinde gösterilmez ve otomatik olarak silinmez. Hesap veya alan adı değiştiğinde önceki kapsamdaki yedekler de korunur.

`backup:restore` için `--domain` ve `--file` zorunludur. `--account` verilirse aynı sahiplik kontrolü uygulanır. Geri yükleme sırasında arşivdeki site, hesap ve veritabanı UUID’leri kontrol edilir. UUID bilgilerini içermeyen eski arşivler geri yüklenemez.

| Modül | Komut | Seçenekler |
| --- | --- | --- |
| Backup | [`backup:create`](../www/src/Module/Backup/Command/BackupCreateCommand.php) | `--account`, `--domain` |
| Backup | [`backup:key:init`](../www/src/Module/Backup/Command/BackupDestinationInitKeyCommand.php) | — |
| Backup | [`backup:plan:add`](../www/src/Module/Backup/Command/BackupPlanAddCommand.php) | `--name`, `--enabled`, `--minute`, `--hour`, `--day`, `--month`, `--weekday`, `--destination`, `--local`, `--remote`, `--domain`, `--account`, `--host`, `--port`, `--user`, `--path`, `--endpoint`, `--bucket`, `--region`, `--key-id`, `--secret`, `--prefix` |
| Backup | [`backup:plan:delete`](../www/src/Module/Backup/Command/BackupPlanDeleteCommand.php) | `--plan` |
| Backup | [`backup:plan:list`](../www/src/Module/Backup/Command/BackupPlanListCommand.php) | — |
| Backup | [`backup:plan:run`](../www/src/Module/Backup/Command/BackupPlanRunCommand.php) | `--plan` |
| Backup | [`backup:plans:run`](../www/src/Module/Backup/Command/BackupPlansRunCommand.php) | — |
| Backup | [`backup:restore`](../www/src/Module/Backup/Command/BackupRestoreCommand.php) | `--account`, `--file`, `--domain` |

## Dağıtım ve süreçler

Cron komutlarında `--account` hesap UUID’sini, `--domain` ise o hesaba bağlı alan adını alır. `cron:add` oluşturulan görevin UUID’sini yazdırır. Silmek için aynı hesap ve alan adıyla `cron:delete` komutuna `--job` üzerinden bu UUID’yi verin. Eski `--id` seçeneği kaldırıldı.

Supervisor komutlarında `--account` hesap UUID’sini, `--domain` bu hesaba ait siteyi belirtir. `supervisor:add` çıktısındaki süreç UUID’sini `supervisor:restart` ve `supervisor:delete` komutlarında `--process` ile verin.

| Modül | Komut | Seçenekler |
| --- | --- | --- |
| CronJob | [`cron:add`](../www/src/Module/CronJob/Command/CronJobAddCommand.php) | `--account`, `--domain`, `--minute`, `--hour`, `--day`, `--month`, `--weekday`, `--command` |
| CronJob | [`cron:delete`](../www/src/Module/CronJob/Command/CronJobDeleteCommand.php) | `--account`, `--domain`, `--job` |
| Deploy | [`deploy:run`](../www/src/Module/Deploy/Command/DeployRunCommand.php) | `--domain`, `--account`, `--commit`, `--release` |
| Docker | [`docker:compose:deploy`](../www/src/Module/Docker/Command/DeployCommand.php) | `--name`, `--action` |
| Docker | [`docker:container:create`](../www/src/Module/Docker/Command/CreateCommand.php) | `--name`, `--image`, `--ports`, `--volumes`, `--container-env`, `--restart`, `--command`, `--domain=<site-uuid>` |
| Docker | [`docker:container:delete`](../www/src/Module/Docker/Command/DeleteCommand.php) | `--name` |
| Supervisor | [`supervisor:add`](../www/src/Module/Supervisor/Command/SupervisorProcessAddCommand.php) | `--account`, `--domain`, `--name`, `--command`, `--dir`, `--procs` |
| Supervisor | [`supervisor:delete`](../www/src/Module/Supervisor/Command/SupervisorProcessDeleteCommand.php) | `--account`, `--domain`, `--process` |
| Supervisor | [`supervisor:restart`](../www/src/Module/Supervisor/Command/SupervisorProcessRestartCommand.php) | `--account`, `--domain`, `--process` |

## Erişim ve güvenlik

| Modül | Komut | Seçenekler |
| --- | --- | --- |
| Fail2ban | [`fail2ban:ban`](../www/src/Module/Fail2ban/Command/BanCommand.php) | `--jail`, `--ip` |
| Fail2ban | [`fail2ban:status`](../www/src/Module/Fail2ban/Command/StatusCommand.php) | `--jail` |
| Fail2ban | [`fail2ban:unban`](../www/src/Module/Fail2ban/Command/UnbanCommand.php) | `--jail`, `--ip` |
| Ftp | [`ftp:add`](../www/src/Module/Ftp/Command/FtpUserAddCommand.php) | `--domain`, `--user`, `--password`, `--directory` |
| Ftp | [`ftp:delete`](../www/src/Module/Ftp/Command/FtpUserDeleteCommand.php) | `--user` |
| Ssh | [`ssh:add`](../www/src/Module/Ssh/Command/SshUserAddCommand.php) | `--account`, `--user`, `--keys`, `--password` |
| Ssh | [`ssh:delete`](../www/src/Module/Ssh/Command/SshUserDeleteCommand.php) | `--user` |
| Ssl | [`ssl:install`](../www/src/Module/Ssl/Command/InstallCommand.php) | `--domain`, `--cert`, `--key` |
| Ssl | [`ssl:issue`](../www/src/Module/Ssl/Command/IssueCommand.php) | `--domain`, `--domains`, `--dry-run` |
| Ssl | [`ssl:renew`](../www/src/Module/Ssl/Command/RenewCommand.php) | — |

## İzleme ve web sunucusu

`template:add` ve `template:import` şablon UUID’lerini gösterir. `template:list` ile kayıtları listeleyin. `template:view` ve `template:delete` komutlarında `--uuid` veya `--name` seçeneklerinden birini kullanın. Bir sitenin kullandığı şablonu silmeden önce siteye başka bir şablon atayın.

Özel Nginx şablonları site koruma kurallarını eklemek için `{{settings}}` alanını içermelidir. `template:import` dizindeki okunabilir `.conf` dosyalarını topluca işler. Geçersiz dosya veya yinelenen ad varsa hiçbir kayıt eklemez. Aynı adla kayıtlı bir şablon, sonraki yapılandırma üretiminde dosya sistemindeki varsayılan şablondan önce kullanılır.

| Modül | Komut | Seçenekler |
| --- | --- | --- |
| Cloudflare | [`cloudflare:ips:update`](../www/src/Module/Cloudflare/Command/UpdateCommand.php) | `--file` |
| Monitoring | [`monitoring:data:clean`](../www/src/Module/Monitoring/Command/MonitoringDataCleanCommand.php) | — |
| Monitoring | [`monitoring:data:collect`](../www/src/Module/Monitoring/Command/MonitoringDataCollectCommand.php) | — |
| Monitoring | [`monitoring:sites:collect`](../www/src/Module/Monitoring/Command/SiteCheckCommand.php) | — |
| Monitoring | [`monitoring:speedtest`](../www/src/Module/Monitoring/Command/MonitoringSpeedTestCommand.php) | — |
| WebServer | [`template:add`](../www/src/Module/WebServer/Command/Template/AddCommand.php) | `--name`, `--type`, `--template` |
| WebServer | [`template:delete`](../www/src/Module/WebServer/Command/Template/DeleteCommand.php) | `--name` veya `--uuid` |
| WebServer | [`template:import`](../www/src/Module/WebServer/Command/Template/ImportCommand.php) | `--directory` |
| WebServer | [`template:list`](../www/src/Module/WebServer/Command/Template/ListCommand.php) | — |
| WebServer | [`template:view`](../www/src/Module/WebServer/Command/Template/ViewCommand.php) | `--name` veya `--uuid` |
| WebServer | [`waf:config:write`](../www/src/Module/WebServer/Command/WafCommand.php) | — |
