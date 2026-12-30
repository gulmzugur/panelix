# Panelix AiAssistant

## Kurulum

PHP cURL, Sodium, PDO SQLite ve kurulum başına rastgele üretilmiş en az 32 karakterlik APP_SECRET gerekir. Mevcut kurulumun anahtarını koruyun. Anahtarı değiştirirseniz önceki şifreli kayıtları okuyamazsınız. Üretimde APP_DEBUG kapalı olmalıdır.

Panel veritabanını yedekledikten sonra www dizininde uygulamanın olağan migration ve önbellek yenileme adımlarını çalıştırın.

```sh
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console cache:clear
```

Root, Ayarlar → Güvenlik → AiAssistant bölümünden hesapları seçer. Başlangıçta hiçbir müşteri hesabı seçili değildir. Hesap sahibi ve yöneticisi /assistant sayfasında Bağlantılar düğmesiyle sağlayıcı ekler. Root kendi kişisel sohbetlerine erişir. Kullanıcılar aynı hesaptaki diğer üyelerin anahtarlarına ve sohbetlerine erişemez. Erişim iptali bir sonraki istekte uygulanır. Başlatılmış bir dış isteği geri çekmez.

## API bağlantıları

Kendi API anahtarınızı ve sağlayıcınızın desteklediği model kimliğini kullanın. Önerilen kimlikler düzenlenebilir. Test et düğmesi modele kısa bir istek gönderir ve ücret doğurabilir. Anahtarı yenilemek geçmişi korur. Bir bağlantıyı silmek bağlı sohbetleri de siler.

- OpenAI altında GPT ve Codex modelleri [Responses API](https://developers.openai.com/api/reference/resources/responses/methods/create) kullanır. ChatGPT oturum çerezleri ve CLI oturumları kullanılmaz.
- Anthropic Claude için [Messages API](https://platform.claude.com/docs/en/api/messages/create) kullanılır.
- Google AI Studio altında Gemini ve Gemma modelleri [Gemini API](https://ai.google.dev/gemini-api/docs/openai) kullanır. Antigravity IDE oturumuna veya araçlarına bağlanmaz.
- [OpenCode](https://opencode.ai/docs/console/models/) için OpenAI uyumlu Chat Completions modellerini seçin.
- Custom API tam HTTPS Chat Completions adresi ve Bearer anahtarı kullanır. Özel adreslere yalnızca o hizmet için oluşturduğunuz anahtarı girin. Alan adı herkese açık IPv4 adresine çözülmelidir. Bağlantı bu adrese sabitlenir. Port, sorgu, kullanıcı bilgisi ve yönlendirmeler desteklenmez.

Yeni sohbet açarken kayıtlı bağlantılardan birini seçin. Eski sohbetler ilk bağlantılarını korur. Desteklenen OpenAI ve Gemini modellerinde düşünme düzeyi seçilebilir. Otomatik seçimde sağlayıcının varsayılanı kullanılır. Başlangıç önerileri tarayıcıda rastgele seçilir ve mesajı gönderene kadar API çağrısı yapılmaz.

## Veri ve işlemler

Sağlayıcıya mesajınız ve en fazla 12 önceki normal mesaj gönderilir. Özet paylaş seçeneği yalnızca o isteğe alan adı, tür, güvenlik, performans ve yönlendirme ayarları, sertifika durumu ve kaynak sayılarını ekler. Alan adını doğrudan soru içinde yazarsanız bu metin de sağlayıcıya gider. Yerel raporlar ve seçim düğmelerinin sonuçları modele iletilmez.

Model doğal dildeki isteğe uygun bir Panelix aracı önerebilir. Panelix izin verilen işlem listesini ve site kapsamını kendisi doğrular. Hesap kullanıcıları kendi aktif hesaplarına, root tüm aktif hesaplara erişir. Sunucu yükü, disk ve servis durumu yalnızca root için okunur. Birden fazla hedef varsa site seçilebilir. Toplu rapor ilk 50 siteyi, ayrıntılı kaynak listesi ilk 20 kaydı gösterir.

HTTPS ve WWW yönlendirmesi, site izolasyonu ve PageSpeed değişiklikleri açık onayla mevcut site ayarları üzerinden uygulanır. Asistan ayrıca en fazla altı adımdan oluşan bir işlem planı sunabilir. Hedefi, adımları ve herkese açık olacak içeriği kontrol edip 15 dakika içinde onaylayın. Onay tek kullanımlıktır. İlk hatada işlem durur. Geri alma kapsamı aşağıda açıklanmıştır.

Örneğin “soon.example.org alan adını statik site olarak ekle ve Yakında sayfası oluştur” isteği yeni site ve index.html adımlarını birlikte önerebilir. Statik, PHP, Node.js, Python veya Go sitesi, statik alt alan adı, klasör, yeni TXT, MD, JSON dosyası, şablonlu HTML sayfası, veritabanı ve doğrulanmış site yedeği oluşturulabilir. SQL veritabanı istatistikleri yenilenebilir. Dosya oluşturma mevcut içeriğin üzerine yazmaz. Günlük incelemesi erişim ve hata kayıtlarından yerel sayımlar üretir.

Root tek adımda Panelix servis listesindeki kurulu bir servisi başlatabilir, durdurabilir, yeniden başlatabilir veya yapılandırmasını yeniden yükleyebilir. İşlemden sonra servis durumu kontrol edilir. Diğer araçlar kayıtları gösterir veya ilgili yönetim ekranına yönlendirir. Serbest komut, dosya içeriği, SQL veya parolalar modele verilmez. Model araç seçmeyebilir. Panelix kaydı ile model önerisini ayrı değerlendirin.

Sağlayıcı akışı destekliyorsa metin parçaları tarayıcıya iletilir. Tamamlanmadan kesilen akışlar kaydedilmez. Özel API, yerel raporlar ve tek parça yanıtlar tarayıcıda kademeli gösterilir.

SQLite içindeki ai_provider ve ai_chat tablolarında anahtar, özel URL, sohbet başlığı ve mesajlar şifrelenir. Bağlantı etiketi, sağlayıcı, model, kapsam ve güncelleme zamanı açık saklanır. Etiketlere gizli bilgi yazmayın. Sunucuya ve APP_SECRET değerine erişebilen kişiler verileri çözebilir. Yedekleri ve anahtarı ayrı koruyun. Yerel silme işlemi sağlayıcıdaki kayıtları ve eski yedekleri kaldırmaz.

Kullanıcı başına 20 bağlantı, 200 sohbet, sohbet başına 50 yanıt ve dakikada 12 model isteği sınırı vardır. Sağlayıcı tarafında ayrıca harcama limiti tanımlayın.

## Erişim ve kullanım sınırları

Yeni kurulumlarda ve mevcut asistan kurulumlarında migration zincirini tamamlayın. `Version20261230120000` ile etkinlik kayıtları ve bağlantı tercihleri eklenir. Önceki sürümden kalan bekleyen planları yeniden oluşturun.

Root, Ayarlar → Güvenlik → AiAssistant bölümünde hesabı açar. Yetki seçimleri hesabın ve üyenin izinlerinin kesişimidir. Yalnızca inceleme için hesapta veya üyede sadece İnceleme seçili olmalıdır. Daha önce erişim verilmiş hesaplarda varsayılan gruplar inceleme, site, dosya, veritabanı ve yedeklemedir. Geri yükleme, posta, dağıtım ve cron, kod üretimi ve günlük paylaşımı ayrıca açılır. Hesap, servis, Docker, güvenlik duvarı ve Cloudflare DNS işlemleri ile site silme root gerektirir.

Hesap sınırlarını root, bağlantı sınırlarını bağlantı sahibi belirler. Gün ve ay UTC takvimine göre hesaplanır. Sıfır sınırsız anlamına gelir. Her sağlayıcı denemesi ayrı istek sayılır. Her uygulama adımı ve yerel inceleme işlem kotasına girer. Önizlemeler ve yetki reddi ayrıca kaydedilir. İstekten önce giriş baytları, protokol payı ve azami çıkış için kotada yer ayrılır. Sağlayıcı token kullanımını bildirirse hesap gerçek sayılarla güncellenir. Bildirmezse kotada ayrılan miktar korunur, raporda tahmin gösterilir. Bu mekanizma sağlayıcının fatura sınırını garanti etmez.

Bağlantılar → Sınırlar ve fiyatlar bölümünde giriş ve çıkış için milyon token başına USD fiyatı girin. İki fiyat varsa tahmini maliyet hesaplanır. Fiyat değişikliği ileriye dönüktür. Kullanım ve işlem geçmişi, ayın son 100 kullanıcı/bağlantı/model/sohbet grubunu ve son 100 işlem kaydını gösterir. Kullanıcı kendi kayıtlarını, root tüm kullanıcıların etkinliklerini görür. `ai_activity` içinde kimlikler, adım, hedef, onay revizyonu, sonuç, süre ve ölçümler açık saklanır. İçerik alanları için özet kullanılır. Sohbet silinince denetim kayıtları korunur. Beklemede kalan kayıtta yeniden denemeden önce kaynağı kontrol edin.

Mesaj alanındaki veri paylaşımı bölümünden bir mesaj için yedek sağlayıcı seçilebilir. Zaman aşımı, kota hatası veya geçici kesintide henüz metin gösterilmediyse aynı bağlam seçilen bağlantıya gönderilebilir. Her iki sağlayıcının ücret ve gizlilik koşullarını dikkate alın.

## Önizleme, onay ve geri alma

Önizleme hedef ve izin kontrolleri yapar, dosya değişikliklerinde önceki ve sonraki metni gösterir. Kaynak üzerinde yazma yapmaz. Sohbet ve denetim kaydı güncellenir. Dosya okuma ve mevcut dosya değişiklikleri önizleme gerektirir. Yüksek riskli işlemlerde ayrıca ONAY yazın. Parolayı sadece onay formuna girin. Parola alanı modele veya sohbete gönderilmez.

- “test.example.org alt alanı için sanat odaklı bir Coming Soon sayfası HTML yapalım” gibi açık bir istek, yerel şablondan önizleme üretir. Asistan erişebildiğiniz tam alan adını ve kayıtlı yayın dizinini kullanır. Alt alan henüz yoksa plan, önce statik alt alan eklemeyi önerir. Mevcut bir sayfanın değiştirilmesi için kod yetkisi, fark önizlemesi ve ek onay gerekir. Dosyanın kaydedilmesi, DNS ve sertifikanın hazır olduğunu göstermez.
- TXT, MD, JSON, HTML ve CSS dosyalarını site köküne göre belirtin. Önizleme 32 KiB metin ile sınırlıdır. Yeni içerik en fazla 16 KiB olabilir. HTML ve CSS düzenlemesi ayrıca kod izni gerektirir. Taşımada dosya uzantısı korunur.
- Düzenleme ve silme öncesinde eski içerik şifreli sohbete kaydedilir. Sohbeti silmek bu kopyaları da siler. Çok adımlı planlarda geri alma açıksa yeni dosya, sayfa, kod taslağı, metin düzenlemesi, taşıma ve silme işlemleri hata sonrası ters sırada geri alınmaya çalışılır. Eşzamanlı değişiklik veya başka bir hata geri almayı engelleyebilir. Klasör, site, veritabanı, servis ve dış sistem işlemleri korunur.
- PHP, Python, JavaScript, Go, HTML ve CSS taslakları site kullanıcısının `~/assistant-drafts` dizinine kaydedilir. Otomatik çalıştırılmaz veya yayımlanmaz.
- Geri yükleme için aynı hesap ve siteye ait arşiv adını belirtin. Dosya seçimi arşivdeki site dosyalarını açar. Veritabanı seçimi adını verdiğiniz tek SQL veritabanını içe aktarır. Başlamadan önce yeni bir yedek oluşturulur ve doğrulanır. Site silmeden önce de yedek alınır. Silinen bir sitenin aynı kimlikle otomatik yeniden kurulumu desteklenmez.
- Günlük analizi için maskelenmiş kesitleri önizleyip paylaşılacak satırları seçin. Yalnızca tanınan hata ifadeleri ve kesit numaraları gönderilir. Ham satır, alan adı ve dosya içeriği bu isteğe eklenmez. Önerilen düzeltme ayrı bir plan ve onay gerektirir.

## Yönetim kapsamı

| Alan | İşlemler ve koşullar |
|---|---|
| Uygulama siteleri | Node.js, Python ve Go için boş bir port belirtin. Kurulu sürümler ve kotalar panel tarafından denetlenir. |
| WordPress | WP-CLI ve PHP sitesi gerekir. Kurulumda veritabanı bağlantısı hazırlanmış wp-config.php ve boş index.php yolu gereklidir. Durum, çekirdek ve veritabanı güncellemesi desteklenir. |
| TLS | Ana alan adı için sertifika talebi ve tek eşleşen Let's Encrypt sertifikasının yenilenmesi. |
| DNS | Bağlı Cloudflare bölgesinde listeleme, A, AAAA, CNAME, TXT ve MX kaydı oluşturma, kayıt kimliği ile düzenleme veya silme. |
| Posta | Etkin posta alanında kutu oluşturma, MiB kotası değiştirme, başka alan adına yönlendirme ve kaldırma. |
| Cron | Görev kimliğiyle listeleme, ekleme, düzenleme ve silme. Yeni komutlar site altındaki PHP betikleri ile sınırlıdır. |
| Git | GitHub veya GitLab HTTPS deposunu ilk kez bağlama ve eşleşen depodan dağıtım. Bağlantı panelin özel kimlik bilgilerini kullanmaz. |
| Docker | Container listesi, başlatma, durdurma ve yeniden başlatma. |
| Güvenlik duvarı | Envanter, kaynak IP için TCP izni ekleme ve kayıtlı izni kaldırma. Yönetim ve web portları kapsam dışındadır. |
| Hesap | Hesap sahibiyle oluşturma ve azami site sayısını değiştirme. |

`Platform` arayüzü servis kataloğunu, günlükleri ve web sunucusu yapılandırmasının yayımlanmasını ayırır. Varsayılan bağdaştırıcı Panelix'in kurulu servislerini kullanır.

## Testler

www dizininde aşağıdaki komutlar canlı anahtar olmadan çalışır. HTTP testi bellek içi SQLite üzerinde tüm migration zincirini, oturum, yetki, CSRF, site seçimi ve metin çıktısını denetler.

```sh
php vendor/bin/simple-phpunit tests/Unit/Module/AiAssistant
php tests/Integration/AiAssistant.php
```

Canlı sağlayıcı yanıtı, modelin hesapta kullanılabilirliği ve NGINX değişiklikleri bu testlerin kapsamı dışındadır.
