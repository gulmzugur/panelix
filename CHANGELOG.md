# Değişiklik günlüğü

## Yayımlanmamış değişiklikler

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
