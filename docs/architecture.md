# Uygulama mimarisi

[Panelix belgeleri](readme.md) / [Geliştirme ve test](readme.md#geliştirme-ve-test)

## HTTP isteği

Nginx panel isteğini `www/public/index.php` girişine ve panel PHP-FPM havuzuna iletir. `www/src/Kernel.php` UTC kullanır, `config/packages/*.yaml` ve `config/services.yaml` dosyalarını yükler. Modül özniteliklerinden gelen rotalarla `config/routes.yaml` birlikte kullanılır. Yalnız YAML dosyasını taramak API rotalarını dışarıda bırakır.

`www/src/Module/` iş alanlarını, `www/src/Shared/` ortak kimlik, sistem komutları, veri erişimi, menü, Twig, olay dinleyicileri ve konsol altyapısını içerir. Web controller'ları Twig sayfaları, yönlendirmeler veya JSON üretir. `Controller/Api` altındaki uçlar [API anahtarıyla](api.md) çağrılır.

## Yazma ve arka plan işleri

Doctrine panel durumunu SQLite'a yazar. Linux kullanıcısı açmak, vhost üretmek, servis başlatmak ve depo indirmek ayrıca işletim sistemini değiştirir. Bir veritabanı işleminin geri alınması bu değişiklikleri geri almaz. Hata halinde hem kaydı hem gerçek servis durumunu inceleyin.

`bin/console` Symfony komutlarını çalıştırır. `Module/Operation` kuyruk işlemlerini barındırır. Cron her dakika `flock` ile `operation:work --idle` çağırır. `--idle` kuyruğu boşaltıp çıkar. `--once` en fazla bir iş çalıştırır. Her deneme iki dakika geçerli bir çalışma anahtarı alır. İşleyici bu süreyi adımlar arasında uzatır. Süre dolduğunda başka bir çalışan mevcut denemeyi kapatabilir ve kalan deneme hakkına göre işi tekrar kuyruğa alabilir. Kayıtlı işleyiciler `PlanRun` ve `PackageInstall` sınıflarıdır. Bazı HTTP işlemleri doğrudan servis çağırır. Örneğin FTP ve SSH API'leri kullanıcı oluşturmayı aynı istek içinde yürütür.

## Sunucu sınırları

- Panel ve barındırılan sitelerin Nginx şablonları ayrıdır. [Servis dosyaları](services.md) panelin başlangıç ayarlarını, `data/nginx/templates/` site sanal sunucularını tanımlar.
- Web terminalinde Nginx WebSocket bağlantısını `scripts/terminal/server.php` sürecine iletir. `ticket.php` bileti tüketir, `worker.php` kabuk işlemini yürütür.
- Uygulama sürümü, SQLite şeması, site dosyaları ve sistem servisleri ayrı yaşam döngülerine sahiptir. [Geri dönüşte](release.md) uygulama ve veritabanını uyumlu sürümlerden geri alın.
