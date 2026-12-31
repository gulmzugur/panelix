# Panelix AiAssistant

Panelix AI (`AiAssistant` modülü), `/assistant` ekranında Panelix kayıtlarını inceler, site sorunları için kontrol adımları önerir ve desteklenen yönetim işlemlerini onaya sunar. Bir siteye erişilemiyorsa önce `/incident example.org`, yayına çıkmadan önce `/check example.org` ile başlayın.

## İlk kullanım

1. Hesap erişimini açın ve [sağlayıcı bağlantısı](#api-bağlantıları) ekleyin. Sohbet ekranı kayıtlı bir bağlantı gerektirir.
2. **Yetenekler** düğmesi veya mesaj kutusundaki **+** ile komutları ve örnek görevleri arayın. Mesaja `/` yazarak da komut listesini açabilirsiniz. Ok tuşlarıyla gezip Enter veya Tab ile seçin. Komut kutuya eklendiğinde hedef siteyi listeden seçin veya kayıtlı ana alan adını yazıp gönderin. Tek site varsa otomatik seçilebilir. Birden fazla site varsa hedef sorulur.
3. Rapordaki **Panelde aç** bağlantısıyla ilgili ekranı inceleyin. Değişiklik gerekiyorsa ayrı bir istek yazın. Hedef, risk ve içerik doğruysa planı onaylayın.

## Yerel araçlar

Aşağıdaki komutlar model çağrısı yapmaz. Komut ve sonucu sohbet içinde kalır. Doğal dille sorulan benzer bir soru, araç seçimi için sağlayıcıya gidebilir. Site özetini paylaşmak yerel komutlar için gerekmez.

| Komut | Ne kontrol edilir? | Sonucu nasıl kullanırım? |
|---|---|---|
| `/check example.org` | Web erişiminin askıda olması, sertifika süresi, HTTPS yönlendirmesi, son dağıtım ve uygulama sitelerinde Supervisor kaydı | Öncelikli bulguları önce ele alın. 14 günden az süresi kalan sertifikalar ayrıca işaretlenir. DNS ve genel erişim için dışarıdan test gerekir. |
| `/apps example.org` | Uygulama imzaları, beklenen dizinler, yayın kökündeki hassas dosya adları ve site türü | Uygulama ve yayın dizinini karşılaştırın. Hassas bir dosyanın bulunması, internetten okunabildiğini kanıtlamaz. İnceleme ve Dosyalar izinleri gerekir. |
| `/incident example.org` | Yayın kontrolü, son dağıtımlar, en fazla 200 erişim, 100 hata ve 100 PHP günlük satırı ile süreç ayarları | 500, 502, 503 ve 504 kodlarına göre önerileri izleyin. Ham satırlar gösterilmez. Okunamayan günlükler ayrıca belirtilir. |
| `/deploy example.org` | Son beş dağıtımın zamanı, durumu, kısa commit kimliği ve kaydedilmişse süresi | Başarısız dağıtımda ilk derleme hatasını inceleyin. Başarılı dağıtım kaydı uygulamanın yanıt verdiğini garanti etmez. |
| `/supervisor example.org` | Süreç tanımı sayısı, ilk 12 tanımın adı, kopya sayısı, otomatik başlatma ve yeniden başlatma ayarları | Canlı çalışma durumunu Supervisor ekranında doğrulayın. Başlatma komutları rapora eklenmez. |
| `/backups example.org` | Hesaba ve site kimliğine ait yerel arşiv sayısı, en yeni üç arşivin zamanı ve boyutu | Son arşiv boşsa veya 24 saatten eskiyse yeni yedek planlayın. Bu eşik bir hatırlatmadır. |
| `/verify example.org` | Önizlemede seçilen en güncel site arşivinin yapısı | İnceleme ve Yedekleme izinleriyle önizleyip onaylayın. Son arşiv adı değişirse işlem durur. Veriler geri yüklenmez. Kurtarma testi ayrıca yapılmalıdır. |

`/check all`, `/deploy all` ve `/supervisor all` erişebildiğiniz ilk 50 siteyi karşılaştırır. Diğer komutlar tek siteyle çalışır.

### Ana alan ve alt alan seçimi

Site listelerinde alt alanlar bağlı oldukları ana alan altında gösterilir. Örneğin `/check test.example.org` alt alanın etkinliğini, türünü ve HTTPS yönlendirmesini gösterir. `/apps test.example.org` yalnızca o alt alanın yayın dizinini inceler. Ana sitenin dizinlerine geçmez. Dağıtım, süreç, yedek ve olay inceleme komutları ana site düzeyinde çalışır.

Dosya veya sayfa işlemi için tam adresi yazın ya da hedef seçicisinden alt alanı seçin. Önizlemede **Alt alan adı** satırını kontrol edin. **Bağlı olduğu site** satırı, bu alt alanın hangi siteye ait olduğunu gösterir. Önizleme sonrası hedef veya yayın dizini değişirse planı yenileyin. Özet paylaşımında alt alan seçilirse modele alt alan adresi, türü, etkinlik ve HTTPS yönlendirme durumu iletilir.

## Uygulama desteği

**Yetenekler → Uygulamalar** bölümünde her desteklenen uygulama için düzenlenebilir örnek istekler bulunur. Aynı istekler **Örnek görevler** altında site yönetimi, dosyalar, otomasyon ve sunucu işlemleriyle birlikte listelenir. Bir örnek seçmek yalnızca mesaj kutusunu doldurur. Bu metni gönderdiğinizde model devreye girer. Yerel inceleme için `/apps` komutunu kullanın.

`/apps` yayın dizinini, onun bir üst dizinini ve sitenin `htdocs` dizinini inceler. Dosya içeriğini okumaz, sembolik bağlantıları izlemez ve proje kodu çalıştırmaz. Sonuçlar dosya adlarına dayalı tahminlerdir. Özel dizin yapıları ve farklı dağıtım yöntemleri tanınmayabilir.

| Uygulama | Tanıma işaretleri | Ek kontrol |
|---|---|---|
| WordPress | `wp-admin`, `wp-includes` | `wp-config.php` ve `wp-content`. WP-CLI üzerinden durum, kurulum ve güncelleme işlemleri ayrıca desteklenir. |
| Joomla | `administrator`, `components`, `libraries` | `configuration.php` ve eklenti uyumluluğu önerisi |
| Drupal | `core`, `sites`, `modules` | Giriş dosyası ve bağımlılıklara ilişkin öneri |
| Laravel | `artisan`, `bootstrap` | `vendor`, `storage`, `public` ve kuyruk yapılandırması önerisi |
| Symfony | `symfony.lock`, `config` | `vendor`, `public` ve üretim önbelleği önerisi |
| Next.js | `package.json` ile Next yapılandırması veya `.next` | Derleme çıktısı, statik dışa aktarım ve port önerisi |
| Nuxt | `package.json` ile Nuxt yapılandırması veya `.output` | Üretim çıktısı ve süreç başlangıcı önerisi |
| Django | `manage.py` | Python site türü, WSGI veya ASGI ve statik dosya önerisi |

WordPress dışındaki bu uygulamalarda destek, tanıma ve yapılandırma rehberliğiyle sınırlıdır. Paket kurulumu, bağımlılık güncelleme veya veritabanı migration komutları çalıştırılmaz.

## Örnek çalışma akışları

- **Dağıtımdan sonra 502 alıyorum.** `/incident example.org` ile hata kodlarını ve son dağıtım durumunu kontrol edin. `/supervisor example.org` ile süreç ayarlarını gözden geçirin. Bir servisi yeniden başlatmadan önce hatanın hangi uygulamayla ilgili olduğunu doğrulayın.
- **WordPress güncelleyeceğim.** `/apps example.org` ile dizinleri inceleyin. `/backups example.org` ve `/verify example.org` ile arşivi kontrol edin. Ardından “example.org WordPress çekirdeğini güncelle” yazın. Onaylanan güncelleme öncesinde ayrıca güvenlik yedeği alınır.
- **Yeni siteyi açacağım.** “soon.example.org için statik site ekle ve Yakında sayfası oluştur” yazın. Oluşturulan planı kontrol edip onaylayın. `/check soon.example.org` ile Panelix kayıtlarını inceleyin. Alan adı çözümlemesini ve sayfayı tarayıcıda ayrıca doğrulayın.


## Kurulum

PHP cURL, Sodium, PDO SQLite ve kurulum başına rastgele üretilmiş en az 32 karakterlik APP_SECRET gerekir. Mevcut kurulumun anahtarını koruyun. Anahtarı değiştirirseniz önceki şifreli kayıtları okuyamazsınız. Üretimde APP_DEBUG kapalı olmalıdır.

Panel veritabanını yedekledikten sonra www dizininde uygulamanın olağan migration ve önbellek yenileme adımlarını çalıştırın.

```sh
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console cache:clear
```

Root, Ayarlar → Güvenlik → AiAssistant bölümünden hesapları seçer. Başlangıçta hiçbir müşteri hesabı seçili değildir. Hesap sahibi ve yöneticisi `/assistant` sayfasındaki **Ayarlar** düğmesiyle `/assistant/settings` sayfasına ulaşır. **Bağlantılar** sekmesinde sağlayıcı ekleyebilir, bağlantıyı test edebilir, anahtarı yenileyebilir veya seçilen modelle yeni sohbet başlatabilir. Root kendi kişisel sohbetlerine erişir. Kullanıcılar aynı hesaptaki diğer üyelerin anahtarlarına ve sohbetlerine erişemez. Erişim iptali bir sonraki istekte uygulanır. Başlatılmış bir dış isteği geri çekmez.

Bir sohbeti silmek için geçmişteki satırın üzerine gelin veya klavyeyle satıra odaklanın. Dokunmatik ekranlarda silme düğmesi sürekli görünür. Onayladığınızda yalnızca seçilen sohbet silinir.

## API bağlantıları

Kendi API anahtarınızı ve sağlayıcınızın desteklediği model kimliğini kullanın. Önerilen kimlikler düzenlenebilir. Test et düğmesi modele kısa bir istek gönderir ve ücret doğurabilir. Anahtarı yenilemek geçmişi korur. Bir bağlantıyı silmek bağlı sohbetleri de siler.

- OpenAI altında GPT ve Codex modelleri [Responses API](https://developers.openai.com/api/reference/resources/responses/methods/create) kullanır. ChatGPT oturum çerezleri ve CLI oturumları kullanılmaz.
- Anthropic Claude için [Messages API](https://platform.claude.com/docs/en/api/messages/create) kullanılır.
- Google AI Studio altında Gemini ve Gemma modelleri [Gemini API](https://ai.google.dev/gemini-api/docs/openai) kullanır. Antigravity IDE oturumuna veya araçlarına bağlanmaz.
- [OpenCode](https://opencode.ai/docs/console/models/) için OpenAI uyumlu Chat Completions modellerini seçin.
- Custom API tam HTTPS Chat Completions adresi ve Bearer anahtarı kullanır. Özel adreslere yalnızca o hizmet için oluşturduğunuz anahtarı girin. Alan adı herkese açık IPv4 adresine çözülmelidir. Bağlantı bu adrese sabitlenir. Port, sorgu, kullanıcı bilgisi ve yönlendirmeler desteklenmez.

Yeni sohbet açarken kayıtlı bağlantılardan birini seçin. Eski sohbetler ilk bağlantılarını korur. Desteklenen OpenAI ve Gemini modellerinde düşünme düzeyi seçilebilir. Otomatik seçimde sağlayıcının varsayılanı kullanılır. Başlangıç önerileri tarayıcıda rastgele seçilir ve mesajı gönderene kadar API çağrısı yapılmaz.

## Veri ve işlemler

Sağlayıcıya mesajınız ve en fazla 12 önceki normal mesaj gönderilir. Özet paylaş seçeneği yalnızca o isteğe alan adı, tür, güvenlik, performans ve yönlendirme ayarları, sertifika durumu ve kaynak sayılarını ekler. Sağlayıcıya iletilen bir soruya doğrudan yazdığınız alan adı da paylaşılır. Yerel raporlar ve seçim düğmelerinin sonuçları modele iletilmez.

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

Panelix AI → Ayarlar → Sınırlar ve fiyatlar bölümünde giriş ve çıkış için milyon token başına USD fiyatı girin. İki fiyat varsa tahmini maliyet hesaplanır. Fiyat değişikliği ileriye dönüktür. Kullanım ve işlem geçmişi aylık toplamları, ayın son 100 kullanıcı/bağlantı/model/sohbet grubunu ve son 100 işlem kaydını gösterir. Kullanıcı kendi kayıtlarını, root tüm kullanıcıların etkinliklerini görür. `ai_activity` içinde kimlikler, adım, hedef, onay revizyonu, sonuç, süre ve ölçümler açık saklanır. İçerik alanları için özet kullanılır. Sohbet silinince denetim kayıtları korunur. Beklemede kalan kayıtta yeniden denemeden önce kaynağı kontrol edin.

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

## Modülün dosya düzeni

### Yetenekler

Asistanın hangi işleri desteklediğini görmek için [Capability klasörünü](../www/src/Module/AiAssistant/Capability/) açın. Sohbetteki yerel araçların adları ve hedef seçimi [LocalCommands.php](../www/src/Module/AiAssistant/Capability/LocalCommands.php) dosyasındadır.

| Yetenek | Kapsam |
|---|---|
| [Application](../www/src/Module/AiAssistant/Capability/Application/) | Uygulama tanıma ve WordPress yönetimi |
| [Backup](../www/src/Module/AiAssistant/Capability/Backup/) | Siteye ait arşivleri listeleme, yedek oluşturma ve doğrulama |
| [Database](../www/src/Module/AiAssistant/Capability/Database/) | Veritabanı oluşturma ve siteye ait veritabanının istatistiklerini yenileme |
| [Diagnostics](../www/src/Module/AiAssistant/Capability/Diagnostics/) | Yayın kontrolleri, dağıtım geçmişi, süreçler, günlükler ve hata teşhisi |
| [Hosting](../www/src/Module/AiAssistant/Capability/Hosting/) | Site ayarları, TLS, posta, cron, Git, geri yükleme ve site silme |
| [Server](../www/src/Module/AiAssistant/Capability/Server/) | Servisler, Docker, güvenlik duvarı, hesap yönetimi ve Cloudflare DNS |
| [Web](../www/src/Module/AiAssistant/Capability/Web/) | Site ve alt alan hedefi, dosya işlemleri ve açılış sayfası şablonları |

### Ortak altyapı

[AiAssistant modülündeki](../www/src/Module/AiAssistant/) diğer klasörler yeteneklerin ortak kullandığı işlevleri içerir.

| Klasör | Sorumluluk |
|---|---|
| `Action` | Plan oluşturma, parametre doğrulama, risk, önizleme, onaylı adımları çalıştırma ve geri alma |
| `Chat` | Şifreli bağlantılar ve sohbet geçmişi |
| `Controller/Web` | Sohbet istekleri, CSRF denetimleri, yanıt akışı ve onaylar |
| `Platform` | Sistem servisleri, web sunucusu ve günlüklere erişim arayüzü |
| `Provider` | Model bağlantıları, akış protokolü, model talimatları ve yedek sağlayıcı |
| `Security` | Asistan erişimi, yetki grupları, kullanım sınırları ve denetim kayıtları |

Arayüz şablonları `www/templates/web/AiAssistant/`, tasarım `www/public/assets/assistant.css` ve tarayıcı davranışları `www/public/assets/js/assistant.js` içindedir.

## Testler

www dizininde aşağıdaki komutlar canlı anahtar olmadan çalışır. HTTP testi bellek içi SQLite üzerinde tüm migration zincirini, oturum, yetki, CSRF, site seçimi ve metin çıktısını denetler.

```sh
php vendor/bin/simple-phpunit tests/Unit/Module/AiAssistant
php tests/Integration/AiAssistant.php
```

Canlı sağlayıcı yanıtı, modelin hesapta kullanılabilirliği ve NGINX değişiklikleri bu testlerin kapsamı dışındadır.
