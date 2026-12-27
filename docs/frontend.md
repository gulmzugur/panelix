# Panel arayüzü

[Panelix belgeleri](readme.md) / [Geliştirme ve test](readme.md#geliştirme-ve-test)

## Kaynak ve dağıtım

Arayüzün kaynağı Twig şablonları ve statik varlıklardır. Yollar aksi belirtilmedikçe `www/` altındadır. [Kabul kapsamı](testing.md) test sınırlarını açıklar.

- `templates/web/layout.html.twig` belgeyi, gezinme bağlamını, üst barı ve katmanları kurar. `navigation.html.twig` ve `commands.html.twig` izinli hedefleri kullanır. Sunucu tarafında rota erişimi, hesap politikası ve ilgili nesnenin sahipliği ayrıca denetlenmelidir.
- Twig bileşenlerinde kullanılan sınıf grupları `src/Shared/Twig/Theme.php` içindedir. SVG şekilleri, marka dosyaları ve tema ayarları `public/assets/panelix/`, `public/assets/brands/` ve `public/assets/tailwind.config.js` altındadır. Lisans dosyaları, harf büyüklüğü ve dizin yapısı korunur.
- Tema, Tailwind Play CDN 3.4.17 ve Alpine.js 3.14.9 sürümlerini kullanır. Önce `assets/js/theme-fallback.js` yüklenir. CDN betiği yüklenemezse ilgili yerel kopya (`assets/libraries/tailwind.js` veya `assets/libraries/alpinejs.js`) devreye girer. Yerel Tailwind yapılandırması, ertelenen `assets/js/theme.js` ve sayfa betikleri temadaki sırayı korur.
- Ortak klavye olayları, arama, odak, modal, tercihler, kısayollar ve form yardımcıları `theme.js` içindedir. Hesap, site, dosya, çalışma ortamı, grafik, sunucu ve terminal davranışları sırasıyla `account-view.js`, `domain-view.js`, `files.js`, `runtime.js`, `charts.js`, `panel-server.js` ve `terminal.js` dosyalarına ayrılır. ApexCharts ve xterm yalnızca ilgili ekranlarda yüklenir.
- Giriş ve parola sayfaları `templates/web/Security/`, uygulama hataları `templates/bundles/TwigBundle/Exception/`, uygulamaya ulaşamayan Nginx isteklerinin 502, 503 ve 504 sayfaları `public/errors/` altındadır. Nginx şablonları panelle birlikte güncellenmelidir.

## Üretim hazırlığı

[Dağıtım paketi ve kurulum kontrolleri](release.md) ile [sunucu kurulum adımlarını](runbook.md) izleyin. Ayarlar → Güvenlik sayfası IP kısıtlamasını, oturumun boşta kalma süresini ve dakikalık giriş sınırını yönetir.

- Sürümle birlikte bekleyen Doctrine geçişlerini uygulayın ve Symfony üretim önbelleğini yenileyin. Geçişi önce yedeklenmiş veritabanının bir kopyasında doğrulayın.
- Site Redis profilleri mevcut yerel Redis sunucusunu kullanır (`127.0.0.1:6379`, veritabanı 0–15). Profil oluşturmak Redis kurmaz ve ACL kullanıcısı oluşturmaz. Profil silmek Redis verilerini silmez. Parola saklamak için kalıcı bir `APP_SECRET` ve PHP Sodium, bağlantı testi için PHP Redis gerekir. Anahtar değişirse mevcut profillerin parolaları yeniden girilmelidir.
- Panel ayarları kayıtlı yedek hedeflerini ve oturum sahibinin API anahtarlarını getirir. Posta grafiği seçili alan adına ait, Postfix günlüğünün son 2.000 satırında bulunan olayları özetler. Yoğun sunucularda 7 ve 30 günlük aralıkların bir bölümü bu örneklemin dışında kalabilir.
- Site çalışma ortamı ve SSH/FTP servis durumları yerel yapılandırmadan ve servis yöneticisinden okunur. Erişilemeyen değerler için örnek veri üretilmez.

## Çalışma ortamları ve bağlantılar

- Yeni site formu sunucudaki PHP-FPM, Node.js ve Python sürümlerini listeler. Liste bir dakika önbellekte kalabilir. Node.js ve Python için 1024–65535, Go için 20000–29999 aralığında boş bir yerel port seçin. Çalışma ortamında uygulama ayarları sonraki yayında uygulanır. Değişen porta yönlendirme, Supervisor çalıştığında ve uygulama bağlantı kabul ettiğinde güncellenir.
- Node.js için `/usr/bin/node` ve seçilen npm, pnpm, yarn veya `bun` komutu site kullanıcısına açık olmalıdır. Yayın sırasında paket yöneticisiyle bağımlılıklar kurulur. Birden fazla işçi için giriş dosyası gerekir. Uygulama HOST ve PORT değerlerini okumalıdır.
- Python için seçilen `/usr/bin/python3.x` sürümü ve venv desteği gerekir. Her yayında sanal ortam oluşturulur. Seçilen bağımlılık dosyasında WSGI için Gunicorn, ASGI için Uvicorn bulunmalıdır. Go için varsayılan derleme komutu `/usr/bin/go` kullanır. Özel derleme komutu tanımlıysa seçilen dosya adıyla çalıştırılabilir çıktıyı o komut üretmelidir.
- Statik site ve ters proxy ayarları kaydedilirken Nginx yapılandırması güncellenir. SSH sekmesinde site kullanıcısına OpenSSH açık anahtarı eklenebilir. Dosyada panel dışında değişiklik yapılmışsa kaydetmeden önce farkı inceleyin.
### Dış servisler

- Google Drive için yazılabilir klasörün kimliği ile OAuth erişim belirtecini girin. Zamanlanmış işlemlerde yenileme için tek satır JSON içinde `client_id`, `client_secret` ve `refresh_token` alanlarını girin. Panel [klasör bilgisini](https://developers.google.com/workspace/drive/api/reference/rest/v3/files/get) kontrol eder. Bağlantıyı yedekleme planında hedef olarak seçin ve [dosya yüklemesini](https://developers.google.com/workspace/drive/api/guides/manage-uploads) kendi hesabınızda doğrulayın. Bağlantı bilgilerini korumak için kalıcı `APP_SECRET` ve Sodium gerekir.
- Webhook hedefi genel ağda 443 portundan HTTPS kabul etmelidir. Yönlendirmeler izlenmez. Alıcı `X-Panelix-Signature` başlığını ham POST gövdesi ve paylaşılan sır ile doğrulamalıdır. Değer `sha256=` ve ardından HMAC-SHA256 özetinin onaltılık gösterimidir. Slack ve Telegram bağımsızdır.
- Otomatik bildirimlerde e-posta varsayılan olarak açık, Slack ve Telegram kapalıdır. Bağlantıyı kaydettikten sonra Ayarlar → Bildirimler bölümünden kanalı etkinleştirin. Deneme gönderimi bu seçimden bağımsızdır. Yedekleme ve disk kotası uyarılarını kapatmak bu olaylar için webhook gönderimini de durdurur.
- Cloudflare bağlantısı kurarken kullanıcının [API anahtarının etkinliği](https://developers.cloudflare.com/api/resources/user/subresources/tokens/methods/verify/) doğrulanır. Cloudflare [önbellek temizleme](https://developers.cloudflare.com/api/resources/cache/methods/purge/) formunda tek URL için seçili bölgeye ait adresi girin. Tüm önbelleği temizleme ayrı bir işlemdir.

## Veri ve tercih sırası

Dosya yöneticisi PHP, JavaScript, TypeScript, HTML, CSS, XML, Markdown, SQL, Go, Python, JSON, YAML ve kabuk dosyalarını CodeMirror ile düzenler. Diğer UTF-8 dosyaları düz metin alanında açılır. Metin sınırı 2 MB. Görsel, ses ve video önizlemesi yetkili indirme yolunu kullanır ve 64 MB ile sınırlıdır. Tarayıcı desteği biçime ve kodeğe bağlıdır. SVG ve HTML kaynak metin olarak açılır.

Editörü yeniden derlemek için www/editor dizininde npm ci ve npm run build çalıştırın. Paketlenen JavaScript ve lisanslar www/public/assets/js altında üretilir. Sunucuda npm kurulumu gerekmez.

Türkçe kaynak kataloğu www/translations/messages.tr.yaml içindedir. Symfony çevirileri için İngilizce karşılıklar `translations/messages.en.yaml` içindedir. İstek dili önce geçerli `panelix_locale` çerezinden, ardından `panel_language` yapılandırmasından gelir. Varsayılan dil Türkçedir. Her metnin İngilizce karşılığı doğrulanmadı.

Tema tercihleri tarayıcıda kullanıcıya ayrılmış anahtarda saklanır. Oturumdaki sunucu değerleri aynı anahtarlar için önceliklidir. Değişiklikler CSRF korumalı `panelix_preferences` isteğiyle sıraya alınır. Arama izinli sunucu sonuçlarını kullanır. Parola sıfırlama için HTTPS ile erişilebilen güvenilir `DEFAULT_URI` ve çalışan `MAILER_DSN` gerekir. Tek kullanımlık bilgileri yerel depolamaya, ekran görüntülerine ve günlüklere taşımayın.

## Oturum ve hizmet bağlantıları

- Tarayıcıdan çıkış için form üzerinden CSRF korumalı POST kullanılır. Eski otomatik giriş bağlantıları çalışmaz. POST /autologin isteği, etkin bir panel kullanıcısına bağlı, kısa süreli, tek kullanımlık bir AccessCode gerektirir. E-posta adresinin base64 metni kabul edilmez. MFA kullananlar normal giriş ekranını kullanır. Bu pakette dışarıya kod üreten yeni bir otomatik giriş uç noktası yoktur.
- phpMyAdmin giriş formu site, veritabanı kullanıcısı ve CSRF doğrulamasından geçer. Kurulu phpMyAdmin için oturum aktarım betiğinin de güncellenmesi gerekir. Dış uygulamaya geçmeden önce hem bu betiği hem PHP oturum alanı ve çerez ayarlarını kabul ortamında doğrulayın.
- Sürüm notları /changes yolunda kurulu şema kayıtlarıyla eşleşen yerel paket notlarını gösterir. Şema numarası ile APP_VERSION farklı bilgilerdir. Dağıtımın gerçek sürümünü ortamda belirtin. Harici yayın sayfası veya otomatik yayın akışı bu listeyi beslemez.
- Özel GitHub ve GitLab depoları için use_panel_credentials geçişte kapalıdır. Yönetici doğru proje, site ve sağlayıcı eşlemesini denetledikten sonra erişimi ayrı ayrı etkinleştirir. Webhook sırları ve uzak depo kimlik bilgileri tarayıcıya geri yazılmaz.
- Statik site ve Go yayınları için site kullanıcısının çalışma dizinini, Nginx kökünü ve etkin sürüm bağlantısını doğrulayın. Go kurulumu derleyici ve Supervisor gerektirir. Uygulamanın panelden atanan PORT ile yalnızca yerel HOST adresini dinlediğini kontrol edin.
- Terminal panelix-terminal.service altında panelix kullanıcısıyla 127.0.0.1 üzerinde 8085 portunu dinler. Nginx aynı kaynaktaki WebSocket bağlantısını iletir. Kurulumda sudoers dosyasını, kullanıcı eşlemelerini ve var/terminal/tokens izinlerini birlikte kontrol edin.
- Yerel arşiv dizini yalnızca root tarafından okunabilir. Uzak SFTP hedefleri için SSH anahtarı ve doğrulanmış sunucu anahtarı gerekir. S3 için HTTPS, cURL ve SimpleXML gerekir. Arşivin uzak hedefe gönderilmesi uygulama verilerinin geri yüklenebildiğini tek başına kanıtlamaz. Geri yükleme, var olan site ve onun yerel arşiviyle sınırlıdır. İşleme başlamadan önce yeni bir tutarlı kopya oluşturun. Ayrı ortamda arşivden çıkan dosyaları, yapılandırmayı ve veritabanı içeriğini yeniden okuyun.

## Kurulum ve geri dönüş

Panelin Twig şablonlarını ve statik varlıklarını uygulamayla aynı sürümden dağıtın. Yükseltmeden sonra giriş, site ayarları ve tarayıcı iş akışlarını doğrulayın. [Dağıtım ve geri dönüş adımları](release.md#arşivle-yükseltme-ve-geri-alma) · [Manuel kabul](testing.md#manuel-kabul)

## Ekranlarda gösterilen veriler

- Sürüm seçimi /runtimes altında dil sekmelerine ayrılır. Sunucuda kurulu sürümler ve bunlara bağlı siteler ayrı okunur. Varsayılanı değiştirmek için süper yönetici yetkisi gerekir. Değişiklik yeni sitelerde kullanılır.
- Posta kutusu ve takma adres ekranları hesap ve alan adı görünümlerini ayırır. Site görünümü /mail/{domain} yolunun tab parametresini kullanır. Liste, kuyruk ve kayıt sorguları rota üzerindeki alan adına göre sınırlandırılır. Sunucunun tamamına yönelik kuyruk işlemleri yalnızca genel görünümde bulunur.
- Docker hesap görünümü seçili hesaptaki sitelerin imaj, ağ ve depolama bağlantılarını gösterir. Servis erişimi yoksa kayıtlar korunur. Redis paylaşılan sunucu hizmetidir.
