# Mağaza Bekçisi

Yalnızca Türkiye'ye satış yapan WooCommerce mağazaları için açık kaynaklı güvenlik eklentisi. Yurt dışından girişi, siparişi ya da isterseniz tüm siteyi kapatır.

*English: a WooCommerce security plugin that blocks sign-ins, orders or all visits from outside Turkey. See [readme.txt](readme.txt).*

## Ne yapar?

- **Yurt dışı kuralları:** giriş, sipariş ve tüm site ayrı ayrı kapatılabilir.
- **Sınırlar:** hatalı şifre, sipariş denemesi ve dakikadaki istek sayısı.
- **WordPress:** XML-RPC'yi ve uygulama şifrelerini kapatır, kullanıcı adlarını gizler.
- **Uyarılar:** yeni bir ağdan yönetici girişi olduğunda ya da birine yönetici yetkisi verildiğinde e-posta gönderir.

Ziyaretçinin ülkesini eklentiyle gelen Türkiye IP listesinden (IPv4 ve IPv6) bulur, IP adresini hiçbir dış servise göndermez. PayTR, iyzico, Geliver ve WooCommerce API bağlantıları engellenmez.

## Kurulum

1. [Releases](https://github.com/ytalharabaci/magaza-bekcisi/releases) sayfasından `magaza-bekcisi.zip` dosyasını indirin.
2. WordPress'te **Eklentiler > Eklenti ekle > Eklenti yükle** ile yükleyip etkinleştirin.
3. **Ayarlar > Mağaza Bekçisi** ekranında **Önerilen ayarları uygula** düğmesine basın ya da ayarları tek tek seçin.

Kurulumdan sonra ülkeye göre hiçbir şey kapalı değildir, siz açana kadar kimse engellenmez.

## Panele giremiyorsanız

Yurt dışındaysanız `wp-config.php` dosyasına şu satırı ekleyin, dönünce silin:

```php
define( 'MAGAZA_BEKCISI_ALLOW_FOREIGN', true );
```

## Sınırları

- Türkiye'de VPN kullanan müşteri yurt dışında görünür. Türkiye'deki bir VPN sunucusunu kullanan yabancı ise engellenmez.
- Sayfa önbelleği varsa "tüm site" kuralı önbellekteki sayfaları kapatamaz. Giriş ve sipariş kuralları bundan etkilenmez.
- Ülkesi belirlenemeyen ziyaretçi engellenmez.

## Geliştirme

```sh
node bin/update-ip-list.mjs       # Türkiye IP listesini yeniler
node bin/build-translations.mjs   # çevirileri denetler ve derler
git archive --format=zip --prefix=magaza-bekcisi/ -o magaza-bekcisi.zip HEAD
```

## Lisans

[GPLv2 veya üstü](LICENSE). IP aralıkları RIPE NCC'nin herkese açık kayıt dosyasından üretilir.
