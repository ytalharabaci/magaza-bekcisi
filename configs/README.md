# Örnek sunucu ayarları

Eklentinin yapmadığı, isteğe bağlı ayarlar. Eklenti bu klasörü okumaz ve bu dosyalar eklenti paketine girmez.

| Dosya | Nereye | Ne yapar |
|---|---|---|
| `root.htaccess` | Sitenin `.htaccess` dosyası, `# BEGIN WordPress` satırının üstü | HTTPS yönlendirmesi, WordPress iç klasörleri, sıkıştırma, tarayıcı önbelleği |
| `domain-redirect.htaccess` | İkinci alan adının klasörü | Eski ya da ikinci alan adını asıl siteye yönlendirir |
| `wp-config-snippets.php` | `wp-config.php` | Bellek, cron, güncelleme ve hata günlüğü ayarları |

Kritik dosyalar, `uploads` klasörü ve XML-RPC için kural burada yok. Onları **Ayarlar > Mağaza Bekçisi > Kritik dosyalar** yazar.

## Eklemeden önce

1. Sunucudaki dosyanın yedeğini bilgisayarınıza indirin. Yedeği site klasöründe bırakmayın.
2. `example.com.tr` yazan yerleri kendi alan adınızla değiştirin.
3. Aynı ayar dosyada zaten varsa ikinci kez eklemeyin.
4. Kaydettikten sonra ana sayfayı, bir ürünü ve ödeme adımını deneyin.
5. Dışarıdan denetleyin: `node bin/guvenlik-kontrol.mjs https://www.example.com.tr`
