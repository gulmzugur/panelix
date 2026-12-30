# Birim testleri

[Panelix belgeleri](readme.md) / [Geliştirme ve test](readme.md#geliştirme-ve-test)

PHPUnit, `www/phpunit.xml` üzerinden yalnızca `www/tests/Unit/` altındaki `*Test.php` dosyalarını çalıştırır. Veritabanı bağlantıları, HTTP servisleri ve işletim sistemi komutları için test nesneleri kullanılır.

## Çalıştırma

`www/` dizininde geliştirme bağımlılıklarını kurun. Symfony PHPUnit Bridge ilk çalıştırmada PHPUnit’i indirebilir.

```bash
composer install --no-scripts --no-interaction
php vendor/bin/simple-phpunit
```

Tek bir modülü veya belirli bir testi çalıştırmak için aşağıdaki örnekleri kullanın.

```bash
php vendor/bin/simple-phpunit tests/Unit/Module/Backup
php vendor/bin/simple-phpunit --filter testLostLeaseStopsTheWorker
```

## Yeni test ekleme

- Modül testlerini `tests/Unit/Module/<Modül>/`, ortak bileşenleri `tests/Unit/Shared/` altında düzenleyin.
- Her testin kendi verisini kurun. Başarılı işlemin sonucunu ve hatalı girişte önlenmesi gereken yan etkileri doğrulayın.
- Örneğin yedekleme testlerinde aynı ada sahip farklı siteleri ve hesap değişimini, kuyruk testlerinde ise çalışma yetkisinin kaybını sınayın.
- PHPUnit uyarıları ve riskli testler başarısızlık sayılır. Sıralamaya bağımlılığı araştırmak için `php vendor/bin/simple-phpunit --order-by=random` çalıştırın.

## Manuel kabul

1. Temiz oturumla giriş, MFA, parola kurtarma ve çıkışı kontrol edin. Süresi dolan oturumda tekrar giriş bekleyin.
2. Yönetici ve iki farklı hesapla menü, arama ve doğrudan URL erişimini karşılaştırın. Yetkisiz kayıtta okuma ve yazma denemelerinin reddedildiğini doğrulayın.
3. Dar ve geniş ekranda gezinme, klavye odağı, tema, boş liste, sayfalama ve doğrulama hatalarını gözden geçirin. CDN erişimini kesip yerel betiklerle tekrar deneyin.
4. Site ayarları, Redis profili, yedek hedefi ve bildirim tercihlerini kaydedip yeniden açın. Gizli değerlerin sayfaya geri yazılmadığını kontrol edin.
5. Terminal bağlantısını yenileyin, günlükleri takip edin, kuyruk işinin sonuçlandığını kontrol edin. Panel hata sayfaları ile Nginx 502, 503, 504 yanıtlarını ayrı değerlendirin.
6. Desteklenen bir dağıtımın kurulu olduğu ayrı bir sunucuda yeniden başlatma sonrasında SSH, UFW, Nginx ve panel servislerini kontrol edin. Yönetici hesabıyla giriş yapın.
7. Yetkili test hesaplarıyla DNS, TLS, posta teslimatı ve kullanılan Git bağlantılarını doğrulayın. Uzak yedekten geri yüklemeyi ayrı bir ortamda sınayın.
