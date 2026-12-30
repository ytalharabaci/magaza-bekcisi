import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { atOnce, comment, php, request, signIn, start, stop } from './site.mjs';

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
    assert.equal((await comment(address, abroad)).status, 403);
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
    const { text } = await request('/wp-admin/options-general.php?page=kepenkale-store-guard', { ip, headers: { Cookie } });
    assert.match(text, /Bağlantınız/);
    assert.equal(text.includes('gerçek IP adresini göremiyor'), expected);
  });
}

const crawlers = {
  Googlebot: ['Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', '66.249.66.1', '2001:4860:4801:10::1'],
  AdsBot: ['AdsBot-Google (+http://www.google.com/adsbot.html)', '209.85.238.1'],
  Bingbot: ['Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)', '157.55.39.1'],
  Yandex: ['Mozilla/5.0 (compatible; YandexBot/3.0; +http://yandex.com/bots)', '5.255.253.1', '2a02:6b8::1'],
};
for (const [name, [agent, ...addresses]] of Object.entries(crawlers)) {
  for (const ip of addresses) {
    test(`${name} may visit a site that is closed abroad (${ip})`, async () => {
      assert.equal((await request('/', { ...abroad, ip, headers: { 'User-Agent': agent } })).status, 200);
      assert.equal((await request('/', { ...abroad, ip, headers: { 'User-Agent': 'Mozilla/5.0' } })).status, 403);
    });
  }
  test(`a visitor who only says to be ${name} stays out`, async () => {
    assert.equal((await request('/', { ...abroad, headers: { 'User-Agent': agent } })).status, 403);
  });
}

test('the plugin never asks a name server', async () => {
  assert.deepEqual(await php(`$found = array();
    foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( KEPENKALE_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) ) as $file ) {
      if ( preg_match( '/\\b(gethostby\\w+|dns_\\w+|checkdnsrr|getmxrr)\\s*\\(/', file_get_contents( $file ) ) ) { $found[] = $file->getFilename(); }
    } return $found;`), []);
});

for (const feed of ['/feed/', '/feed/atom/']) {
  test(`${feed} does not show who wrote a post`, async () => {
    assert.match((await request(feed, { settings: { hide_users: 0 } })).text, /admin/);
    const { text } = await request(feed, { settings: { hide_users: 1 } });
    assert.match(text, /hello-world/);
    assert.doesNotMatch(text, /admin/);
  });
}

test('a manager who answers a comment does not show the login name', async () => {
  await php("return wp_insert_comment( array( 'comment_post_ID' => 1, 'comment_content' => 'cevap', 'comment_author' => 'Mağaza', 'user_id' => 1, 'comment_approved' => 1 ) );");
  assert.match((await request('/hello-world/', { settings: { hide_users: 0 } })).text, /comment-author-admin/);
  const { text } = await request('/hello-world/', { settings: { hide_users: 1 } });
  assert.match(text, /cevap/);
  assert.doesNotMatch(text, /comment-author-admin/);
});

test('requests sent at the same moment are all counted', async () => {
  // Stay inside one minute.
  const left = 60 - (Date.now() / 1000) % 60;
  if (left < 8) await new Promise((next) => { setTimeout(next, left * 1000 + 500); });
  for (const ip of ['78.160.4.11', '78.160.4.12', '78.160.4.13']) {
    const options = { ip, settings: { rate_turkey: 5 } };
    assert.deepEqual(await atOnce(30, () => request('/?s=x', options).then(({ status }) => status)), { 200: 5, 429: 25 });
  }
});
