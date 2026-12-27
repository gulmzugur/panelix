# HTTP API ve dağıtım webhook’u

[Panelix belgeleri](readme.md) / [Komutlar ve entegrasyonlar](readme.md#komutlar-ve-entegrasyonlar)

## Bağlantı bilgileri

[OpenAPI 3.0.3](openapi.yml) istek ve yanıt alanlarını, hata kodlarını ve kimlik başlıklarını tanımlar. Sunucu adresi olarak panelin HTTPS adresini kullanın. Aşağıdaki komutlar sunucuda ve istemcide ayrı ayrı çalışır.

## Anahtar oluşturma ve ilk istek

```bash
cd /opt/panelix/www
sudo -u panelix php bin/console token:add --email=admin@example.org --description=izleme --days=30 --scopes=read
sudo -u panelix php bin/console token:list
```

Yeni anahtarlar /tokens ekranında maskelenir. Geçerli anahtarınızı bu ekrandaki Kopyala düğmesiyle alabilirsiniz. İstemcide `PANELIX_KEY` değişkenini gizli değer kaynağından doldurun. Anahtarı iptal etmek için `token:list` çıktısının ilk sütunundaki UUID’yi `token:revoke --token=ANAHTAR_UUID` komutuna verin. Kendi anahtarlarınızı paneldeki `/tokens` sayfasından da iptal edebilirsiniz.

`--days` için 1–3650 arasında gün sayısı veya süresiz erişim için `0` kullanın. `--scopes` için `read`, `write` veya `admin` belirtin. Süre belirtilmezse anahtar süresiz, kapsam belirtilmezse tam yetkili olur.

```bash
curl --fail-with-body -H "X-API-KEY: $PANELIX_KEY" https://panel.example.org:8443/api/domains
```

> **Erişim sunucu genelindedir.** Hesap filtresi tek başına anahtarın erişim kapsamını daraltmaz. `read` günlükleri ve süreç bilgilerini de okuyabilir. `write` okumayı, `admin` her iki düzeyi kapsar. Web oturumunun IP sınırlaması API ve webhook için uygulanmaz.

## REST işlemleri

API v2 kaynakları `uuid` alanıyla tanımlar. Docker, veritabanı ve FTP listelerinde domainUuid ve accountUuid sahipliği gösterir. Siteye bağlanmamış container için ikisi de null döner. FTP oluştururken isteğe bağlı accountUuid gönderildiğinde domainName aynı hesaba ait olmalıdır. Bu alan sunucu kapsamındaki API anahtarını hesap kapsamına daraltmaz. SSH kullanıcısı oluştururken `GET /api/accounts` yanıtındaki `uuid` değerini `accountUuid` olarak gönderin. Sayısal `accountId` kabul edilmez. Dağıtım webhooku `deploymentUuid` döndürür. Mevcut istemcilerin bu alanları güncellemesi gerekir.

Tüm yollar `/api` ile başlar. GET için `read`, POST ve DELETE için `write` gerekir.

| Yöntem | Yol | Sonuç |
| --- | --- | --- |
| GET | `/accounts` | `accounts` içinde hesap adı ve UUID |
| GET | `/domains`, `/databases`, `/docker/containers` | Siteler doğrudan dizi, diğerleri `databases` ve `containers` içinde |
| GET, POST | `/ftp/users`, `/ssh/users` | Liste veya JSON ile oluşturma (201). FTP için `domainName`, `userName`, `password` gerekir. SSH için `accountUuid`, `userName` gerekir. |
| DELETE | `/ftp/users/{user}`, `/ssh/users/{user}` | Kullanıcının UUID v4 değeriyle sistem kullanıcısını ve panel kaydını siler |
| GET | `/monitoring/latest`, `/monitoring/processes` | Son örnekler ve CPU sırasına göre en fazla on süreç |
| GET | `/monitoring/domains` | Site UUID’si (`uuid`), hesap UUID’si (`accountUuid`), hesap adı (`account`), CPU, bellek, süreç sayısı ve örnek zamanı |
| GET, POST | `/monitoring/speedtest` | Son ölçümü oku veya yeni ağ testi çalıştırıp kaydet |
| GET | `/system/info`, `/services/status` | Sistem bilgileri ve servis durumları |
| GET | `/logs/system/{log}/tail`, `/account/{account}/domain/{domain}/logs/{type}/tail` | `?offset=0` ile başlayın, sonraki çağrıda dönen bayt konumunu kullanın. Yanıt başına en fazla 256 KiB okunur |

Kayıt bulunmayan metrikler `null` döner. CPU yüzdesini `cpu.value`, kullanılan bellek ve disk alanını bayt olarak `memory.used` ve `disk.used` alanlarından okuyun. Yük ortalamaları `load1`, `load5` ve `load15` alanlarındadır. `network.rxBytes` ve `network.txBytes` birikimli sayaçlardır. Eksik ölçümü sıfır kabul etmeyin.

Hız testi `downloadBps` ve `uploadBps` alanlarında saniyede bit, `downloadMbps` ve `uploadMbps` alanlarında saniyede megabit döndürür. Süreç listesindeki `command` çalıştırılabilir dosyanın adıdır. Komut satırı argümanları paylaşılmaz.

## Hata yanıtları

Eksik veya geçersiz anahtar 401, yetersiz kapsam 403, geçersiz kullanıcı girdisi 400, bulunamayan kayıt 404, yinelenen kullanıcı 409 üretebilir. Symfony hata sayfaları HTML olabilir. Oluşturmada kayıt sistem işlemi öncesinde yazıldığı için bir sunucu hatasından sonra yeniden denemeden önce listeyi ve sistem durumunu kontrol edin.

## Dağıtım webhooku

Daha önce sayısal kimlikle kaydedilmiş GitHub veya GitLab webhook adreslerini sitenin dağıtım ekranında gösterilen yeni adresle değiştirin. Eski adresler yönlendirilmez.

`POST /webhook/{provider}/{key}` yolunda `key` DeploySettings kaydının UUID v4 değeridir. Otomatik dağıtımı açın, sağlayıcı ve depo ile dalı eşleştirin, iki tarafta aynı webhook sırrını tanımlayın. Gövde en fazla 2 MiB olabilir.

- GitHub için `X-GitHub-Event: push`, `X-Hub-Signature-256` ve `repository.full_name` kullanılır. İmza ham gövde üzerinden hesaplanır.
- GitLab için `X-Gitlab-Event: Push Hook`, `X-Gitlab-Token` ve `project.path_with_namespace` kullanılır.

`ref` değeri `refs/heads/<dal>`, `after` sıfırdan farklı 40 küçük onaltılık karakter olmalıdır. Doğrulama başarısızsa 403, eşleşmeyen olayda 202 ve `ignored`, işlenen istekte 200 ile `deploymentUuid` ve `status` döner. Dağıtımın sonucunu `status` ve geçmişten izleyin.

## Oturum tabanlı yollar

`/tokens`, tarayıcının veri istekleri ve `/terminal-ws` bu REST sözleşmesi dışında kalır. Terminalin [tek kullanımlık bilet akışı](security.md) web oturumuna bağlıdır.
