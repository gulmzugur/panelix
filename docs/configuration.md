# Ortam ayarları

[Panelix belgeleri](readme.md) / [Sunucu yönetimi](readme.md#sunucu-yönetimi)

## Ayar dosyaları

Kurucu mevcut `www/.env.local` dosyasını korur. İlk kurulumda `panelix` kullanıcısına ait 0600 izinli dosya üretir. Symfony `www/.env` varsayılanlarını ve yerel değerleri okur. Gerçek süreç ortamını ve varsa derlenmiş `.env.local.php` dosyasını da kontrol edin. `bin/panelix` ve `public/index.php` ayrıca `$HOME/.env.custom` dosyasını okur.

## Ortam değişkenleri

| Değişken | Üretimde kullanım |
| --- | --- |
| `APP_ENV`, `APP_DEBUG` | `prod` ve `0` |
| `APP_SECRET` | Kurucunun ürettiği kalıcı sır. Yedeklerde koruyun. |
| `DATABASE_URL` | `sqlite:////opt/panelix/data/panelix.sqlite3` |
| `PANELIX_HOME` | `/opt/panelix`. Vhost şablonları bu dizinin altından okunur. |
| `PANELIX_LOCALE` | Komut satırında geçici dil seçimi. tr ve en desteklenir. Boşsa panel dili kullanılır. |
| `LOCK_DSN` | Symfony kilit deposu. Varsayılan flock. |
| `APP_VERSION` | Paketleyicinin `www/.env` içinden aldığı uygulama sürümü |
| `DEFAULT_URI` | Konsoldan bağlantı üretimi ve parola kurtarma için gerçek HTTPS adresi |
| `MAILER_DSN` | `null://null` ile posta gönderilmez. Etkin taşıyıcıyı test edin. |
| `TERMINAL_ALLOWED_ORIGINS` | Terminal servisi için virgülle ayrılan izinli sunucu adları. `/etc/default/panelix-terminal` içinde ayarlayın. |
| `TERMINAL_WS_URL` | Boşsa aynı origin altında `/terminal-ws` kullanılır. |

## Ortamı doğrulama

`scripts/panel/check.php` üretim modu, sır, SQLite yolu ve `pdo_sqlite`, `intl`, `mbstring`, `curl`, `dom`, `sodium`, `redis` uzantılarını denetler. HTTPS adresi veya posta eksikliği uyarı üretir. Kurulumun tamamlanması parola kurtarmanın çalıştığını göstermez.

[Panel adresi](release.md) için Nginx ek dosyası `/etc/nginx/panelix-address/active.conf` ile paneldeki kaydı birlikte yönetin. Oturum, dil ve güvenlik tercihleri için [arayüz kılavuzuna](frontend.md), sistem dosyaları için [servis eşlemesine](services.md) bakın.

## Uygulama günlükleri

Üretimde Monolog uyarı ve üzerindeki kayıtlar için günlük dosyaları döndürür ve en fazla 14 dosya tutar. Hata ve üzerindeki kayıtlar ayrıca JSON olarak stderr hedefine yazılır. Test ortamında dosya eşiği uyarıdır. Geliştirmede ayrıntılı kayıt açıktır.
