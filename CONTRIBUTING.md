# Panelix’e katkı

Hata düzeltmeleri, yeni özellikler, çeviriler ve belge iyileştirmeleri için GitHub üzerinden pull request açabilirsiniz.

## Hata bildirme ve öneriler

Önce açık ve kapalı issue’larda benzer bir kayıt arayın. Yeni bir hata bildiriminde Panelix sürümünü, işletim sistemini, ilgili PHP sürümünü, tekrarlama adımlarını, beklenen ve gerçekleşen sonucu paylaşın. Güvenlik açıkları için [özel bildirim yolunu](SECURITY.md) kullanın.

Yeni bir özellik önerirken çözmek istediğiniz sorunu ve örnek kullanım akışını anlatın. Birden çok modülü etkileyen değişiklikleri uygulamadan önce bir issue üzerinden tartışabilirsiniz.

## Geliştirme ortamı

1. GitHub’da Panelix deposunun bir kopyasını oluşturun (fork). Kendi kopyanızı klonlayın ve değişiklik için bir dal açın.
2. PHP 8.2 veya üzeri ve Composer ile [birim testlerini](docs/testing.md) hazırlayın. Şema ve Symfony işlemleri için [yerel geliştirme kılavuzunu](docs/development.md) izleyin.
3. İlgili kodu `www/src/Module/` altında, ortak bileşenleri `www/src/Shared/` içinde bulabilirsiniz. Arayüz dosyaları `www/templates/` ve `www/public/assets/` altındadır.

## Değişikliği doğrulama

Bağımlılıkları kurduktan sonra `www/` dizininden çalıştırın.

```bash
php vendor/bin/simple-phpunit
```

| Değişiklik | Ek kontrol |
| --- | --- |
| HTTP API veya webhook | `docs/openapi.yml` dosyasını güncelleyin. `php bin/console debug:router --format=json` çıktısıyla karşılaştırın. |
| Arayüz | `php bin/console lint:twig templates` ve [manuel kabul adımlarını](docs/testing.md#manuel-kabul) uygulayın. |
| Veritabanı | [Şema geçişlerini](docs/migrations.md) geçici SQLite dosyasında sınayın. |
| Kurulum veya servisler | Depo kökünde `bash scripts/release/check.sh .` çalıştırın. Servis işlemlerini ayrı bir Ubuntu sunucusunda deneyin. |

## Pull request

Dalınızı kendi GitHub deponuza gönderin ve Panelix’in varsayılan dalına pull request açın. Değişikliğin amacını, varsa ilgili issue’yu ve çalıştırdığınız kontrolleri belirtin. Hata düzeltmelerinde sorunu tekrar üreten bir test ekleyin. Kullanıcıya yansıyan değişiklikleri ilgili kılavuza ve [Yayımlanmamış değişiklikler](CHANGELOG.md#yayımlanmamış-değişiklikler) bölümüne ekleyin.

Göndermeden önce `git diff --cached` ile içeriği inceleyin. Ortam dosyalarını, özel anahtarları, gerçek müşteri verilerini ve çalışma günlüklerini paylaşmayın.

Panelix’e gönderilen katkılar projenin [MIT lisansı](LICENSE) kapsamında paylaşılır. Üçüncü taraf bir bileşen eklerken kaynağını ve lisansını belirtin.
