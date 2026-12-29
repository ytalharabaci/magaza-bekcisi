import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { atOnce, attemptOrder, checkoutPage, later, order, start, stop } from './site.mjs';

before(() => start('shop', 9417), { timeout: 250000 });
after(() => stop());

test('a visitor in Turkey can order', async () => {
  assert.match(String(await order({ ip: '78.160.1.1', settings: { foreign_orders: 1 } })), /^\d+$/);
});

for (const [ip, expected] of [['8.8.8.8', 1], ['78.160.1.2', 0]]) {
  test(`the checkout block tells ${ip} ${expected ? 'before the form is filled in' : 'nothing'}`, async () => {
    const page = await checkoutPage({ ip, settings: { foreign_orders: 1, order_message: 'Yurt dışına satış yok' } });
    assert.match(page, /wp-block-woocommerce-checkout/);
    assert.equal(page.split('Yurt dışına satış yok').length - 1, expected);
  });
}

// WordPress ignores the case of a REST address.
for (const route of ['checkout', 'CHECKOUT', 'Checkout']) {
  test(`a visitor abroad cannot order through /${route}`, async () => {
    assert.equal(await attemptOrder({ ip: '8.8.8.8', settings: { foreign_orders: 1, order_tries: 0 } }, route), 'refused');
  });
}

test('orders over the limit are refused, whatever the case of the address', async () => {
  const options = { ip: '78.160.2.1', settings: { order_tries: 2 } };
  const seen = [];
  for (const route of ['checkout', 'CHECKOUT', 'checkout']) seen.push(await attemptOrder(options, route));
  assert.deepEqual(seen, ['passed', 'passed', 'refused']);
});

test('orders nine minutes apart never add up', async () => {
  const options = { ip: '78.160.2.2', settings: { order_tries: 2 } };
  const seen = [await attemptOrder(options)];
  for (let i = 0; i < 2; i++) {
    await later(9, options);
    seen.push(await attemptOrder(options));
  }
  assert.deepEqual(seen, ['passed', 'passed', 'passed']);
});

test('a refused shopper who keeps trying can order after ten minutes', async () => {
  const options = { ip: '78.160.2.3', settings: { order_tries: 1 } };
  await attemptOrder(options);
  await later(6, options);
  assert.equal(await attemptOrder(options), 'refused');
  await later(5, options);
  assert.equal(await attemptOrder(options), 'passed');
});

test('visitors behind an internal proxy address do not share one order limit', async () => {
  const options = { ip: '10.0.0.5', settings: { order_tries: 1 } };
  assert.deepEqual([await attemptOrder(options), await attemptOrder(options)], ['passed', 'passed']);
});

// Three visitors: one round may be lucky.
for (const ip of ['78.160.2.11', '78.160.2.12', '78.160.2.13']) {
  test(`orders sent at the same moment are all counted (${ip})`, async () => {
    const options = { ip, settings: { order_tries: 5 } };
    assert.deepEqual(await atOnce(30, () => attemptOrder(options)), { passed: 5, refused: 25 });
  });
}

test('orders are limited on a database without locks too', async () => {
  const options = { ip: '78.160.2.14', settings: { order_tries: 1 }, headers: { 'X-Lab-No-Locks': '1' } };
  assert.deepEqual([await attemptOrder(options), await attemptOrder(options)], ['passed', 'refused']);
});
