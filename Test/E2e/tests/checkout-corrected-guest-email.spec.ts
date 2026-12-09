import { execFileSync } from 'node:child_process';

import { Browser, expect, Frame, Page, Request, test } from '@playwright/test';

import { config } from '../playwright.config';

/**
 * Needs Qliro itself and a store in the embedded iframe mode, see checkout-iframe-unlock.spec.ts.
 *
 * The guest types an email, opens Qliro, goes back, corrects it and pays. Qliro locks the buyer to
 * the email its order was created with and the Magento order is placed from that order, so the
 * corrected email has to reach a new Qliro order before the buyer pays. Payment is Trustly's mock
 * bank inside the widget, no BankID. The confirmation is read from MailCatcher.
 *
 * ```
 * QLIRO_CHECKOUT_E2E=1 MAGENTO_SKIP_SEED=1 npx playwright test checkout-corrected-guest-email
 * ```
 *
 * `MAGENTO_DB_CONTAINER` and `MAGENTO_DB_NAME` say where the placed order is read from,
 * `QLIRO_E2E_MAIL_URL` where MailCatcher answers.
 */
const enabled = process.env.QLIRO_CHECKOUT_E2E === '1';
const productUrl = process.env.QLIRO_E2E_PRODUCT_URL ?? '/test-simple.html';
const mailUrl = process.env.QLIRO_E2E_MAIL_URL ?? 'http://localhost:1090';
const dbContainer = process.env.MAGENTO_DB_CONTAINER ?? config.container.replace('-phpfpm-', '-db-');
const dbName = process.env.MAGENTO_DB_NAME ?? 'magento';
const webapi = process.env.QLIRO_E2E_WEBAPI_URL ?? 'https://pago.qit.nu/checkout/webapi/';

type Checkout = {
  page: Page;
  /** The emails the widget identified the buyer with, from its own identification or its report to the store. */
  identifiedEmails: string[];
};

function sql(query: string): string {
  return execFileSync('docker', ['exec', dbContainer, 'mariadb', '-uroot', '-proot', '-N', dbName, '-e', query], {
    encoding: 'utf8',
  }).trim();
}

async function qliroFrame(page: Page): Promise<Frame> {
  let frame: Frame | null = null;

  for (let attempt = 0; attempt < 45 && !frame; attempt++) {
    frame = page.frames().find(candidate => /checkout\.(staging\.)?qliro\.com/.test(candidate.url())) ?? null;

    if (!frame) {
      await page.waitForTimeout(2_000);
    }
  }

  expect(frame, 'the Qliro widget has to load').toBeTruthy();

  return frame!;
}

async function openCheckout(browser: Browser): Promise<Checkout> {
  const page = await (await browser.newContext({ baseURL: config.baseURL, ignoreHTTPSErrors: true })).newPage();
  const checkout: Checkout = { page, identifiedEmails: [] };

  page.on('requestfinished', (request: Request) => {
    if (/\/challenges\/completeChallenges|\/qliro_ajax\/updateCustomer/i.test(request.url())) {
      try {
        checkout.identifiedEmails.push(JSON.parse(request.postData() ?? '{}').email ?? '');
      } catch {
        // Not a body the widget identifies with
      }
    }
  });

  await page.goto(productUrl);
  await page.click('#product-addtocart-button');
  await page.waitForSelector('.message-success');
  await page.goto('/checkout/');

  return checkout;
}

async function fillShippingStep(page: Page, email: string): Promise<void> {
  await page.waitForSelector('#customer-email');
  // Knockout binds the form a moment after it is visible, and a value typed before that is lost
  await page.waitForTimeout(3_000);
  await page.fill('#customer-email', email);
  await page.fill('input[name="firstname"]', 'Test');
  await page.fill('input[name="lastname"]', 'Person');
  await page.fill('input[name="street[0]"]', 'Testgatan 1');
  await page.fill('input[name="city"]', 'Stockholm');
  await page.fill('input[name="postcode"]', '111 22');
  await page.fill('input[name="telephone"]', '0701234567');

  // A store can require a region for Sweden
  const region = page.locator('select[name="region_id"]:visible');

  if (await region.count()) {
    await region.selectOption({ index: 1 });
  }

  const shippingMethod = page.locator('#checkout-shipping-method-load input[type=radio]').first();
  await shippingMethod.waitFor();
  await shippingMethod.check();
}

const lastIdentifiedEmail = (checkout: Checkout) => checkout.identifiedEmails[checkout.identifiedEmails.length - 1];

/**
 * Core's own shipping and totals requests, sent from the page while the snippet request is held, so
 * both save the quote while the snippet request works on it. Answers what went out while held.
 */
async function sendShippingAndTotalsDuringTheNextSnippet(page: Page): Promise<() => string[]> {
  let state: 'waiting' | 'held' | 'released' = 'waiting';
  const sent = new Set<string>();

  page.on('request', request => {
    const kind = /\/(shipping-information|totals)(\?|$)/.exec(request.url())?.[1];

    if (state === 'held' && kind) {
      sent.add(kind);
    }
  });

  await page.route(/\/qliro_ajax\/getSnippet/i, async route => {
    if (state === 'waiting') {
      state = 'held';

      try {
        await page.evaluate(() =>
          (window as any).require(
            ['Magento_Checkout/js/action/set-shipping-information', 'Magento_Checkout/js/action/get-totals'],
            (setShippingInformation: any, getTotals: any) => {
              setShippingInformation();
              getTotals([]);
            }
          )
        );
        // Both on the wire before the snippet request goes on, short of their answers
        await expect.poll(() => sent.size, { timeout: 5_000, intervals: [50] }).toBe(2);
      } catch {
        // Reported by the caller from what was sent
      } finally {
        state = 'released';
      }
    }

    await route.continue();
  });

  return () => [...sent].sort();
}

/** Pays in the widget with Trustly's mock bank, then waits for Qliro to call the order Completed. */
async function pay(checkout: Checkout): Promise<void> {
  const { page } = checkout;
  // The widget on the page, whichever snippet answer came last
  const mounted = await page.locator('#checkout-payment-method-load').innerHTML();
  const token = /Bearer\s+([^"'\s]+)/.exec(mounted)?.[1];
  expect(token, 'the snippet has to carry the webapi token').toBeTruthy();

  const frame = await qliroFrame(page);
  await frame.getByText('Before delivery').click();
  await page.waitForTimeout(3_000);
  // The option's radio card takes the click, not its label
  await frame.getByRole('radio').filter({ hasText: /Directly from your bank/i }).first().click();
  await page.waitForTimeout(2_000);
  await frame.getByRole('button', { name: /Complete purchase/i }).click();

  const trustly = () => page.frames().find(candidate => /trustly\.com/.test(candidate.url()));
  const click = async (label: RegExp) => {
    await trustly()!
      .locator('button:visible')
      .filter({ hasText: label })
      .last()
      .evaluate(element => (element as HTMLElement).click());
    await page.waitForTimeout(7_000);
  };

  await expect.poll(() => !!trustly(), { timeout: 30_000 }).toBe(true);
  await page.waitForTimeout(4_000);
  await trustly()!.getByText('Mock Swedbank').evaluate(element => (element as HTMLElement).click());
  await page.waitForTimeout(5_000);

  // Asked for only when Qliro has no personal number, which a buyer identified without one is
  const personalNumber = trustly()!.getByLabel(/Personal number/i);

  if (await personalNumber.isVisible().catch(() => false)) {
    await personalNumber.fill('197906255307');
  }

  await click(/Continue/);
  await page.waitForTimeout(3_000);
  await trustly()!.getByText('Debit Account').first().evaluate(element => (element as HTMLElement).click());
  await page.waitForTimeout(2_000);
  await click(/Continue/);

  // The mock bank asks to confirm a varying number of times before it closes
  for (let attempt = 0; attempt < 6 && trustly(); attempt++) {
    await click(/Continue|Confirm|Pay|Sign|Done|Return/).catch(() => undefined);
  }

  await expect
    .poll(
      async () => {
        const response = await page.request.get(webapi + 'orders', { headers: { Authorization: `Bearer ${token}` } });

        return response.ok() ? (await response.json()).customerCheckoutStatus : response.status();
      },
      { timeout: 120_000, intervals: [3_000] }
    )
    .toBe('Completed');
}

/** How many orders carry each email, once the widget's redirect has placed the order. */
async function placedOrders(page: Page, emails: string[]): Promise<number[]> {
  // The widget sends the buyer on by itself, the pending page is where the order gets placed
  await page
    .waitForURL(/qliro\/(pending|success)|onepage\/success/, { timeout: 30_000 })
    .catch(() => page.goto('/checkout/qliro/pending/'));
  await expect.poll(() => page.url(), { timeout: 90_000 }).toMatch(/success/);

  return emails.map(email => Number(sql(`SELECT COUNT(*) FROM sales_order WHERE customer_email = '${email}'`)));
}

async function mailTo(page: Page, recipient: string): Promise<number> {
  const messages: { recipients: string[] }[] = await (await page.request.get(`${mailUrl}/messages`)).json();

  return messages.filter(message => message.recipients.some(to => to.includes(recipient))).length;
}

async function correctTheEmailAndPay(browser: Browser, concurrentRequests: boolean): Promise<void> {
  const run = Date.now();
  const typo = `qliro-e2e-typo+${run}@example.com`;
  const corrected = `qliro-e2e-fixed+${run}@example.com`;
  const checkout = await openCheckout(browser);
  const { page } = checkout;

  try {
    await fillShippingStep(page, typo);
    await page.click('button.continue');
    await page.waitForSelector('#checkout-payment-method-load:visible');
    await page.locator('#checkout-payment-method-load input#qliroone').check();
    await qliroFrame(page);
    await expect.poll(() => lastIdentifiedEmail(checkout), { timeout: 30_000 }).toBe(typo);

    const concurrentSent = concurrentRequests ? await sendShippingAndTotalsDuringTheNextSnippet(page) : () => [];

    // Back to the shipping step, where the email is typed
    await page.click('.opc-progress-bar-item:first-child span');
    await page.waitForSelector('#customer-email:visible');
    await page.fill('#customer-email', corrected);
    await page.waitForTimeout(3_000);
    await page.click('button.continue');
    await page.waitForSelector('#checkout-payment-method-load:visible');

    // Soft from here on, so a failure still shows where the order and the confirmation went
    await expect
      .soft(async () => expect(lastIdentifiedEmail(checkout), 'the widget identifies the buyer').toBe(corrected))
      .toPass({ timeout: 60_000 });

    if (concurrentRequests) {
      expect(concurrentSent(), 'requests sent while the snippet request was held').toEqual(['shipping-information', 'totals']);
    }

    await pay(checkout);
    expect.soft(await placedOrders(page, [typo, corrected]), 'orders on the typo and on the corrected email').toEqual([0, 1]);

    await expect
      .soft(async () => expect(await mailTo(page, corrected), 'the confirmation').toBeGreaterThan(0))
      .toPass({ timeout: 60_000 });
    expect(await mailTo(page, typo), 'mail to the typo').toBe(0);
  } finally {
    await page.context().close();
  }
}

test.describe('Qliro checkout, a guest correcting the email', () => {
  test.skip(!enabled, 'needs a Qliro test merchant, set QLIRO_CHECKOUT_E2E=1');

  test('the corrected email is the one on the order and its confirmation', async ({ browser }) => {
    await correctTheEmailAndPay(browser, false);
  });

  test('with core shipping and totals requests saving the quote during the frame load', async ({ browser }) => {
    await correctTheEmailAndPay(browser, true);
  });
});
