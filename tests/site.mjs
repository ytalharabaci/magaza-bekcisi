// Starts a throwaway WordPress in Docker (Apache and MariaDB) with this plugin, and talks to it.
import { spawnSync } from 'node:child_process';
import http from 'node:http';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

const WORDPRESS = process.env.WORDPRESS_IMAGE || 'wordpress:7.2-php8.3-apache';
const DATABASE = 'mariadb:11';
const WP_CLI = 'wordpress:cli';
const ROOT = fileURLToPath(new URL('..', import.meta.url));
// Another folder, to test a released version.
const PLUGIN = process.env.PLUGIN_DIR || ROOT;
let name;
let port;
let product;

export const request = (path, { ip = '78.160.0.1', settings = {}, headers = {}, body, method } = {}) =>
  new Promise((done, fail) => {
    const req = http.request({
      host: '127.0.0.1', port, path, method: method || (body === undefined ? 'GET' : 'POST'), timeout: 120000,
      headers: { 'X-Lab-IP': ip, 'X-Lab-Settings': encodeURIComponent(JSON.stringify(settings)), ...(body === undefined ? {} : { 'Content-Length': Buffer.byteLength(body) }), ...headers },
    }, (res) => {
      const parts = [];
      res.on('data', (part) => parts.push(part));
      res.on('end', () => done({ status: res.statusCode, headers: res.headers, text: Buffer.concat(parts).toString() }));
    });
    req.on('timeout', () => req.destroy(new Error(`No answer: ${path}`)));
    req.on('error', fail);
    req.end(body);
  });

const docker = (...args) => {
  const { status, stdout, stderr } = spawnSync('docker', args, { encoding: 'utf8' });
  if (status !== 0) throw new Error(`docker ${args.slice(0, 2).join(' ')}: ${stderr || stdout || 'is Docker running?'}`);
  return stdout.trim();
};

/** Remove only what this test file created. */
export const stop = () => {
  spawnSync('docker', ['rm', '--force', '--volumes', name, `${name}-db`]);
  spawnSync('docker', ['network', 'rm', name]);
};

/**
 * @param {'plain'|'shop'} kind Shop has WooCommerce and is slower.
 * @param {number} at Port, one for each test file: node runs the files side by side.
 */
export const start = async (kind, at) => {
  port = at + Number(process.env.PORT_OFFSET || 0);
  name = `kepenkale-test-${port}`;
  stop();
  docker('network', 'create', name);
  docker('run', '--detach', '--name', `${name}-db`, '--network', name, '--tmpfs', '/var/lib/mysql',
    '-e', 'MARIADB_DATABASE=wp', '-e', 'MARIADB_USER=wp', '-e', 'MARIADB_PASSWORD=wp', '-e', 'MARIADB_RANDOM_ROOT_PASSWORD=1', DATABASE);
  const env = Object.entries({
    WORDPRESS_DB_HOST: `${name}-db`, WORDPRESS_DB_USER: 'wp', WORDPRESS_DB_PASSWORD: 'wp', WORDPRESS_DB_NAME: 'wp',
    WORDPRESS_CONFIG_EXTRA: "define( 'KEPENKALE_LAB', true ); define( 'DISABLE_WP_CRON', true );",
  }).flatMap(([key, value]) => ['-e', `${key}=${value}`]);
  // Apache listens on the outside port too, so the site can reach itself under its own address.
  // No name server: the plugin has to work without looking anything up.
  docker('run', '--detach', '--name', name, '--network', name, '--dns', '127.0.0.1', '--publish', `127.0.0.1:${port}:${port}`, ...env,
    '--mount', `type=bind,source=${PLUGIN},target=/var/www/html/wp-content/plugins/kepenkale-store-guard,readonly`,
    '--mount', `type=bind,source=${join(ROOT, 'tests', 'mu-plugins')},target=/var/www/html/wp-content/mu-plugins,readonly`,
    '--entrypoint', 'sh', WORDPRESS, '-c', `echo 'Listen ${port}' >> /etc/apache2/ports.conf && sed -i 's/:80>/:80 *:${port}>/' /etc/apache2/sites-enabled/000-default.conf && exec docker-entrypoint.sh apache2-foreground`);
  try {
    docker('run', '--rm', '--network', name, '--volumes-from', name, '--user', '33:33', '-e', 'HOME=/tmp', ...env, WP_CLI, 'sh', '-ec', `
      wp() { php -d memory_limit=512M /usr/local/bin/wp "$@"; }
      i=0; until [ -f wp-config.php ] && wp db query 'SELECT 1' --skip-ssl >/dev/null 2>&1; do i=$((i+1)); [ $i -lt 90 ] || { wp db query 'SELECT 1' --skip-ssl; exit 1; }; sleep 1; done
      wp core install --url=http://127.0.0.1:${port} --title=Deneme --admin_user=admin --admin_password=yonetici-sifre --admin_email=admin@example.com --skip-email
      ${kind === 'shop' ? 'wp plugin install woocommerce --activate; wp plugin list' : '' /* WooCommerce ends the first command after its installation. */}
      wp plugin activate kepenkale-store-guard
      wp plugin is-active kepenkale-store-guard
      wp eval 'kepenkale_lab_setup();'`);
    product = JSON.parse((await request('/?lab=ready')).text).product;
  } catch (error) {
    const log = spawnSync('docker', ['logs', '--tail', '30', name], { encoding: 'utf8' });
    stop();
    throw new Error(`The test site did not start: ${error.message}\n${log.stdout}${log.stderr}`);
  }
};

/** Run PHP inside the site. @returns {Promise<any>} what the code returns */
export const php = async (code, options = {}) => {
  const { status, text } = await request('/?lab=php', { ...options, headers: { 'Content-Type': 'text/plain', ...options.headers }, body: code });
  try {
    return JSON.parse(text).result;
  } catch {
    throw new Error(`Unexpected answer ${status}: ${text.slice(0, 1000)}`);
  }
};

/** Change saved settings. */
export const save = (settings, options) => php(`update_option( 'kepenkale', array_merge( Kepenkale_Settings::all(), json_decode( '${JSON.stringify(settings)}', true ) ) ); return Kepenkale_Settings::all();`, options);

/** E-mails since the last call, as one text. */
export const mails = async () => (await php("$mails = get_option( 'lab_mails', array() ); delete_option( 'lab_mails' ); return $mails;")).join('\n=====\n');

/** Run something many times at once. @returns {Promise<Record<string, number>>} how often each result came */
export const atOnce = async (times, run) => {
  const seen = {};
  for (const result of await Promise.all(Array.from({ length: times }, (_, i) => run(i)))) seen[result] = (seen[result] || 0) + 1;
  return seen;
};

/** Let time pass for one visitor. */
export const later = async (minutes, { ip }) => {
  const { text } = await request(`/?lab=later&seconds=${minutes * 60}`, { ip });
  if (!(JSON.parse(text).moved > 0)) throw new Error(`Nothing was stored for ${ip}: ${text.slice(0, 500)}`);
};

const form = (fields) => new URLSearchParams(fields).toString();
const FORM = { 'Content-Type': 'application/x-www-form-urlencoded' };

/** @returns {Promise<'in'|'wrong'|'locked'|'closed'>} and the cookies as a second value */
export const signIn = async (log, pwd, options = {}) => {
  const res = await request('/wp-login.php', { ...options, headers: { ...options.headers, ...FORM, Cookie: 'wordpress_test_cookie=WP%20Cookie%20check' }, body: form({ log, pwd, testcookie: 1 }) });
  const cookie = (res.headers['set-cookie'] || []).map((line) => line.split(';')[0]).join('; ');
  if (res.status === 302) return ['in', cookie];
  if (res.status === 403) return ['closed'];
  if (res.text.includes('Çok fazla hatalı şifre')) return ['locked'];
  if (res.text.includes('Kullanıcı adı veya şifre hatalı')) return ['wrong'];
  throw new Error(`Unexpected sign-in answer ${res.status}: ${res.text.slice(0, 500)}`);
};

export const comment = (path, options) =>
  request(path, { ...options, headers: { ...options.headers, ...FORM }, body: form({ comment: `deneme ${Math.random()}`, author: 'x', email: 'x@example.com', comment_post_ID: 1, comment_parent: 0 }) });

const ADDRESS = { first_name: 'A', last_name: 'B', address_1: 'X 1', city: 'Kadikoy', state: 'TR34', postcode: '34000', country: 'TR', email: 'a@example.com', phone: '5550000000' };
const ORDER = JSON.stringify({ billing_address: ADDRESS, shipping_address: ADDRESS, payment_method: 'bacs' });
const JSON_TYPE = { 'Content-Type': 'application/json' };

/** One order attempt without a cart: enough to be counted, no order is made. */
export const attemptOrder = async (options, route = 'checkout') => {
  const { status, text } = await request(`/wp-json/wc/store/v1/${route}`, { ...options, headers: { ...options.headers, ...JSON_TYPE }, body: ORDER });
  if (text.includes('"kepenkale_order_refused"')) return 'refused';
  // WooCommerce itself stops the attempt after our check.
  if (text.includes('"woocommerce_rest_missing_nonce"')) return 'passed';
  throw new Error(`Unexpected order answer ${status}: ${text.slice(0, 500)}`);
};

/** The checkout page of a visitor with a product in the cart. */
export const checkoutPage = async (options) => {
  const added = await request(`/?add-to-cart=${product}`, options);
  const Cookie = (added.headers['set-cookie'] || []).map((line) => line.split(';')[0]).join('; ');
  return (await request('/checkout/', { ...options, headers: { Cookie } })).text;
};

/** A complete order. @returns {Promise<number|string>} order number or error code */
export const order = async (options) => {
  const cart = await request('/wp-json/wc/store/v1/cart', options);
  const headers = { ...JSON_TYPE, Nonce: cart.headers.nonce, 'Cart-Token': cart.headers['cart-token'] };
  const added = await request('/wp-json/wc/store/v1/cart/add-item', { ...options, headers, body: JSON.stringify({ id: product, quantity: 1 }) });
  if (added.status !== 201) throw new Error(`Not added to the cart: ${added.status} ${added.text.slice(0, 500)}`);
  const { order_id: id, code } = JSON.parse((await request('/wp-json/wc/store/v1/checkout', { ...options, headers, body: ORDER })).text);
  return id || code;
};
