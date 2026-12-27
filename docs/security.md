# Erişim ve güvenlik

[Panelix belgeleri](readme.md) / [Sunucu yönetimi](readme.md#sunucu-yönetimi)

## Panel oturumu

`www/config/packages/security.yaml` güvenlik duvarlarını ve rol hiyerarşisini tanımlar. `ROLE_SUPER_ADMIN` yönetici, `ROLE_ADMIN` kullanıcı, `ROLE_ACCOUNT_OWNER` hesap üyesi yetkilerini devralır. Hesap bağlamı ve nesne sahipliği için ilgili controller ve erişim denetimlerini de inceleyin. Menü görünürlüğü tek başına yetki kanıtı değildir.

İlk girişte MFA kurulumunu tamamlayın. Otomatik giriş etkin kullanıcıya bağlı, kısa ömürlü tek kullanımlık AccessCode ister. MFA kullananlar normal girişi kullanır. Çıkış CSRF korumalıdır. Oturum dosyaları `www/var/sessions/` altında tutulur.

`PanelAccess` web için IP/CIDR listesi ve boşta kalma süresini uygular. İlk kısıtlamadan önce görünen istemci IP'sini doğrulayın ve ayrı bir yönetim bağlantısı açık tutun. Varsayılan boşta kalma süresi dört saattir. Giriş sınırı ve kurtarma işlemleri [dağıtım notlarında](release.md) yer alır.

## Dış erişim

`/api/` stateless çalışır. `ApiTokenAuthenticator` anahtarın SHA-256 özetini arar, süre, iptal ve kullanıcı durumunu denetler. `ScopeGuard` yöntem bazında kapsamı kontrol eder. Boş kapsam tam erişim sağlar. Hesap ayrımı bekleyen istemcilere sunucu genelinde çalışan anahtar vermeyin. Web IP listesi API ve webhook isteklerini atlar. [API kapsamlarını ve webhook doğrulamasını](api.md) ayrı test edin.

## Terminal ve ayrıcalıklı işlemler

Yönetici veya üst yönetici için üretilen terminal bileti 120 saniye geçerlidir. `scripts/terminal/ticket.php` dosyayı atomik olarak devralıp siler. Yeniden bağlantı yeni bilet gerektirir. Site bileti kullanıcı ve ev dizini denetiminden geçer. Geçersiz site bileti sunucu kabuğuna dönüşmez. Bilet içeren URL'leri günlüklere ve destek kayıtlarına aktarmayın.

Kurucu sistem yardımcılarını root sahipliğine alır. `/etc/sudoers.d/panelix` değişikliklerini `visudo -cf` ile doğrulayın. `www/.env.local`, SQLite kopyaları, SSH anahtarları ve güncelleme anlık görüntülerini erişimi kısıtlı tutun. `APP_SECRET` değişimi kayıtlı entegrasyon ve Redis sırlarının tekrar girilmesini gerektirebilir.

## API anahtarını kopyalama

Panel yeni anahtarların ilk 14 karakterini ve maskeyi gösterir. Anahtar sahibi oturum ve CSRF doğrulaması ile etkin anahtarı tekrar kopyalayabilir. Kopyalama için tutulan şifreli değer iptal sırasında silinir. Süresi dolan anahtarlar kopyalanamaz. Önceden yalnızca özeti kaydedilen anahtarların değeri geri getirilemez.

Şifreli kopyalar için uygulamanın APP_SECRET değeri kullanılır. Veritabanıyla birlikte bu değere de erişen kişiler anahtarları okuyabilir. Yedeklere erişimi sınırlandırın. APP_SECRET değişirse mevcut şifreli kopyalar okunamaz. Özetle kimlik doğrulama çalışmaya devam eder.
