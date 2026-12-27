# Özellikler ve kabul ölçütleri

[Panelix belgeleri](readme.md) / [Başlangıç](readme.md#başlangıç)

## Hesaplar ve siteler

| İş akışı | Panelde yapılabilen işlem | Kabul kontrolü |
| --- | --- | --- |
| Hesap ve site | Hesap üyeleri, roller, kaynak limitleri, siteler ve alt alanlar | İkinci hesapla erişim ayrımını ve kota uygulamasını sınayın. |
| Site yayını | PHP, statik, ters vekil, Node.js, Python ve Go | Vhost, FPM veya Supervisor durumunu ve HTTP yanıtını doğrulayın. |
| Depo ve dağıtım | GitHub/GitLab bağlantısı, elle yayın, push ile yayın, geçmiş ve günlük | Yanlış dalın atlandığını ve doğru commit'in yayımlandığını kontrol edin. |
| Veri | Veritabanı ve kullanıcılar, içe/dışa aktarım, Redis profilleri | Hedef motorun kurulumunu ve yetkilerini ayrıca sınayın. |
| Site erişimi | Dosyalar, SSH anahtarları, FTP, SFTP, terminal | Linux kullanıcı ve ev dizini sınırlarını kontrol edin. |

## Sunucu ve ağ

| İş akışı | Panelde yapılabilen işlem | Kabul kontrolü |
| --- | --- | --- |
| Servisler | Docker, Compose, cron, Supervisor, güvenlik duvarı ve Fail2ban | Servisleri kabul sunucusunda gerçek işlemle sınayın. |
| DNS ve TLS | Cloudflare, DNS kayıtları, sertifika kurulumu ve yenileme | Yetkili bölgeyi, DNS yayılımını ve zinciri doğrulayın. |
| Posta | Alan adı, kutu, yönlendirme, kuyruk ve günlük | Gönderim, alım ve DNS denetimlerini ayrı çalıştırın. |

## İşletim ve yönetim

| İş akışı | Panelde yapılabilen işlem | Kabul kontrolü |
| --- | --- | --- |
| İzleme | Sistem örnekleri, site kontrolleri, süreçler, durum ve günlükler | Yerel site testi genel internet erişimini ölçmez. Dışarıdan ayrıca kontrol edin. |
| Yedek | Planlar, çalıştırma geçmişi, yerel, SFTP, S3 ve Google Drive hedefleri | Saklama, uzak aktarım ve ayrı ortamda geri okumayı doğrulayın. |
| Yönetim | Güvenlik, panel adresi, API anahtarları, bildirimler, etkinlik ve operasyonlar | MFA, parola kurtarma, anahtar iptali ve kuyruk tüketimini sınayın. |

[Modül ve rota listesi](modules.md) kod karşılıklarını gösterir. [Bağlantı ayarları](frontend.md) dış servislerin gereksinimlerini açıklar. Şemada bir tablo bulunması veya menüde bir bağlantı görünmesi ilgili özelliğin üretimde doğrulandığı anlamına gelmez.
