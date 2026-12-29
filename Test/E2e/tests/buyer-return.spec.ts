import { BrowserContext, expect, Frame, Page, test } from '@playwright/test';
import { runSeeder } from '../seeder';

/**
 * What a buyer meets around the payment: the way back to the success page, the minicart after it,
 * the lock while they pay, and the delivery price their order gets.
 * Needs the Qliro page (`payment/qliroone/api/show_as_payment_method 0`), a Qliro test merchant, and
 * `seed/checkout-status.php` and `seed/qliro-answers.php` in `var/`, and the fixture module
 * QliroE2e_HeldStatus, so it runs only with `QLIRO_CHECKOUT_E2E=1`. The first test pays with the sandbox test card in Qliro's own checkout.
 */
const PRODUCT = process.env.QLIRO_E2E_PRODUCT_URL ?? '/';

test.skip(process.env.QLIRO_CHECKOUT_E2E !== '1', 'needs a Qliro test merchant, set QLIRO_CHECKOUT_E2E=1');

type Checkout = { cart: string; token: string };

async function addToCart(page: Page): Promise<void> {
  await page.goto(PRODUCT);
  await page.waitForLoadState('networkidle');
  await page.locator('#product-addtocart-button').click();
}

/** Fills a cart and opens the Qliro checkout for it */
async function openCheckout(page: Page): Promise<Checkout> {
  await addToCart(page);
  await expect(page.locator('.minicart-wrapper .counter-number')).toHaveText('1');
  await page.goto('/checkout/');
  await expect(page).toHaveURL(/\/checkout\/qliro\/?$/);

  return page.evaluate(() => {
    const config = (window as any).checkoutConfig;
    return { cart: config.quoteData.entity_id, token: config.qliro.securityToken };
  });
}

/** Calls an endpoint of the checkout the way its script does */
async function call(page: Page, checkout: Checkout, action: string, data: object) {
  const response = await page.request.post(`/checkout/qliro_ajax/${action}?token=${checkout.token}`, {
    data,
    headers: { 'X-Requested-With': 'XMLHttpRequest' },
  });

  return response.status();
}

/** Identifies the buyer in the widget and pays with the test card, the way a buyer does */
async function payWithCard(page: Page): Promise<void> {
  const widget = () => page.frames().find((frame) => /checkout\.staging\.qliro\.com/.test(frame.url()));
  await expect.poll(() => !!widget(), { timeout: 30_000 }).toBe(true);
  const frame = widget()!;

  await frame.locator('input[name=emailPhone]').fill(`qliro.e2e+${Date.now()}@example.com`);
  await frame.locator('input[name=postalCode]').fill('11122');
  // The widget looks the city up by the postal code, and redraws the form with it
  await expect(async () => {
    const next = frame.getByRole('button', { name: 'Continue', exact: true });
    if (await next.isVisible()) {
      await next.focus();
      await page.keyboard.press('Enter');
    }
    await expect(frame.locator('input[name=billingCity]')).toHaveValue(/\S/, { timeout: 15_000 });
  }).toPass({ timeout: 60_000 });

  const fields = {
    billingFirstName: 'Qliro', billingLastName: 'Tester', billingStreet: 'Testgatan 1', customerMobileNumber: '0701234567',
  };
  // The widget's buttons, tabs and radio cards take the keyboard, a synthetic click often does nothing
  const press = async (locator: ReturnType<Frame['locator']>, key: string) => {
    await locator.focus();
    await page.keyboard.press(key);
    await page.waitForTimeout(3_000);
  };
  const card = frame.getByRole('radio').filter({ hasText: /Pay by card/i }).first();
  const debit = frame.getByRole('radio').filter({ hasText: /Debit card/i }).first();
  // Pressed again while the widget is still redrawing itself
  const toDelivery = frame.getByRole('button', { name: 'Proceed to delivery' });
  await expect(async () => {
    if (await toDelivery.isVisible()) {
      for (const [name, value] of Object.entries(fields)) {
        const input = frame.locator(`input[name=${name}]`);
        if (!(await input.inputValue({ timeout: 2_000 }))) {
          await input.fill(value);
        }
      }
      await press(toDelivery, 'Enter');
    }
    await press(frame.locator('[data-testid="tab-before-delivery"]'), 'Enter');
    await expect(card).toBeVisible({ timeout: 5_000 });
  }).toPass({ timeout: 60_000 });
  await expect(async () => {
    await press(card, 'Space');
    await expect(debit).toBeVisible({ timeout: 5_000 });
  }).toPass({ timeout: 60_000 });
  await press(debit, 'Space');

  for (const [name, value] of [['card.number', '4200000000000000'], ['card.cvv', '123']]) {
    await expect(async () => {
      for (const pci of page.frames().filter((candidate) => /oppwa\.com/.test(candidate.url()))) {
        const input = pci.locator(`input[name="${name}"]`);
        if (await input.count()) {
          await input.click({ force: true, timeout: 3_000 });
          await input.fill('');
          await input.pressSequentially(value, { delay: 60 });
          expect((await input.inputValue()).replace(/\s/g, '')).toBe(value);
          return;
        }
      }
      throw new Error(`no field for ${name}`);
    }).toPass({ timeout: 60_000 });
  }
  await frame.locator('input[placeholder*="MM"]').first().fill('12/30');
  await press(frame.getByRole('button', { name: /Complete purchase/i }), 'Enter');
}

async function referenceCookie(context: BrowserContext): Promise<string> {
  const cookie = (await context.cookies()).find((entry) => entry.name === 'QOMR');
  expect(cookie, 'the checkout left no cookie').toBeTruthy();

  return decodeURIComponent(cookie!.value);
}

test('a paid buyer gets back to their success page, with an empty minicart, and nobody else does', async ({ page, context, browser }) => {
  test.setTimeout(300_000);
  await openCheckout(page);
  const { hostname, origin } = new URL(page.url());
  const cached = () =>
    page.evaluate(() => JSON.parse(localStorage.getItem('mage-cache-storage') ?? '{}').cart?.summary_count ?? 0);
  await expect.poll(cached).toBe(1);

  // The way back is held, so Qliro's push places the order while the buyer is still at the bank
  let returned = false;
  await page.route(/\/checkout\/qliro\/pending/, async (route) => {
    returned = true;
    await route.abort();
  });
  await payWithCard(page);
  await expect.poll(() => returned, { timeout: 120_000 }).toBe(true);
  await page.unroute(/\/checkout\/qliro\/pending/);

  const cookie = await referenceCookie(context);
  const reference = cookie.split('.')[0];
  const { callbackToken } = runSeeder<{ callbackToken: string }>('checkout-status.php', ['token']);
  const { qliroOrderId } = runSeeder<{ qliroOrderId: number }>('qliro-answers.php', ['link', `--reference=${reference}`]);
  const push = await page.request.post(`${origin}/checkout/qliro_callback/checkoutStatus?token=${callbackToken}`, {
    data: { OrderId: qliroOrderId, Status: 'Completed', Timestamp: new Date().toISOString() },
  });
  expect((await push.json()).CallbackResponse).toBe('received');
  const { orderId } = runSeeder<{ orderId: number }>('qliro-answers.php', ['link', `--reference=${reference}`]);
  expect(orderId).toBeGreaterThan(0);

  // The reference alone, as somebody who guessed it would send it
  const stranger = await browser.newContext({ ignoreHTTPSErrors: true });
  await stranger.addCookies([{ name: 'QOMR', value: reference, domain: hostname, path: '/' }]);
  const strangerPage = await stranger.newPage();
  await strangerPage.goto(`${origin}/checkout/qliro/pending`);
  await expect(strangerPage).toHaveURL(/\/checkout\/cart/);
  await stranger.close();

  await page.goto(`${origin}/checkout/qliro/pending`);
  await page.waitForURL(/\/checkout\/qliro\/success/);
  await expect(page.locator('.qliroone-checkout-success')).toBeVisible();

  await page.goto(origin);
  await page.waitForLoadState('networkidle');
  await expect(page.locator('.minicart-wrapper .counter.qty')).toHaveClass(/empty/);
  await expect.poll(cached).toBe(0);
});

test('a payment locks the cart and the login, and an abandoned one lets go of them', async ({ page }) => {
  const checkout = await openCheckout(page);
  expect(await call(page, checkout, 'lockQuote', { quoteId: checkout.cart })).toBe(200);
  const refusal = page.getByText('You have an ongoing Qliro payment. Go to the checkout').first();

  await addToCart(page);
  await expect(refusal).toBeVisible();

  const login = async () => {
    await page.goto('/customer/account/login/');
    await page.fill('#email', process.env.E2E_CUSTOMER_EMAIL ?? 'roni_cost@example.com');
    await page.fill('.login-container #pass, .login-container #password', process.env.E2E_CUSTOMER_PASSWORD ?? 'roni_cost3@example.com');
    await page.locator('#send2').first().click();
    await page.waitForLoadState('networkidle');
  };
  await login();
  await expect(refusal).toBeVisible();

  runSeeder('qliro-answers.php', ['age-lock', `--cart=${checkout.cart}`, '--minutes=29']);
  await addToCart(page);
  await expect(refusal).toBeVisible();

  runSeeder('qliro-answers.php', ['age-lock', `--cart=${checkout.cart}`, '--minutes=31']);
  await addToCart(page);
  await expect(page.locator('.minicart-wrapper .counter-number')).toHaveText('2');
  await login();
  await expect(page).toHaveURL(/\/customer\/account\/?$/);
});

test('a purchase refused before the store had an order places none and keeps the cart', async ({ request }) => {
  const refused = runSeeder<{ qliroOrderId: number; quoteId: number }>('qliro-answers.php', ['refused']);
  const { callbackToken } = runSeeder<{ callbackToken: string }>('checkout-status.php', ['token']);

  const push = await request.post(`/checkout/qliro_callback/checkoutStatus?token=${callbackToken}`, {
    data: { OrderId: refused.qliroOrderId, Status: 'Refused', Timestamp: new Date().toISOString() },
  });

  expect(runSeeder('qliro-answers.php', ['cart', `--quote=${refused.quoteId}`])).toEqual({
    orders: [],
    isActive: true,
    items: 1,
  });
  // Anything else and Qliro sends it again
  expect((await push.json()).CallbackResponse).toBe('received');
});

for (const integration of ['unifaun', 'ingrid']) {
  test(`an ${integration} order gets the delivery price Qliro charges, not the one the browser sent`, async ({ page }) => {
    const checkout = await openCheckout(page);

    try {
      runSeeder('qliro-answers.php', ['settings', `--integration=${integration}`]);
      expect(await call(page, checkout, 'updateShippingPrice', { newShippingPrice: 1 })).toBe(200);

      const order = runSeeder<{ cartPrice: number; orderPrice: number; subtotal: number; grandTotal: number }>(
        'qliro-answers.php',
        ['delivery', `--cart=${checkout.cart}`, `--integration=${integration}`, '--price=49']
      );

      expect(order.cartPrice).toBe(1);
      expect(order.orderPrice).toBe(49);
      expect(order.grandTotal).toBeCloseTo(order.subtotal + 49, 2);
    } finally {
      runSeeder('qliro-answers.php', ['settings', '--integration=none']);
    }
  });
}
