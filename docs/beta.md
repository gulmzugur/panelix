# Panelix beta doğrulama kaydı

27 Aralık 2026 · [Belge dizini](readme.md) · [Dağıtım kılavuzu](release.md)

Bu kayıt yerel beta doğrulamasına aittir. Sınanan son dağıtım paketinin SHA-256 özeti:

```text
21698121fff3da578bd217ac9d90247eade35345d454dd7043547eaa6e655044
```

- 197 otomatik testte 13.528 doğrulama geçti. Ayrı Docker HTTP testinde 24 doğrulama yapıldı.
- Ubuntu 24.04 ve Docker Desktop ortamında temiz kurulum, tekrar kurulum, HTTPS girişi, oturumun korunması, anlık kopyadan kurtarma ve güncelleme sınandı.
- Yerel sunucuda PHP 8.6 ile Redis uzantısı, panel ve site PHP-FPM süreçlerinin ayrımı, hesaplar arası site erişimi ve Postfix üzerinden parola yenileme doğrulandı. Pure-FTPd, konteyner izinleri nedeniyle başlatılamadı.
- Önceki denemede boş SQLite veritabanına migration uygulama, Doctrine şema doğrulaması ve geri dönüş de sınandı.

Gerçek sunucu, dış servis ve cihaz gerektiren kontroller [kabul listesinde](testing.md#manuel-kabul) izlenir.
