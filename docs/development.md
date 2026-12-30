# Yerel geliştirme

[Panelix belgeleri](readme.md) / [Geliştirme ve test](readme.md#geliştirme-ve-test)

## Test ortamını hazırlama

PHP 8.2 veya üstü, Composer ve SQLite desteği gerekir. Sunucuyla uyum için PHP 8.6 kullanabilirsiniz. Aşağıdaki örnek yeni bir çalışma kopyasında, depo kökünden Bash ile başlar. Yerel ortam dosyasına yazmaz.

```bash
cd www
composer install --no-scripts --no-interaction
mkdir -p var
export APP_ENV=test APP_DEBUG=0 MAILER_DSN=null://null
export APP_SECRET="$(php -r 'echo bin2hex(random_bytes(32));')"
export DATABASE_URL="sqlite:///%kernel.project_dir%/var/check-$$.sqlite"
php bin/console doctrine:migrations:migrate -n
php bin/console doctrine:migrations:up-to-date
php bin/console cache:warmup
php bin/console lint:container
php bin/console lint:twig templates
php bin/console debug:router --format=json
php bin/console list --raw
php bin/console list --format=json
php vendor/bin/simple-phpunit
```

## Windows ortamı

Laragon’da PHP sürümünü değiştirdikten sonra terminali ve terminali açan IDE’yi yeniden başlatın. PowerShell içinde aşağıdaki komutlarla etkin PHP yolunu ve Composer uyumluluğunu kontrol edin.

```powershell
Get-Command php -All | Select-Object Source
php -v
php --ini
composer check-platform-reqs
```

PowerShell’de aynı değişkenleri `$env:APP_ENV='test'` biçiminde ayarlayın. Örneğin `$env:DATABASE_URL='sqlite:///%kernel.project_dir%/var/check-'+[guid]::NewGuid()+'.sqlite'` kullanabilirsiniz. Kabuk, systemd ve Nginx işlemlerini desteklenen bir dağıtımın kurulu olduğu ayrı bir sunucuda doğrulayın. Paket üretimini test ortamı değişkenlerini taşımayan ayrı bir kabukta başlatın.

## Panel rotalarında sahiplik

`AccountAccessSubscriber` yetki denetiminden sonra hesap rotalarında `Account $owner`, site rotalarında `Domain $site` parametresini hazırlar. Site sorgusu hesap UUID’sini ve alan adını birlikte doğrular. Controller içinde bu kaydı yeniden sorgulamayın. Alt kaynakları ilgili siteye veya hesaba göre filtreleyin.

Bağlantıları Symfony rota adlarıyla üretin. `{account}` için `$owner->uuid()`, `{domain}` için `$site->getDomainName()` kullanın. Yeni site türleri `config/routes/account.yaml` içindeki `type` değerinden seçilir. Örneğin `proxy` yolu `reverse-proxy` türünü kullanır.

## Değişiklik denetimi

- PHP gereksinimlerini `composer check-platform-reqs` ile doğrulayın. [Birim testlerini](testing.md) çalıştırmak için migration gerekmez.
- `php bin/console debug:router --format=json` çıktısındaki API ve webhook yollarını, HTTP yöntemleriyle birlikte [OpenAPI sözleşmesi](openapi.yml) ve [modül dizini](modules.md) ile karşılaştırın.
- Veri modeli değişikliklerini [ana migration dosyalarına](migrations.md) işleyin. Boş SQLite dosyasında kurulumu ve geri almayı sınayın.
- Depo kökünde `bash scripts/release/check.sh .` zorunlu dosyaları ve Bash sözdizimini denetler.
- `php bin/console doctrine:schema:validate` çıktısını migration durumuyla birlikte yorumlayın. Otomatik şema eşitlemesi uygulamadan önce SQL farkını inceleyin.
