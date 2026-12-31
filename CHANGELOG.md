# Değişiklik günlüğü

## Yayımlanmamış değişiklikler

## 1.1.1

- Panel güncellemesi artık PHP-FPM yeniden başlatıldığında kesilmiyor. Önceki sürümlerden geçişte kurucu, güncelleme işlemini durdurmadan panelin PHP-FPM yapılandırmasını yeniden yüklüyor.
- Ayarlar ve Sunucu Genel Bakış ekranları güncellemenin hangi aşamada olduğunu gösteriyor. İşlem sürerken yeni bir güncelleme başlatılamıyor. Güncelleme günlüğünü `/update` sayfasında arayabilir ve kayıt türüne göre filtreleyebilirsiniz.
- Yöneticiler servisler, yedekler, dağıtımlar ve diğer panel işlemleri için canlı bildirim alabiliyor. Olay tiplerini ayarlayabilir, test bildirimi gönderebilir ve bağlantılı bildirimlerde **Git →** ile ilgili sayfayı açabilirsiniz.
- AI Asistan güvenlik ayarlarında hesap ve üye izinleri ile günlük ve aylık kullanım sınırları ayrı bölümlerde düzenleniyor.
- Yan panellerin altındaki boşluk ve bildirimlerdeki **Git →** ile **Okundu** düğmelerinin hizası düzeltildi.

## 1.1.0

- [Panelix AI](docs/assistant.md) ile site ve alt alan adı seçebilir, günlükleri inceleyebilir ve yönetim işlemlerini onaylamadan önce değişiklikleri görebilirsiniz.
- Yönetici, asistan erişimini ve kullanım sınırlarını hesap bazında belirleyebilir. Panel, sağlayıcı bilgilerini ve sohbet geçmişini şifreli saklar.
- Site yedeğinden yalnızca dosyaları veya seçilen bir veritabanını geri yükleyebilirsiniz.
- Panelix artık çalışma ortamlarını, site ve kurtarma yedeklerini, güncelleme dosyalarını ve servis günlüklerini `/opt/panelix` altında tutuyor. [Güncelleme sırasında](docs/runbook.md) kurucu eski dizinleri taşımadan önce hedefleri kontrol ediyor.
- Panel, yönetilen Python sürümlerini ve farklı Node.js sürümlerini algılıyor. Logrotate, root tarafından yazılan servis günlüklerini her gün arşivliyor ve son 14 arşivi saklıyor.

## 1.0.0

- PHPUnit testleri modüllere ayrıldı. Hesap sahipliği, yedek saklama, API izinleri ve kuyruk işlemleri için birim testleri eklendi.
- GitHub katkı rehberi, güvenlik bildirim süreci ve pull request şablonu eklendi.
- Windows’ta oluşturulan arşivlerin SHA-256 dosyası Linux ile uyumlu satır sonları kullanıyor.
- Hesaplar, roller ve kaynak limitleriyle PHP, Node.js, Python, Go, statik site ve ters proxy yönetimi.
- GitHub ve GitLab üzerinden dağıtım, Docker Compose, Supervisor ve zamanlanmış görevler.
- Site veritabanları, Redis profilleri, dosya yöneticisi ve web terminali.
- TLS sertifikaları, çok faktörlü doğrulama, sunucu izleme ve planlı yedekler.
- Türkçe ve İngilizce arayüz, komut satırı ve [HTTP API](docs/api.md).
