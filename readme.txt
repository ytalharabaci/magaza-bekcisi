=== Mağaza Bekçisi ===
Contributors: ytalharabaci
Tags: woocommerce, security, country block, login limit, turkey
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Blocks sign-ins, orders or all visits from outside Turkey. For WooCommerce stores that sell only in Turkey.

== Description ==

Mağaza Bekçisi ("Store Guard" in Turkish) is for WooCommerce stores that sell only in Turkey. You choose what is closed to visitors from abroad:

* Signing in
* Ordering (classic checkout, checkout block and the pay page)
* The whole site

It also limits wrong passwords, order attempts and requests per minute, hides user names, can close XML-RPC and application passwords, and e-mails you when a manager signs in from a new network.

Nothing is closed by country until you turn it on under Settings > Mağaza Bekçisi. One button applies the recommended settings.

**No external service.** The country is found with a list of Turkish IP ranges that comes with the plugin. Visitor addresses are never sent anywhere.

**Payments and shipping keep working.** Callbacks from PayTR, iyzico and Geliver and the WooCommerce API are not blocked. You can add other paths.

The settings screen is available in Turkish and English.

This plugin is not affiliated with WooCommerce, PayTR, iyzico, Geliver or Cloudflare.

= Türkçe =

Yalnızca Türkiye'ye satış yapan WooCommerce mağazaları içindir. Yurt dışından girişi, siparişi ya da tüm siteyi kapatır. Hatalı şifre ve sipariş denemelerini sınırlar. Ayarlar > Mağaza Bekçisi ekranından yönetilir. Ziyaretçi IP adresini hiçbir dış servise göndermez.

== Frequently Asked Questions ==

= I am abroad and cannot sign in =

Add `define( 'MAGAZA_BEKCISI_ALLOW_FOREIGN', true );` to wp-config.php. Remove it when you are back.

= A customer in Turkey is blocked =

They are most likely using a VPN. Write your phone number in the message for refused orders so they can reach you, or add their address to the allowed list.

= Can a visitor abroad get around it? =

Yes, with a VPN server in Turkey. The plugin removes most automated attacks, it does not replace updates, strong passwords and backups.

= Does it work with Cloudflare? =

Yes. The visitor's real address is read from Cloudflare, only when the connection really comes from Cloudflare. For another reverse proxy use the `magaza_bekcisi_ip` filter.

= Does closing the whole site work with a page cache? =

Not completely. Pages already in the cache are served before WordPress starts. Closing sign-in and orders is not affected.

= Which data is stored? =

IP addresses are used only as short-lived hashed counters. For managers, a hash of the first part of the address is kept to recognise new networks. Both are personal data under KVKK and GDPR, so mention them in your privacy policy.

== Changelog ==

= 1.0.0 =
* First version.
