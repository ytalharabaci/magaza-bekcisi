import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { php, request, save, signIn, start, stop } from './site.mjs';

let Cookie;
before(async () => {
  await start('plain', 9421);
  [, Cookie] = await signIn('admin', 'yonetici-sifre');
}, { timeout: 250000 });
after(() => stop());

const read = () => php("return (string) file_get_contents( get_home_path() . '.htaccess' );");
const openPanel = (options) => request('/wp-admin/options-general.php?page=magaza-bekcisi', { ...options, headers: { Cookie, ...options?.headers } });

test('the file check finds backups in every folder of the uploads', async () => {
  await php(`foreach ( array( 'uploads/2026/yedek.sql', 'uploads/2026/yedek-2.sql', 'uploads/2026/resim.jpg', 'uploads/a b/site.zip', 'uploads/kabuk.php', 'ai1wm-backups/site.tar.gz' ) as $name ) {
    wp_mkdir_p( dirname( WP_CONTENT_DIR . '/' . $name ) ); file_put_contents( WP_CONTENT_DIR . '/' . $name, 'x' ); }`);
  const { found, complete } = await php('return Magaza_Bekcisi_Files::scan();');
  const list = found.map(([path, state, more]) => [path.replace(/^.*wp-content\//, ''), state, more || 0]).filter(([path]) => /^(uploads|ai1wm)/.test(path)).sort();
  assert.equal(complete, true);
  assert.equal(list.length, 4, JSON.stringify(list));
  assert.deepEqual(list[0], ['ai1wm-backups/site.tar.gz', 'open', 0]);
  assert.match(list[1][0], /^uploads\/2026\/yedek(-2)?\.sql$/);
  assert.deepEqual(list[1].slice(1), ['open', 1], 'one line for a folder, with the number of others');
  assert.deepEqual(list[2], ['uploads/a b/site.zip', 'open', 0]);
  assert.deepEqual(list[3], ['uploads/kabuk.php', 'php', 0]);
});

test('files the server refuses are not listed from the uploads', async () => {
  const { found } = await php(`add_filter( 'pre_http_request', function () { return array( 'response' => array( 'code' => 403, 'message' => '' ), 'headers' => array(), 'body' => '', 'cookies' => array() ); } );
    return Magaza_Bekcisi_Files::scan();`);
  assert.deepEqual(found.filter(([path]) => /yedek|site\./.test(path)), []);
});

test('an update renews old rules and keeps the rules of the owner', async () => {
  await php("file_put_contents( get_home_path() . '.htaccess', \"# sahibin kurali\\n\" );");
  assert.equal((await save({ protect_files: 1 })).protect_files, 1);
  const fresh = await read();
  assert.match(fresh, /# BEGIN Magaza Bekcisi[\s\S]+wp-config[\s\S]+# END Magaza Bekcisi\n# sahibin kurali\n$/);

  await php("file_put_contents( get_home_path() . '.htaccess', \"# BEGIN Magaza Bekcisi\\n# eski kural\\n# END Magaza Bekcisi\\n# sahibin kurali\\n\" ); update_option( 'magaza_bekcisi_version', '1.0.0' );");
  await openPanel();
  assert.equal(await read(), fresh);
});

test('old rules stay when new ones cannot be tested', async () => {
  const old = '# BEGIN Magaza Bekcisi\n# eski kural\n# END Magaza Bekcisi\n';
  await php(`file_put_contents( get_home_path() . '.htaccess', ${JSON.stringify(old)} ); update_option( 'magaza_bekcisi_version', '1.0.0' );`);
  await openPanel({ headers: { 'X-Lab-Offline': '1' } });
  assert.equal(await read(), old);
  assert.equal(await php("return Magaza_Bekcisi_Settings::get( 'protect_files' );"), 1);
});

test('a visitor does not start the renewal', async () => {
  const before = await read();
  await php("update_option( 'magaza_bekcisi_version', '1.0.0' ); delete_transient( 'mbekci_renew' );");
  await request('/wp-admin/admin-ajax.php?action=x');
  assert.equal(await read(), before);
});

test('Apache refuses critical files and the store keeps working', async () => {
  await save({ protect_files: 0 });
  await php('mbekci_lab_htaccess();');
  await php("wp_mkdir_p( WP_CONTENT_DIR . '/uploads/2026' ); file_put_contents( WP_CONTENT_DIR . '/uploads/2026/not.sql', 'x' ); file_put_contents( WP_CONTENT_DIR . '/uploads/kabuk.php', '<?php echo 1;' ); file_put_contents( WP_CONTENT_DIR . '/uploads/resim.txt', 'x' );");
  const closed = ['/wp-content/uploads/2026/not.sql', '/wp-content/uploads/kabuk.php', '/readme.html', '/wp-config.php'];
  const status = async (paths) => Promise.all(paths.map(async (path) => (await request(path)).status));
  assert.deepEqual(await status(closed), [200, 200, 200, 200]);

  await save({ protect_files: 1 });
  assert.equal(await php("return get_option( 'magaza_bekcisi_files' );"), 'ok');
  assert.deepEqual(await status(closed), [403, 403, 403, 403]);
  assert.deepEqual(await status(['/', '/hello-world/', '/wp-login.php', '/wp-content/uploads/resim.txt']), [200, 200, 200, 200]);

  await save({ protect_files: 0 });
  assert.deepEqual(await status(closed), [200, 200, 200, 200]);
  assert.doesNotMatch(await read(), /Magaza Bekcisi/);
});
