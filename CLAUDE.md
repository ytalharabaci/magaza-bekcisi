# Kepenkale Mağaza Bekçisi

WordPress plugin for WooCommerce stores that sell only in Turkey. Blocks sign-ins, orders or the whole site for visitors from abroad, and limits login and order attempts. Goal: publish on WordPress.org under the slug `kepenkale-store-guard`.

The owner writes Turkish: answer in plain Turkish. The plugin is in Turkish only: write screen texts in Turkish directly in the code, inside `__()`. Code, comments, commit messages and `readme.txt` are in English. `README.md` is in Turkish.

## Layout

| File | Job |
|---|---|
| `kepenkale-store-guard.php` | Header, constants, starts the classes |
| `includes/class-kepenkale-settings.php` | Defaults, sanitizing, Settings > Kepenkale screen |
| `includes/class-kepenkale-visitor.php` | Visitor IP (Cloudflare aware) and country |
| `includes/class-kepenkale-requests.php` | Whole-site rule, requests per minute, exempt paths |
| `includes/class-kepenkale-login.php` | Sign-in rules and locks |
| `includes/class-kepenkale-orders.php` | Order rules: classic checkout, Store API, pay page |
| `includes/class-kepenkale-hardening.php` | XML-RPC, application passwords, user names, code editor, security headers |
| `includes/class-kepenkale-files.php` | `.htaccess` rules for critical files, file check |
| `includes/class-kepenkale-alerts.php` | E-mails to the owner: sign-ins, managers, payment and site settings |
| `data/` | IP lists of Turkey and of the search engines. Generated, do not edit |
| `configs/` | Generic server examples for the owner. Not read by the plugin, not in the package |
| `bin/guvenlik-kontrol.mjs` | Checks a live site from outside, read-only |
| `tests/` | Tests against a throwaway WordPress in Docker (Apache and MariaDB). `mu-plugins/lab.php` lets them choose the visitor address and move time. Not in the package |

## Rules

- Never call an external service at run time. The IP lists ship with the plugin. No DNS lookups either, they send visitor addresses out: search engines are known from `data/search-engine-ip-ranges.php`. Requests to the site itself are fine (`Kepenkale_Files` tests its rules that way).
- Unknown country means let the visitor through. A wrong block costs a sale.
- Nothing is closed by country by default, the owner turns it on.
- Payment and shipping callbacks (`wc-api`, PayTR, iyzico, Geliver) must never be blocked or counted.
- Never trust a forwarding header unless the connection comes from that proxy.
- Prefixes: classes `Kepenkale_`, hooks and options `kepenkale`, transients `kepenkale_`. The text domain is `kepenkale-store-guard`.
- English name (plugin header and `readme.txt`): "Kepenkale Store Guard for WooCommerce". Turkish name (screen title, `README.md`, banner): "Kepenkale Mağaza Bekçisi". Short name in menus and e-mails: "Kepenkale".
- Never leave a broken `.htaccess`: test after writing, restore on failure, touch only our own block. It goes on top, but never promise whose rule wins: that depends on the directives. Do not add what is already there (headers, HTML uploads in use).
- Never request a PHP file found by the file check, that would run it.
- Alert e-mails never contain setting values of payment methods, they may be secret keys.
- Alerts about our own rules compare the settings at the start and the end of a request: saving is nested when file protection fails.
- Escape on output, sanitize on input, check nonce and capability for every action.
- Count visitors only with `Kepenkale_Visitor::counter_id()`: it groups IPv6 networks and is empty behind a proxy that hides visitors. A count runs from the first attempt, it is never extended.
- Read and write a count between `Kepenkale_Visitor::hold()` and `release()`, and read it only once in a request: requests sent together must not see the same old count.
- WordPress ignores the case of REST routes, so match them with the `i` flag.
- Nothing specific to one store (phone, e-mail, brand) belongs here.

## Commands

```sh
node bin/update-ip-list.mjs       # refresh both IP lists
git archive --format=zip --prefix=kepenkale-store-guard/ -o kepenkale-store-guard.zip HEAD
node --test "tests/*.test.mjs"     # all tests, each file starts its own site, needs Docker and Node 22
npx @wp-playground/cli server --auto-mount --login   # local WordPress with the plugin
```

Version is written in three places: plugin header, `KEPENKALE_VERSION`, `Stable tag` in `readme.txt`. Add a changelog entry too.

## To do

### Before using it on the first store
- [ ] Try on a live store: sign-in, order with PayTR in test mode, Geliver, alert e-mail
- [ ] Try from a foreign connection (VPN): sign-in and order are refused, products open
- [ ] Change the PayTR and iyzico settings and see whether the alert arrives. If not, add their option names to `kepenkale_watched_options`
- [ ] Try file protection on the live host (LiteSpeed)
- [ ] Turn on security headers and pay by card, then decide whether they join the recommended settings
- [ ] Then turn the latest prerelease into a normal release

### Before submitting to WordPress.org
- [x] `readme.txt` must be in English. No rule found against Turkish screen texts, reviewers may still ask for English
- [x] Plugin Check runs on GitHub Actions for every change
- [x] Confirm the WordPress.org user name in `Contributors` in `readme.txt`
- [ ] Turn on two-factor sign-in for the WordPress.org account
- [x] Icon, banner and screenshots are in `.wordpress-org/`. Icon and banner are drawn by `.wordpress-org/source/build.mjs` (all go to the SVN `assets` folder, not in the plugin)
- [x] Automated tests for order rules, locks and the whole-site rule, run by GitHub Actions

### Later
- [ ] Refresh the IP lists with a scheduled GitHub Action every three months
- [ ] Show a warning when the IP list is more than a year old
- [ ] A list of recently blocked attempts on the settings screen
- [ ] Let the owner allow more countries than Turkey (needs a wider IP list)
