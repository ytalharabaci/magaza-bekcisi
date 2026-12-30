=== Kepenkale Store Guard for WooCommerce ===
Contributors: ytalharabaci
Tags: woocommerce, security, country block, login limit, turkey
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Blocks sign-ins, orders or all visits from outside Turkey. For WooCommerce stores that sell only in Turkey.

== Description ==

Kepenkale is a store guard for WooCommerce stores that sell only in Turkey. You choose what is closed to visitors from abroad:

* Signing in
* Ordering (classic checkout, checkout block and the pay page)
* The whole site

It also limits wrong passwords, order attempts and requests per minute, and e-mails you when a manager signs in from a new network.

**WordPress hardening.** Each of these is a separate setting:

* Close XML-RPC and pingbacks
* Close application passwords
* Hide user names (author pages and the public user list)
* Turn off the theme and plugin code editor, updates keep working
* Send basic security headers (X-Frame-Options, X-Content-Type-Options, Referrer-Policy), leaving out the ones your server already sends

**Critical files.** Finds backups, configuration files and PHP files that are open to the web. If you turn it on, it writes rules to .htaccess that close them, tests the site and takes the rules back if something breaks. On nginx it shows the rules to add by hand.

**Payment settings.** E-mails you when the bank account (IBAN), a payment method, the site address or the administrator address changes, so nobody can quietly redirect your money. You also hear about new plugins and about protections that are switched off.

Nothing is closed by country until you turn it on under Settings > Kepenkale. One button applies the recommended settings.

**No external service.** The country is found with a list of Turkish IP ranges that comes with the plugin. Google, Bing and Yandex crawlers are recognised with a list of their published addresses, also in the plugin. There are no DNS lookups and visitor addresses are never sent anywhere.

**Payments and shipping keep working.** Callbacks from PayTR, iyzico and Geliver and the WooCommerce API are not blocked. You can add other paths.

The settings screen is in Turkish.

This plugin is not affiliated with WooCommerce, PayTR, iyzico, Geliver, FluentSMTP or Cloudflare.

== Frequently Asked Questions ==

= I am abroad and cannot sign in =

Add `define( 'KEPENKALE_ALLOW_FOREIGN', true );` to wp-config.php. Remove it when you are back.

= I am locked out by wrong passwords =

Wait until the lock ends, or add `define( 'KEPENKALE_UNLOCK', true );` to wp-config.php. Remove it after you sign in.

= A customer in Turkey is blocked =

They are most likely using a VPN. The list shows where an address is registered, so an internet provider using addresses registered in another country looks foreign too. Write your phone number in the message for refused orders so they can reach you, or add their address to the allowed list.

= Can a visitor abroad get around it? =

Yes, with a VPN server in Turkey. The plugin removes most automated attacks, it does not replace updates, strong passwords and backups.

= Does it work with Cloudflare? =

Yes. The visitor's real address is read from Cloudflare, only when the connection really comes from Cloudflare. For another reverse proxy use the `kepenkale_ip` filter. If the server sees only an internal address such as 10.0.0.5, country rules and limits do not work and the settings screen says so.

= Does closing the whole site work with a page cache? =

Not completely. Pages already in the cache are served before WordPress starts. Closing sign-in and orders is not affected.

= Can search engines still visit when the whole site is closed? =

Yes, Google, Bing and Yandex. Their addresses come with the plugin and are refreshed with its updates. If a crawler starts using an address that is newer than the list, add it to the allowed list.

= The alert e-mails do not arrive =

Install and set up an SMTP plugin such as FluentSMTP. Alerts are sent with the WordPress mail function, so the SMTP plugin delivers them and decides the sender address. Without one, they leave directly from the web server and may land in spam or get lost. Everything else in the plugin works without it.

= Does it change my files? =

Only when you turn on file protection. It adds a block marked "Kepenkale" to .htaccess in the site folder and in the uploads folder, and removes it when you turn the setting off or deactivate the plugin. The block is placed at the top of the file and your own rules are not changed. When both speak about the same file, which one applies depends on the directives and on the server, so check your own rules after turning it on. The check itself never changes or deletes a file.

= Are all payment setting changes noticed? =

Changes made through WordPress are. A change made directly in the database is not. For a payment plugin that keeps its settings under its own name, use the `kepenkale_watched_options` filter.

= Which data is stored? =

IP addresses are used only as short-lived hashed counters. For managers, a hash of the first part of the address is kept to recognise new networks. Both are personal data under KVKK and GDPR, so mention them in your privacy policy.

== Screenshots ==

1. Rules for visitors from abroad, and the button that applies the recommended settings.
2. WordPress hardening, file protection and alert settings.
3. The file check lists backups and configuration files that are open to the web.

== Changelog ==

= 1.3.0 =
* The plugin has a new name: Kepenkale Store Guard for WooCommerce. It installs as a new plugin. Deactivate and delete the old one first, then choose your settings again. The constants in wp-config.php now start with `KEPENKALE_`.
* Privacy: search engines are recognised with a list that comes with the plugin. Before, the address of a visitor calling itself a search engine was looked up in DNS.
* The description of the .htaccess rules no longer promises that your own rules always win.

= 1.2.1 =
* Security: passwords, orders and requests sent at the same moment are all counted. Before, some of them could get past the limits.

= 1.2.0 =
* New: the checkout block tells shoppers abroad that orders are closed before they fill in the form.
* New: e-mail when a plugin or theme is installed, when a rule is switched off or gets a new exception, and when this plugin is deactivated.
* New: the file check also finds backups, logs and archives in the uploads folder and in the folders of backup plugins.
* New: after an update the .htaccess rules are renewed by themselves. If the new rules do not work the old ones stay.
* New: `KEPENKALE_UNLOCK` in wp-config.php lets an owner in who is locked out by wrong passwords.
* Fix: hiding user names now also covers feeds and the comments and reviews written by members.

= 1.1.3 =
* Security: orders from abroad could get past the rule by writing the checkout address in capital letters.
* Security: signing in to a customer account no longer clears the wrong passwords tried on another account.
* Security: IPv6 visitors are counted by network, changing the address inside it no longer avoids the limits.
* Security: the comment form could borrow the exemption of a payment address when the whole site is closed abroad.
* Fix: order attempts and wrong passwords are counted from the first one. Shoppers sharing one mobile address are no longer refused because the count never ended.
* Fix: visitors behind a proxy that hides their address no longer share one limit. The settings screen warns about it.

= 1.1.2 =
* Fix: the file check no longer shows an old result after file protection is turned on or off.

= 1.1.1 =
* Alert e-mails now say that they come from Kepenkale and link to the settings.

= 1.1.0 =
* New: finds exposed backups and configuration files, and can close them with server rules.
* New: button that sends a test alert e-mail.
* New: can turn off the theme and plugin code editor.
* New: can send basic security headers, leaving out the ones your server already sends.
* New: e-mail when the bank account, a payment method, the site address or the alert settings change.
* Fix: the sign-in rule now also covers application passwords.
* Fix: customers can no longer read the list of user names.
* Fix: a posted route can no longer borrow the exemption of a payment address.
* The plugin is now in Turkish only.

= 1.0.0 =
* First version.
