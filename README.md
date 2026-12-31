# Panelix

[Belgeler](docs/readme.md) · [Katkı rehberi](CONTRIBUTING.md) · [Değişiklik günlüğü](CHANGELOG.md) · [Güvenlik bildirimleri](SECURITY.md)

Panelix, Ubuntu, Debian ve AlmaLinux sunucularında web barındırma hesaplarını, siteleri ve ilgili servisleri tarayıcıdan yönetmek için kullanılan açık kaynaklı bir kontrol panelidir. PHP, statik, Node.js, Python, Go ve ters vekil sitelerini destekler. Panel üzerinden TLS sertifikaları, site veritabanları, Git tabanlı dağıtım, yedekleme ve sunucu izleme işlemleri yapılabilir.

[Panelix AI](docs/assistant.md) ile bir siteyi seçip günlükleri, dağıtımları ve yedekleri inceleyebilirsiniz. Asistan, desteklenen yönetim işlemlerini uygulamadan önce değişiklikleri onayınıza sunar.

## Teknoloji ve gereksinimler

Panel, Symfony 7.4, Doctrine ORM 2 ve Twig kullanır. Panel verileri SQLite’ta tutulur. Sunucu kurulumunda Nginx ve PHP-FPM kullanılır. Ubuntu 22.04 ve 24.04 için PHP 8.6, Ubuntu 26.04 için PHP 8.5 kurulur. Diğer dağıtımların PHP sürümleri [kurulum kılavuzunda](docs/runbook.md) yer alır.

- **Sunucu kurulumu:** Ubuntu 22.04, 24.04 ve 26.04, Debian 11, 12 ve 13 veya AlmaLinux 8, 9 ve 10, root erişimi, kök dosya sisteminde en az 12.000.000 KiB boş alan ve kullanılmayan `80`, `443`, `8443` TCP portları.
- **Yerel geliştirme:** PHP 8.2 veya üzeri, Composer ve `pdo_sqlite` uzantısı. Yerelde hedef sunucunun PHP sürümünü seçin.

## Sunucu kurulumu

Kurucu sistem paketlerini yükler ve Nginx, PHP-FPM, cron, sudoers ve UFW yapılandırmalarını değiştirir. Temiz kurulum için Panelix’e ayrılmış bir Linux sunucusu kullanın.

Kaynak koddan kurulum için PHP, Composer ve Python bulunan bir makinede depo kökünden [dağıtım paketini](docs/release.md#paketi-yeniden-oluşturma) oluşturun.

```bash
python3 -B -X utf8 scripts/release/build.py
```

`www/var/release/` içinde oluşan `panelix.tar.gz` ve `panelix.tar.gz.sha256` dosyalarını sunucuda aynı dizine aktarın. Bu dizinde root olarak çalıştırın ve örnek e-posta adresini değiştirin.

```bash
set -e
sha256sum -c panelix.tar.gz.sha256
test ! -e /opt/panelix
tar -xzf panelix.tar.gz -C /opt
bash /opt/panelix/scripts/release/check.sh /opt/panelix
bash /opt/panelix/install.sh install
sudo -u panelix php /opt/panelix/www/bin/console user:add \
  --email=admin@example.org --first=Panel --last=Admin --role=super-admin
```

Kurucu Nginx ve Panelix servislerini başlatır. Parolayı komutun gizli isteminde girin. `https://SUNUCU_IP:8443` adresinde yönetici hesabıyla oturum açın ve MFA kurulumunu tamamlayın. İlk bağlantıda kendinden imzalı sertifika kullanılır. Paneli genel erişime açmadan önce güvenilen bir TLS sertifikası kurun.

Paket oluşturma ve mevcut kurulumları güncelleme adımları için [dağıtım kılavuzuna](docs/release.md) bakın.

## Yapılandırma

Varsayılanlar `www/.env` dosyasındadır. Sunucuya özel değerleri `/opt/panelix/www/.env.local` içinde ayarlayın. Kurucu ilk kurulumda bu dosyayı oluşturur ve sonraki çalıştırmalarda korur.

| Değişken | Sunucu ayarı |
| --- | --- |
| `APP_ENV`, `APP_DEBUG` | `prod` ve `0` |
| `APP_SECRET` | Kurucunun ürettiği kalıcı uygulama sırrı |
| `DATABASE_URL` | `sqlite:////opt/panelix/data/panelix.sqlite3` |
| `PANELIX_HOME` | `/opt/panelix` |
| `DEFAULT_URI` | Panelin gerçek HTTPS adresi. Konsoldan bağlantı üretiminde ve parola kurtarmada kullanılır. |
| `MAILER_DSN` | Posta taşıyıcısı. Varsayılan `null://null` ile posta gönderimi kapalıdır. |

Terminal ve diğer ayarlar [ortam kılavuzunda](docs/configuration.md) açıklanır.

## İlk kullanım

Panelde önce bir barındırma hesabı oluşturun. Hesaba bir site eklerken alan adını, site türünü ve o türe ait yayın ayarlarını girin. Alan adının DNS kaydını sunucuya yönlendirin ve site için TLS sertifikasını yapılandırın. Node.js, Python ve Go siteleri için ilgili çalışma ortamı ve Supervisor kurulumu gerekir. [Arayüz ve çalışma ortamı kılavuzu](docs/frontend.md)

Sunucuda komutları `sudo -u panelix panelix list` ile listeleyebilirsiniz. Otomasyon için yetki kapsamı belirlenebilen API anahtarları ve dağıtım webhook’ları kullanılabilir. [CLI kılavuzu](docs/cli.md) · [HTTP API](docs/api.md)

## Yerel geliştirme

PHP bağımlılıklarını kurup birim testlerini depo kökünden çalıştırın.

```bash
cd www
composer install --no-scripts --no-interaction
php vendor/bin/simple-phpunit
```

[Veritabanı ve Symfony yapılandırması](docs/development.md) · [Birim testleri](docs/testing.md)

## Proje yapısı

| Yol | İçerik |
| --- | --- |
| `www/` | Symfony uygulaması, Twig şablonları, `public/` web kökü, migration ve testler |
| `data/nginx/templates/` | Site türlerine ait Nginx şablonları |
| `services/` | Sistem servisleri için yapılandırma şablonları |
| `scripts/` | Paketleme, güncelleme, yedekleme ve servis yardımcıları |
| `docs/` | [Teknik ve işletim belgeleri](docs/readme.md) |

## Katkı ve lisans

Hata bildirimi, geliştirme ortamı ve pull request adımları için [katkı rehberine](CONTRIBUTING.md) bakın.

Panelix [MIT lisansı](LICENSE) ile dağıtılır. Simgeler [Simple Icons](https://github.com/simple-icons/simple-icons) (CC0), [Postfix](https://www.postfix.org/mysza.gif) ve [Supervisor](https://github.com/Supervisor/supervisor/blob/main/supervisor/ui/images/icon.png) kaynaklarından alınmıştır. W3C’nin [HTML5 logosu](https://www.w3.org/html/logo/downloads/HTML5_Badge.svg) [CC BY 3.0](https://creativecommons.org/licenses/by/3.0/) kapsamında özgün haliyle kullanılmıştır.
