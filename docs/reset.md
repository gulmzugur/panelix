# Panelix çalışma alanı sıfırlama

Bu araç, SSH oturumunda root tarafından elle çalıştırılan bir bakım iskeletidir. Web rotası, sudoers izni veya zamanlanmış görevi yoktur. Üretimde kullanmadan önce aynı sürümün izole kopyasında kurtarma provasını tamamlayın.

## Önizleme

```bash
cd /opt/panelix
bash scripts/reset/reset.sh --dry-run
```

Önizleme, kurulu betiğin dosya tanımlayıcısını kilitler. Kalıcı log, kilit dosyası veya yedek oluşturmaz. SQLite kayıtlarını salt okunur açar. WAL dosyası varsa SHM dosyasının da bulunmasını ister. Planı, site kimliklerini, dosya yollarını, satır sayılarını, onarımları ve servis sırasını terminale yazar. Denetim hatasında hiçbir değişiklik yapmadan durur.

## Uygulama

Önceden bağımsız, geri yüklenebilir bir sunucu yedeği alın. Bakım penceresinde panel yazmalarını, otomatik dağıtımları, site süreçlerini ve kuyruk tüketimini durdurun. Kilit yalnızca bu aracın diğer örneklerini engeller. Nginx ve panel servislerinin sağlık denetimi için erişilebilir kalması gerekir.

```bash
bash /opt/panelix/scripts/reset/reset.sh --apply
```

Planı okuyun ve yalnızca doğru makinedeyseniz ekranda gösterilen `RESET <hostname>` metnini girin. Uygulama ayrıca `/run/panelix-reset.lock` kilidini alır. Onaydan sonra envanter tekrar doğrulanır. Günlük `/opt/panelix/system-logs/reset.log` dosyasına eklenir. Bu dosya ve yedekler yalnızca root tarafından okunmalıdır.

## Kapsam

- `reset.sh` yetkiyi, SSH terminalini, kilidi, günlük kaydını ve son sağlık kontrolünü yönetir. `workspace.py` Python 3 standart kütüphanesiyle SQLite işlemini, dosya doğrulamasını ve karantinayı yürütür.
- Panelix kayıtları ve yerel kullanıcı dizini eşleşen sitelerin `htdocs`, `logs` ve `tmp` dizinleri, alt alan adı uygulamaları, doğrulanmış Nginx ve PHP-FPM yapılandırmaları ve Panelix imzalı cron dosyaları karantinaya taşınır. Panelin döndürülmüş logları, üretim önbelleği ve `www/var/tmp` dahildir. Etkin loglar ve genel `/tmp` korunur.
- Silinecek SQLite tabloları `TABLES` ile sınırlıdır. Bağlı DNS bölgesi, veritabanı, sertifika, FTP, Supervisor veya kapsam dışı başka bir bağımlılık, kayıtlı SSH anahtarı, bekleyen işlem ya da bilinmeyen tetikleyici tüm işlemi durdurabilir. Bu korumaları aşmak için veritabanını elle değiştirmeyin.
- Sistem kullanıcıları, SSH anahtarları, ev dizinlerinin kökü, hesaplar, lisanslar, panel kimliği, oturumlar, ayarlar, yedekler, ağ, DNS, güvenlik duvarı, disk bağlama tanımları ve bulut ajanları korunur. Aynı alan adını yeniden oluştururken korunmuş Linux kullanıcısı veya ev dizini çakışabilir.
- `scripts/reset/manifest` yalnızca Panelix logrotate, PHP ini ve terminal servis şablonlarının SHA-256 özetlerini içerir. Hedef yollar `TARGETS` ile sabittir. Kaynak bozuksa işlem durur. Eksik veya farklı hedef dosya, önizleme ve onay sonrasında doğrulanmış şablonla yenilenir. Yerel özelleştirmeleri önceden inceleyin. Paket kurma, kaldırma veya işletim sistemi sürümünü değiştirme yoktur.
- Nginx ve ilgili PHP havuzları sınanır. Site FPM servisleri ve panel FPM yeniden yüklenir, Panelix terminal servisi yeniden başlatılır, ardından Nginx yeniden yüklenir. Panel içindeki terminal oturumları kesilebilir. SSH servisine komut verilmez. Yerel HTTPS 8443 üzerindeki `/login` yanıtının 200 olması gerekir. Bu kontrol sertifika güvenini sınamaz.

## Geri dönüş

`/opt/panelix/backups/recovery/reset-*` içinde denetlenmiş SQLite kopyası, `inventory` ve eski dosyalar tam dizin hiyerarşisiyle tutulur. Taşıma aynı dosya sistemiyle sınırlıdır. Karantina disk alanı boşaltmaz. Otomatik kalıcı silme yoktur.

Commit öncesi yakalanan hatalarda SQLite işlemi geri alınır ve taşınan dosyalar ters sırada geri konur. Yeniden oluşmuş hedeflerin üzerine yazılmaz. `CONFLICT` kayıtlarını kontrol edin. Elektrik kesintisi, zorla sonlandırma, geri dönüş hatası veya commit sonrası sağlık hatası elle kurtarma gerektirebilir. Yazmaları durdurun, günlükteki `BACKUP` dizinini ve `inventory` listesini karşılaştırın. Dosyaları sahiplikleri korunarak geri alın. Gerekirse SQLite yedeğini önce ayrı bir dizinde doğrulayın ve panel yazıcıları duruyken geri yükleyin. Canlı WAL dosyalarının üzerine kopyalama yapmayın. Servisleri doğrulamadan trafiği açmayın.
