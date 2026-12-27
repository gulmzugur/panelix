# Şema değişiklikleri

[Panelix belgeleri](readme.md) / [Geliştirme ve test](readme.md#geliştirme-ve-test)

## Sürüm sırası

Doctrine yeni sınıfları UTC zamanına göre `VersionYYYYMMDDHHMMSS` biçiminde adlandırır. Örneğin `Version20261225120100.php` dosyasındaki sınıfın adı `Version20261225120100` olur. Geçişin amacını `getDescription()` içinde belirtin. Açıklamaları `php bin/console doctrine:migrations:list` ile görebilirsiniz.

İlk kurulumda `DoctrineMigrations` ad alanındaki sınıflar aşağıdaki sırayla çalışır. Her adım kendi tablolarını sütunları, indeksleri ve yabancı anahtarlarıyla oluşturur. [Veri modeli](database.md) tablo dökümünü içerir.

| Sürüm | Kapsam |
| --- | --- |
| `Version20261225120100` | Panel kullanıcıları, erişim kodları ve hesaplar |
| `Version20261225120200` | İşlem kuyruğu, denetim kayıtları ve bildirimler |
| `Version20261225120300` | Siteler, sertifikalar ve erişim kuralları |
| `Version20261225120400` | Çalışma ortamları ve uygulama ayarları |
| `Version20261225120500` | Kaynak depoları, dağıtımlar ve zamanlanmış görevler |
| `Version20261225120600` | Veritabanları, Redis profilleri ve yedekleme |
| `Version20261225120700` | Ağ, güvenlik duvarı ve posta hizmetleri |
| `Version20261225120800` | Sunucu ve site ölçümleri |
| `Version20261225120900` | Sağlık kontrolleri ve güvenlik taramaları |
| `Version20261225121000` | Olaylar, entegrasyonlar ve düzeltme işlemleri |

## Ana migration dosyalarını düzenleme

Proje beta öncesi aşamada. Aksi belirtilene kadar şema değişikliklerini tablonun tanımlandığı ana migration dosyasına işleyin. Yeni tabloları bağımlılıklarına göre ilgili gruba ekleyin. Ayrı bir düzeltme migration’ı oluşturmayın.

1. İlgili `createTables()` metodundaki sütunları, indeksleri ve ilişkileri Doctrine eşlemeleriyle birlikte güncelleyin.
2. Sayısal birincil anahtarlı tablolarda `id` alanından hemen sonra `uuid` sütununu tanımlayın ve benzersiz indeks ekleyin. `InitialSchemaMigration` doğrudan SQL ile eklenen satırlar için UUID tetikleyicisini aynı adımda oluşturur.
3. [Tablo dizinini](database.md#tablo-dizini) ve testleri güncelleyin. Değişiklikleri boş bir SQLite dosyasında sınayın.

Doctrine uygulanmış sürümleri yeniden çalıştırmaz. Önceki geliştirme veritabanını koruyun ve yeni bir dosyada doğrulama yapın. Aşağıdaki geri alma komutu tabloları verileriyle birlikte kaldırır. Komutları yalnızca geçici test veritabanında çalıştırın.

```bash
php bin/console doctrine:migrations:status
php bin/console doctrine:migrations:migrate --dry-run
php bin/console doctrine:migrations:migrate -n
php bin/console doctrine:migrations:migrate first -n
php bin/console doctrine:migrations:migrate -n
php bin/console doctrine:migrations:up-to-date --fail-on-unregistered
php bin/console doctrine:schema:validate
```

## Sonucu doğrulama

`doctrine_migration_versions` uygulanan sürümleri tutar. Bekleyen migration olmaması ORM eşlemesinin eksiksiz olduğunu kanıtlamaz. Üretimde `schema:update --force` kullanmayın. [Yükseltme ve geri dönüş](release.md) adımlarında uygulamayla uyumlu SQLite kopyasını koruyun.
