import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { atOnce, later, signIn, start, stop } from './site.mjs';

before(() => start('plain', 9418), { timeout: 250000 });
after(() => stop());

const settings = { login_tries: 3 };
const admin = (password, options) => signIn('admin', password, options).then(([result]) => result);
const customer = (password, options) => signIn('musteri', password, options).then(([result]) => result);

test('a visitor abroad cannot sign in when sign-in is closed', async () => {
  assert.equal(await admin('yonetici-sifre', { ip: '8.8.8.8', settings: { foreign_login: 1 } }), 'closed');
});

test('signing in to another account does not clear wrong passwords', async () => {
  const options = { ip: '78.160.3.1', settings };
  await admin('yanlis', options);
  await admin('yanlis', options);
  assert.equal(await customer('musteri-sifre', options), 'in');
  await admin('yanlis', options);
  assert.equal(await admin('yonetici-sifre', options), 'locked');
});

for (const [name, ip] of [['musteri', '78.160.3.2'], ['musteri@example.com', '78.160.3.3'], ['MUSTERI', '78.160.3.4']]) {
  test(`signing in to the same account clears wrong passwords (${name})`, async () => {
    const options = { ip, settings };
    for (let round = 0; round < 2; round++) {
      await signIn(name, 'yanlis', options);
      await signIn(name, 'yanlis', options);
      assert.equal((await signIn(name, 'musteri-sifre', options))[0], 'in');
    }
  });
}

test('changing the address inside one IPv6 network does not help', async () => {
  for (let i = 1; i <= 3; i++) await admin('yanlis', { ip: `2a00:1d58:0:1::${i}`, settings });
  assert.equal(await admin('yonetici-sifre', { ip: '2a00:1d58:0:1::9', settings }), 'locked');
  assert.equal(await admin('yonetici-sifre', { ip: '2a00:1d58:0:2::9', settings }), 'in', 'another network');
});

test('visitors behind an internal proxy address do not share one lock', async () => {
  const options = { ip: '10.0.0.6', settings: { login_tries: 1 } };
  await admin('yanlis', options);
  assert.equal(await customer('musteri-sifre', options), 'in');
});

test('wrong passwords fourteen minutes apart never add up', async () => {
  const options = { ip: '78.160.3.5', settings };
  for (let i = 0; i < 3; i++) {
    await admin('yanlis', options);
    await later(14, options);
  }
  assert.equal(await customer('musteri-sifre', options), 'in');
});

test('a lock ends', async () => {
  const options = { ip: '78.160.3.6', settings: { login_tries: 1, login_minutes: 30 } };
  await customer('yanlis', options);
  assert.equal(await customer('musteri-sifre', options), 'locked');
  await later(31, options);
  assert.equal(await customer('musteri-sifre', options), 'in');
});

test('the owner can lift a lock in wp-config.php', async () => {
  const options = { ip: '78.160.3.7', settings: { login_tries: 1 } };
  await admin('yanlis', options);
  assert.equal(await admin('yonetici-sifre', options), 'locked');
  assert.equal(await admin('yonetici-sifre', { ...options, headers: { 'X-Lab-Unlock': '1' } }), 'in');
});

// Three visitors: one round may be lucky.
for (const ip of ['78.160.3.11', '78.160.3.12', '78.160.3.13']) {
  test(`passwords sent at the same moment are all counted (${ip})`, async () => {
    const options = { ip, settings: { login_tries: 5 } };
    assert.deepEqual(await atOnce(40, () => admin('yanlis', options)), { wrong: 5, locked: 35 });
  });
}

test('a right password among many wrong ones does not add another try', async () => {
  const options = { ip: '78.160.3.14', settings: { login_tries: 3 } };
  const seen = await atOnce(30, (i) => (i === 15 ? customer('musteri-sifre', options) : admin('yanlis', options)));
  assert.equal(seen.wrong, 3, JSON.stringify(seen));
});

test('people sharing an address can sign in at the same moment', async () => {
  const options = { ip: '78.160.3.15', settings: { login_tries: 3 } };
  assert.deepEqual(await atOnce(15, () => customer('musteri-sifre', options)), { in: 15 });
});

test('wrong passwords are counted on a database without locks too', async () => {
  const options = { ip: '78.160.3.16', settings: { login_tries: 1 }, headers: { 'X-Lab-No-Locks': '1' } };
  assert.deepEqual([await admin('yanlis', options), await admin('yanlis', options)], ['wrong', 'locked']);
});
