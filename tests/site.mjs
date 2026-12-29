// Starts a throwaway WordPress with WooCommerce and this plugin, and talks to it.
import { spawn, spawnSync } from 'node:child_process';
import http from 'node:http';
import { fileURLToPath } from 'node:url';

const CLI = '@wp-playground/cli@3.1.73';
const ROOT = fileURLToPath(new URL('..', import.meta.url));
const WINDOWS = process.platform === 'win32';
let server;
let port;
let product;

export const request = (path, { ip = '78.160.0.1', settings = {}, headers = {}, body, method } = {}) =>
  new Promise((done, fail) => {
    const req = http.request({
      host: '127.0.0.1', port, path, method: method || (body === undefined ? 'GET' : 'POST'), timeout: 120000,
      headers: { 'X-Lab-IP': ip, 'X-Lab-Settings': JSON.stringify(settings), ...(body === undefined ? {} : { 'Content-Length': Buffer.byteLength(body) }), ...headers },
    }, (res) => {
      const parts = [];
      res.on('data', (part) => parts.push(part));
      res.on('end', () => done({ status: res.statusCode, headers: res.headers, text: Buffer.concat(parts).toString() }));
    });
    req.on('timeout', () => req.destroy(new Error(`No answer: ${path}`)));
    req.on('error', fail);
    req.end(body);
  });

/**
 * @param {'plain'|'shop'} kind Shop has WooCommerce and is slower.
 * @param {number} at Port, one for each test file: node runs the files side by side.
 */
export const start = async (kind, at) => {
  port = at + Number(process.env.PORT_OFFSET || 0);
  let log = '';
  // One worker: SQLite loses writes that arrive together.
  server = spawn(`npx --yes ${CLI} server --port=${port} --workers=1 --define-bool DISABLE_WP_CRON true --blueprint=tests/${kind}.json --mount=.:/wordpress/wp-content/plugins/magaza-bekcisi --mount=./tests/mu-plugins:/wordpress/wp-content/mu-plugins`,
    { cwd: ROOT, shell: true, detached: !WINDOWS });
  for (const stream of [server.stdout, server.stderr]) stream.on('data', (part) => { log += part; });
  const end = Date.now() + 240000;
  while (Date.now() < end && server.exitCode === null) {
    const { text } = await request('/?lab=ready').catch(() => ({}));
    if (text?.startsWith('{"ready":true')) {
      product = JSON.parse(text).product;
      return;
    }
    await new Promise((next) => { setTimeout(next, 1000); });
  }
  stop();
  throw new Error(`The test site did not start:\n${log.slice(-3000)}`);
};

export const stop = () => {
  if (server.exitCode !== null) return;
  if (WINDOWS) spawnSync('taskkill', ['/pid', String(server.pid), '/T', '/F']);
  else process.kill(-server.pid);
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
  const res = await request('/wp-login.php', { ...options, headers: { ...FORM, Cookie: 'wordpress_test_cookie=WP%20Cookie%20check' }, body: form({ log, pwd, testcookie: 1 }) });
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
  const { status, text } = await request(`/wp-json/wc/store/v1/${route}`, { ...options, headers: JSON_TYPE, body: ORDER });
  if (text.includes('"magaza_bekcisi_order_refused"')) return 'refused';
  // WooCommerce itself stops the attempt after our check.
  if (text.includes('"woocommerce_rest_missing_nonce"')) return 'passed';
  throw new Error(`Unexpected order answer ${status}: ${text.slice(0, 500)}`);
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
