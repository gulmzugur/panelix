# Panelix ve sistem gereksinimleri

[Panelix belgeleri](readme.md) / [Başlangıç](readme.md#başlangıç)

## Panelix ne yapar?

Panelix, Ubuntu, Debian ve AlmaLinux sunucularında hesapları, siteleri ve sunucu servislerini yöneten bir Symfony uygulamasıdır. Panelin kendi verileri SQLite üzerinde tutulur. Siteler için veritabanı sunucuları ve çalışma ortamları ayrıca yapılandırılır.

## İlk adımlar

- **Sunucu kuracaklar** hazır [dağıtım paketini](release.md) kullanarak [kurulum adımlarını](runbook.md#temiz-kurulum) izleyebilir. Kurucu sistem paketlerini, Nginx, PHP-FPM, sudoers, cron ve UFW ayarlarını değiştirir.
- **Geliştiriciler** [yerel doğrulama](development.md) için `www/` dizininden başlayabilir.
- **Entegrasyonlar** için [API kılavuzu](api.md) ve [OpenAPI sözleşmesi](openapi.yml) kullanılabilir.

## Gereksinimler

| Bileşen | Gereksinim |
| --- | --- |
| Sistem | Ubuntu 22.04, 24.04 ve 26.04, Debian 11, 12 ve 13 veya AlmaLinux 8, 9 ve 10 ve root erişimi |
| Disk | Kök dosya sisteminde en az 12.000.000 KiB boş alan |
| Ağ | Kurulum sırasında boş 80, 443 ve 8443 TCP portları |
| Uygulama | Dağıtıma göre PHP-FPM 8.2–8.6, Symfony 7.4 ve Doctrine ORM 2. Composer için en düşük PHP sürümü 8.2. |

İlk bağlantı için `https://SUNUCU:8443` adresini kullanın. Genel erişimi açmadan önce TLS, parola kurtarma, erişim sınırları ve yedekten dönüşü sınayın.

## Depo düzeni

| Yol | İçerik |
| --- | --- |
| `install.sh` | Temiz kurulum ve mevcut dosyalardan güncelleme |
| `www/` | Symfony uygulaması, CLI, Twig, tarayıcı varlıkları, migration ve testler |
| `data/nginx/templates/` | PHP, statik, Node.js, Python, Go ve ters vekil site şablonları |
| `services/` | Sistem servislerinin [yapılandırma şablonları](services.md) |
| `scripts/` | Paketleme, doğrulama, güncelleme, yedek, terminal ve servis yardımcıları |
| `docs/` | Teknik ve operasyonel belgeler |

Depo kökü uygulamanın kaynak köküdür. Paket açıldığında kurulum kökü `/opt/panelix`, web kökü yalnızca `/opt/panelix/www/public` olur.
