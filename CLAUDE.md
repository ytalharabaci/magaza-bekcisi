# Mağaza Bekçisi

WordPress plugin for WooCommerce stores that sell only in Turkey. Blocks sign-ins, orders or the whole site for visitors from abroad, and limits login and order attempts. Goal: publish on WordPress.org under the slug `magaza-bekcisi`.

The owner writes Turkish: answer in plain Turkish. Code, comments, commit messages and `readme.txt` are in English. `README.md` is in Turkish.

## Layout

| File | Job |
|---|---|
| `magaza-bekcisi.php` | Header, constants, starts the classes |
| `includes/class-magaza-bekcisi-settings.php` | Defaults, sanitizing, Settings > Mağaza Bekçisi screen |
| `includes/class-magaza-bekcisi-visitor.php` | Visitor IP (Cloudflare aware) and country |
| `includes/class-magaza-bekcisi-requests.php` | Whole-site rule, requests per minute, exempt paths |
| `includes/class-magaza-bekcisi-login.php` | Sign-in rules and locks |
| `includes/class-magaza-bekcisi-orders.php` | Order rules: classic checkout, Store API, pay page |
| `includes/class-magaza-bekcisi-hardening.php` | XML-RPC, application passwords, user names |
| `includes/class-magaza-bekcisi-alerts.php` | E-mails to the owner |
| `data/turkey-ip-ranges.php` | Generated, do not edit |

## Rules

- Never call an external service at run time. The IP list ships with the plugin.
- Unknown country means let the visitor through. A wrong block costs a sale.
- Nothing is closed by country by default, the owner turns it on.
- Payment and shipping callbacks (`wc-api`, PayTR, iyzico, Geliver) must never be blocked or counted.
- Never trust a forwarding header unless the connection comes from that proxy.
- Prefixes: classes `Magaza_Bekcisi_`, hooks and options `magaza_bekcisi`, transients `mbekci_`. The text domain is `magaza-bekcisi`.
- The Plugin Name header must stay exactly "Mağaza Bekçisi": WordPress.org builds the slug from it.
- Escape on output, sanitize on input, check nonce and capability for every action.
- Nothing specific to one store (phone, e-mail, brand) belongs here.

## Commands

```sh
node bin/build-translations.mjs   # run after changing any text: fails on missing or unused strings
node bin/update-ip-list.mjs       # refresh the IP list
git archive --format=zip --prefix=magaza-bekcisi/ -o magaza-bekcisi.zip HEAD
npx @wp-playground/cli server --auto-mount --login   # local WordPress with the plugin
```

Version is written in three places: plugin header, `MAGAZA_BEKCISI_VERSION`, `Stable tag` in `readme.txt`. Add a changelog entry too.

## To do

### Before using it on the first store
- [ ] Try on a live store: sign-in, order with PayTR in test mode, Geliver, alert e-mail
- [ ] Try from a foreign connection (VPN): sign-in and order are refused, products open
- [ ] Then publish the first GitHub release with `magaza-bekcisi.zip` (README links to it)

### Before submitting to WordPress.org
- [ ] Run the Plugin Check plugin and fix what it reports
- [ ] Confirm the RIPE NCC terms allow shipping the derived IP list under a GPL-compatible licence
- [ ] Confirm the WordPress.org user name in `Contributors` in `readme.txt`
- [ ] Turn on two-factor sign-in for the WordPress.org account
- [ ] Add screenshots, icon and banner (they go to the SVN `assets` folder, not in the plugin)
- [ ] Add automated tests for IP ranges, order rules and locks, and run them with GitHub Actions

### Later
- [ ] Refresh the IP list with a scheduled GitHub Action every three months
- [ ] Show a warning when the IP list is more than a year old
- [ ] A list of recently blocked attempts on the settings screen
- [ ] Let the owner allow more countries than Turkey (needs a wider IP list)
