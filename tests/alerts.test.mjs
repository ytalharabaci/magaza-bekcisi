import assert from 'node:assert/strict';
import { after, before, beforeEach, test } from 'node:test';
import { mails, php, save, start, stop } from './site.mjs';

before(() => start('plain', 9420), { timeout: 250000 });
after(() => stop());

const START = { foreign_orders: 1, foreign_login: 0, login_tries: 5, order_tries: 10, allowed_ips: '', exempt_paths: '', protect_files: 0, alerts: 1, alert_email: '' };
beforeEach(async () => {
  await save(START);
  await mails();
});

test('switching rules off is reported', async () => {
  await save({ foreign_orders: 0, login_tries: 0 });
  const text = await mails();
  assert.match(text, /Yurt dışından siparişi kapat/);
  assert.match(text, /Kilitlenmeden önceki hatalı şifre sayısı/);
  assert.doesNotMatch(text, /10 dakikadaki sipariş denemesi/);
});

test('switching a rule on is not reported', async () => {
  await save({ foreign_login: 1, login_tries: 3 });
  assert.equal(await mails(), '');
});

test('a longer list of exceptions is reported', async () => {
  await save({ allowed_ips: '203.0.113.5' });
  assert.match(await mails(), /Her zaman izin verilen IP adresleri/);
  await save({ exempt_paths: '/acik/' });
  assert.match(await mails(), /Herkese açık yollar/);
});

test('file protection that cannot be switched on is not reported as switched off', async () => {
  const { protect_files: on } = await php(`add_filter( 'pre_http_request', function () { return new WP_Error( 'lab', 'no answer' ); } );
    update_option( 'kepenkale', array_merge( Kepenkale_Settings::all(), array( 'protect_files' => 1 ) ) ); return Kepenkale_Settings::all();`);
  assert.equal(on, 0);
  // A new request: what is really saved, not what the first one remembered.
  assert.equal(await php("global $wpdb; return maybe_unserialize( $wpdb->get_var( \"SELECT option_value FROM $wpdb->options WHERE option_name = 'kepenkale'\" ) )['protect_files'];"), 0);
  assert.equal(await mails(), '');
});

test('switching the plugin off is reported', async () => {
  await php("deactivate_plugins( 'kepenkale-store-guard/kepenkale-store-guard.php' ); return is_plugin_active( 'kepenkale-store-guard/kepenkale-store-guard.php' );");
  assert.match(await mails(), /Kepenkale eklentisi kapatıldı/);
  assert.equal(await php("return activate_plugin( 'kepenkale-store-guard/kepenkale-store-guard.php' );"), null);
});

test('nothing is sent when alerts are off', async () => {
  await save({ alerts: 0 });
  assert.match(await mails(), /uyarıları kapatıldı/);
  await save({ foreign_orders: 0 });
  assert.equal(await mails(), '');
});

test('a new plugin is reported, an update is not', async () => {
  const run = (code) => php(`$file = wp_tempnam( 'lab.zip' ); $zip = new ZipArchive(); $zip->open( $file, ZipArchive::OVERWRITE | ZipArchive::CREATE );
    $zip->addFromString( 'lab-eklentisi/lab-eklentisi.php', "<?php\\n/* Plugin Name: Lab Eklentisi\\nVersion: 1.0 */" ); $zip->close(); ${code}`);
  assert.equal(await run('$up = new Plugin_Upgrader( new Automatic_Upgrader_Skin() ); return $up->install( $file );'), true);
  assert.match(await mails(), /Lab Eklentisi/);
  await php("do_action( 'upgrader_process_complete', new Plugin_Upgrader( new Automatic_Upgrader_Skin() ), array( 'action' => 'update', 'type' => 'plugin', 'plugins' => array( 'lab-eklentisi/lab-eklentisi.php' ) ) );");
  assert.equal(await mails(), '');
});
