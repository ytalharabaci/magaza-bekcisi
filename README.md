# Kepenkale Mağaza Bekçisi

Yalnızca Türkiye'ye satış yapan WooCommerce mağazaları için açık kaynaklı güvenlik eklentisi. Yurt dışından girişi, siparişi ya da isterseniz tüm siteyi kapatır.

*English: a WooCommerce security plugin that blocks sign-ins, orders or all visits from outside Turkey. See [readme.txt](readme.txt).*

## Ne yapar?

- **Yurt dışı kuralları:** giriş, sipariş ve tüm site ayrı ayrı kapatılabilir.
- **Sınırlar:** hatalı şifre, sipariş denemesi ve dakikadaki istek sayısı.
- **WordPress:** XML-RPC'yi ve uygulama şifrelerini kapatır, kullanıcı adlarını gizler.
- **Dosyalar:** açıkta kalan yedekleri, günlükleri, ayar dosyalarını ve yüklemeler klasöründeki PHP dosyalarını bulur. İsterseniz `.htaccess` kurallarıyla kapatır, site bozulursa kuralları geri alır.
- **Uyarılar:** yeni bir ağdan yönetici girişi olduğunda, birine yönetici yetkisi verildiğinde, yeni eklenti ya da tema kurulduğunda, havale hesabı (IBAN) ya da ödeme ayarı değiştiğinde, bir koruma kapatıldığında e-posta gönderir.

Ziyaretçinin ülkesini eklentiyle gelen Türkiye IP listesinden (IPv4 ve IPv6) bulur, IP adresini hiçbir dış servise göndermez. Google, Bing ve Yandex botlarını da eklentiyle gelen listeden tanır. PayTR, iyzico, Geliver ve WooCommerce API bağlantıları engellenmez.

## Kurulum

1. [Releases](https://github.com/ytalharabaci/magaza-bekcisi/releases) sayfasından `kepenkale-store-guard.zip` dosyasını indirin.
2. WordPress'te **Eklentiler > Eklenti ekle > Eklenti yükle** ile yükleyip etkinleştirin.
3. **Ayarlar > Kepenkale** ekranında **Önerilen ayarları uygula** düğmesine basın ya da ayarları tek tek seçin.
4. Uyarı e-postalarının size ulaşması için [FluentSMTP](https://wordpress.org/plugins/fluent-smtp/) gibi bir SMTP eklentisi kurup ayarlayın.

Kurulumdan sonra ülkeye göre hiçbir şey kapalı değildir, siz açana kadar kimse engellenmez.

## Uyarı e-postaları

Eklenti e-postaları WordPress'in kendi gönderme işleviyle yollar, gönderen adresi için ayrı bir ayarı yoktur. FluentSMTP kuruluysa e-postalar onun varsayılan bağlantısından gider. Bağlantıda **Force From Email** açık olsun. Ayar ekranındaki **Deneme e-postası gönder** düğmesiyle uyarıların ulaştığını görebilirsiniz.

SMTP eklentisi yoksa e-postalar doğrudan sunucudan gider, spam klasörüne düşebilir ya da hiç ulaşmayabilir. Eklentinin diğer özellikleri bundan etkilenmez.

## Panele giremiyorsanız

Yurt dışındaysanız `wp-config.php` dosyasına şu satırı ekleyin, dönünce silin:

```php
define( 'KEPENKALE_ALLOW_FOREIGN', true );
```

Hatalı şifre yüzünden kilitlendiyseniz kilidin bitmesini bekleyin ya da şu satırı ekleyin, girince silin:

```php
define( 'KEPENKALE_UNLOCK', true );
```

## Sınırları

- Türkiye'de VPN kullanan müşteri yurt dışında görünür. Türkiye'deki bir VPN sunucusunu kullanan yabancı ise engellenmez.
- IP listesi adresin kayıtlı olduğu ülkeyi gösterir. Başka ülkede kayıtlı bir adresi Türkiye'de kullandıran internet sağlayıcısının müşterisi yurt dışında görünür. Böyle bir müşterinin adresini izin verilenlere ekleyin.
- Sayfa önbelleği varsa "tüm site" kuralı önbellekteki sayfaları kapatamaz. Giriş ve sipariş kuralları bundan etkilenmez.
- Arama motorlarının adres listesi eklenti güncellemeleriyle yenilenir. Listeden sonra kullanılmaya başlanan bir bot adresi, "tüm site" kuralı açıksa engellenir. Böyle bir adresi izin verilenlere ekleyin.
- Ülkesi belirlenemeyen ziyaretçi engellenmez.
- Sunucu ziyaretçilerin gerçek IP adresini göremiyorsa ülke kuralları ve sınırlar çalışmaz, ayar ekranı bunu bildirir.
- nginx sunucularda dosya kurallarını eklenti yazamaz, ayar ekranı elle eklenecek kuralları gösterir.
- Doğrudan veritabanından yapılan ayar değişikliği için uyarı gitmez.

## Geliştirme

```sh
node bin/update-ip-list.mjs       # Türkiye ve arama motoru IP listelerini yeniler
node --test "tests/*.test.mjs"     # testler, Docker'da geçici bir mağaza açar (Docker ve Node 22+)
git archive --format=zip --prefix=kepenkale-store-guard/ -o kepenkale-store-guard.zip HEAD
```

Eklentinin yapmadığı sunucu ayarları için örnekler [configs](configs/) klasöründe. Canlı siteyi dışarıdan denetlemek için: `node bin/guvenlik-kontrol.mjs https://www.example.com.tr`

## Lisans

[GPLv2 veya üstü](LICENSE). IP aralıkları RIPE NCC'nin herkese açık kayıt dosyasından, arama motoru adresleri Google, Bing ve Yandex'in yayımladığı listelerden üretilir.
