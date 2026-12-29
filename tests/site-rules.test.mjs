import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { comment, request, signIn, start, stop } from './site.mjs';

before(() => start('plain', 9419), { timeout: 250000 });
after(() => stop());

const abroad = { ip: '8.8.8.8', settings: { foreign_site: 1, exempt_paths: '/acik/' } };

for (const path of ['/wp-comments-post.php', '/wp-comments-post.php?wc-api=x', '/wp-comments-post.php?rest_route=/wc/v3/x']) {
  test(`${path} is closed abroad`, async () => {
    assert.equal((await comment(path, abroad)).status, 403);
  });
}

for (const address of ['/wc-api/../wp-comments-post.php', '/wc-api/%2e%2e/wp-comments-post.php', '/acik/../wp-comments-post.php']) {
  test(`${address} is closed abroad`, async () => {
    assert.equal((await comment('/wp-comments-post.php', { ...abroad, headers: { 'X-Lab-URI': address } })).status, 403);
  });
}

for (const path of ['/?wc-api=wc_gateway_paytr', '/wc-api/wc_gateway_paytr/', '/index.php?wc-api=wc_gateway_paytr', '/wp-json/wc/v3/products', '/?rest_route=/wc/v3/products', '/wp-json/iyzico/v1/webhook/x', '/acik/servis/']) {
  test(`${path} stays open abroad`, async () => {
    const { status, text } = await request(path, { ...abroad, headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'status=success' });
    assert.notEqual(status, 403, text.slice(0, 300));
    assert.doesNotMatch(text, /yalnızca Türkiye/);
  });
}

for (const [ip, last] of [['78.160.4.1', 429], ['10.0.0.7', 200]]) {
  test(`the third request in a minute gets ${last} (${ip})`, async () => {
    const options = { ip, settings: { rate_turkey: 1 } };
    // Three and not two: the minute may change in between.
    const seen = [];
    for (let i = 0; i < 3; i++) seen.push((await request('/?s=x', options)).status);
    assert.equal(Math.max(...seen), last);
  });
}

for (const [ip, expected] of [['10.0.0.8', true], ['78.160.4.8', false]]) {
  test(`the settings screen ${expected ? 'warns' : 'does not warn'} about an internal address (${ip})`, async () => {
    const [, Cookie] = await signIn('admin', 'yonetici-sifre', { ip });
    const { text } = await request('/wp-admin/options-general.php?page=magaza-bekcisi', { ip, headers: { Cookie } });
    assert.match(text, /Bağlantınız/);
    assert.equal(text.includes('gerçek IP adresini göremiyor'), expected);
  });
}
