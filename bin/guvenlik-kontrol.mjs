// Canlı siteyi dışarıdan, yalnızca okuyarak denetler. Hiçbir şeyi değiştirmez, giriş denemez.
// Kullanım:  node bin/guvenlik-kontrol.mjs https://www.example.com.tr
if (!/^https:\/\/./.test(process.argv[2] || '')) {
  console.error('Kullanım: node bin/guvenlik-kontrol.mjs https://www.example.com.tr');
  process.exit(2);
}
const SITE = process.argv[2].replace(/\/$/, '');
const HOST = new URL(SITE).host;
const results = [];
const get = (url, opts = {}) => fetch(url.startsWith('http') ? url : SITE + url, { redirect: 'manual', signal: AbortSignal.timeout(20000), ...opts });
const check = async (name, fix, fn) => {
  try {
    const problem = await fn();
    results.push({ name, ok: !problem, problem, fix });
  } catch (e) {
    results.push({ name, ok: false, problem: `denetlenemedi: ${e.cause?.code || e.message}`, fix });
  }
};
const denied = (path, opts) => async () => {
  const r = await get(path, opts);
  return [401, 403, 404, 410].includes(r.status) ? '' : `${path} yanıtı ${r.status}`;
};

await Promise.all([
  ...[`http://${HOST}/`, `http://${HOST.replace(/^www\./, '')}/`].map((url) =>
    check(`HTTPS zorunlu: ${url}`, 'barındırma panelinde HTTPS zorunluluğu ya da configs/root.htaccess', async () => {
      let next = url;
      for (let i = 0; i < 4; i++) {
        const r = await get(next);
        const to = r.headers.get('location');
        if (!to || r.status < 300 || r.status > 399) return next.startsWith('https://') ? '' : `şifresiz açılıyor (${r.status})`;
        next = new URL(to, next).href;
        if (next.startsWith('https://')) return '';
      }
      return 'yönlendirme döngüsü';
    })),
  ...[['x-content-type-options', /nosniff/], ['x-frame-options', /SAMEORIGIN|DENY/i], ['referrer-policy', /./]].map(([h, re]) =>
    check(`Başlık: ${h}`, 'Ayarlar > Mağaza Bekçisi > Güvenlik başlıkları, ardından sayfa önbelleğini temizleyin', async () => (re.test((await get('/')).headers.get(h) || '') ? '' : 'yok ya da eksik'))),
  ...['/wp-config.php', '/.env', '/.git/config', '/readme.html', '/wp-content/debug.log', '/error_log', '/wp-content/uploads/', '/wp-admin/install.php'].map((p) =>
    check(`Kapalı: ${p}`, 'Ayarlar > Mağaza Bekçisi > Kritik dosyalar', denied(p))),
  check('XML-RPC kapalı', 'Ayarlar > Mağaza Bekçisi > XML-RPC', async () => {
    const r = await get('/xmlrpc.php', { method: 'POST', headers: { 'Content-Type': 'text/xml' }, body: '<?xml version="1.0"?><methodCall><methodName>system.listMethods</methodName><params/></methodCall>' });
    return /wp\.getUsersBlogs|pingback\.ping/.test(await r.text()) ? 'yöntemler listeleniyor' : '';
  }),
  check('Kullanıcı adı: /?author=1', 'Ayarlar > Mağaza Bekçisi > Kullanıcı adları', async () => {
    const to = (await get('/?author=1')).headers.get('location') || '';
    return /\/author\//.test(to) ? `adı gösteriyor: ${to}` : '';
  }),
  check('Kullanıcı adı: REST API', 'Ayarlar > Mağaza Bekçisi > Kullanıcı adları', denied('/wp-json/wp/v2/users')),
  check('Kullanıcı adı: oEmbed ve sayfa kaynağı', 'Ayarlar > Mağaza Bekçisi > Kullanıcı adları', async () => {
    const [embed, page] = await Promise.all([get(`/wp-json/oembed/1.0/embed?url=${encodeURIComponent(`${SITE}/`)}`), get('/')].map(async (r) => (await r).text()));
    return /"author_(name|url)"/.test(embed) || /\/author\/[^"\\]+/.test(page) ? 'yazar bilgisi görünüyor' : '';
  }),
]);

results.sort((a, b) => a.ok - b.ok);
for (const r of results) console.log(r.ok ? `  tamam   ${r.name}` : `✗ SORUN   ${r.name}\n            ${r.problem}\n            Çözüm: ${r.fix}`);
const bad = results.filter((r) => !r.ok).length;
console.log(`\n${results.length - bad}/${results.length} tamam`);
process.exitCode = bad ? 1 : 0;
