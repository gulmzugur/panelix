# AiAssistant · Panelix 1.1.0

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

HTTPS ve WWW yönlendirmesi, site izolasyonu ve PageSpeed değişiklikleri açık onayla mevcut site ayarları üzerinden uygulanır. Asistan ayrıca en fazla altı adımdan oluşan bir işlem planı sunabilir. Hedefi, adımları ve herkese açık olacak içeriği kontrol edip 15 dakika içinde onaylayın. Onay tek kullanımlıktır. İlk hatada işlem durur ve önceki adımlar korunur.

Örneğin “soon.example.org alan adını statik site olarak ekle ve Yakında sayfası oluştur” isteği yeni site ve index.html adımlarını birlikte önerebilir. Statik veya PHP sitesi, statik alt alan adı, klasör, yeni TXT, MD, JSON dosyası, şablonlu HTML sayfası, veritabanı ve doğrulanmış site yedeği oluşturulabilir. SQL veritabanı istatistikleri yenilenebilir. Mevcut dosyaların üzerine yazılmaz. Günlük incelemesi erişim ve hata kayıtlarından yerel sayımlar üretir.

Root tek adımda Panelix servis listesindeki kurulu bir servisi başlatabilir, durdurabilir, yeniden başlatabilir veya yapılandırmasını yeniden yükleyebilir. İşlemden sonra servis durumu kontrol edilir. Diğer araçlar kayıtları gösterir veya ilgili yönetim ekranına yönlendirir. Serbest komut, dosya içeriği, SQL veya parolalar modele verilmez. Model araç seçmeyebilir. Panelix kaydı ile model önerisini ayrı değerlendirin.

Sağlayıcı akışı destekliyorsa metin parçaları tarayıcıya iletilir. Tamamlanmadan kesilen akışlar kaydedilmez. Özel API, yerel raporlar ve tek parça yanıtlar tarayıcıda kademeli gösterilir.

SQLite içindeki ai_provider ve ai_chat tablolarında anahtar, özel URL, sohbet başlığı ve mesajlar şifrelenir. Bağlantı etiketi, sağlayıcı, model, kapsam ve güncelleme zamanı açık saklanır. Etiketlere gizli bilgi yazmayın. Sunucuya ve APP_SECRET değerine erişebilen kişiler verileri çözebilir. Yedekleri ve anahtarı ayrı koruyun. Yerel silme işlemi sağlayıcıdaki kayıtları ve eski yedekleri kaldırmaz.

Kullanıcı başına 20 bağlantı, 200 sohbet, sohbet başına 50 yanıt ve dakikada 12 model isteği sınırı vardır. Sağlayıcı tarafında ayrıca harcama limiti tanımlayın.

## Testler

www dizininde aşağıdaki komutlar canlı anahtar olmadan çalışır. HTTP testi bellek içi SQLite üzerinde tüm migration zincirini, oturum, yetki, CSRF, site seçimi ve metin çıktısını denetler.

```sh
php vendor/bin/simple-phpunit tests/Unit/Module/AiAssistant
php tests/Integration/AiAssistant.php
```

Canlı sağlayıcı yanıtı, modelin hesapta kullanılabilirliği ve NGINX değişiklikleri bu testlerin kapsamı dışındadır.
