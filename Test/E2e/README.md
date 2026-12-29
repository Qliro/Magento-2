# Browser end to end tests

Playwright tests that check what a merchant and a customer actually see for an order paid with
Qliro: the payment method on the order view, the fee lines in the totals, and the invoice.

They need a local Magento with this module installed. Qliro itself is not involved in most of
them: the seeder places orders through the module's own placement path with a Qliro order fixture
in place of the merchant API, so no credentials and no test merchant are required.

A few tests are the exception. `checkout-guest-email.spec.ts`, `checkout-delivery-refresh.spec.ts`,
`checkout-iframe-unlock.spec.ts` and `checkout-corrected-guest-email.spec.ts` drive the real
checkout iframe, so they need a store pointed at a Qliro test merchant and are skipped unless
`QLIRO_CHECKOUT_E2E=1`. They seed nothing, so `MAGENTO_SKIP_SEED=1` lets them run against
a store the seeder cannot place an order in, such as a copy of a merchant's own. The payment
authorisation and capture, refund and cancel against Qliro are still out of scope, except that
`checkout-corrected-guest-email.spec.ts` pays with Trustly's mock bank and reads the confirmation
from MailCatcher (`QLIRO_E2E_MAIL_URL`, default `http://localhost:1090`).

`saved-card-removal.spec.ts` needs a Qliro test merchant too and is skipped the same way: it
registers a card through Qliro's card form with the sandbox test card, puts it on a subscription
(`seed/saved-card.php`), removes it from the customer's subscriptions page and asks Qliro whether the
card is gone. It also needs `payment/checkmo/active 1` for the subscription's order.

`checkout-delivery-refresh.spec.ts` reads `qliroone_log` through the database container to see
where the order was read back, so it also needs `MAGENTO_DB_CONTAINER` when that container is not
the app one with `-phpfpm-` swapped for `-db-`.

`checkout-emptied-cart.spec.ts` needs the same and runs under the same flag. It opens the Qliro
page, empties the cart in another tab and refreshes the checkout, which has to land on the cart
with a message and send Qliro no order without lines. It needs the Qliro page, not the payment
method in the native checkout (`payment/qliroone/api/show_as_payment_method 0`).
`MAGENTO_DB_CLIENT` names the client in the database container, `mysql` by default.

`buyer-return.spec.ts` runs under the same flag and needs the Qliro page too. It pays with the
sandbox test card in Qliro's own checkout, then checks the way back to the success page, the
minicart and that a bare order reference opens nothing. It also covers the lock during a payment, a
refused purchase, and the delivery price with Unifaun and Ingrid. It reads and changes the store with
`seed/qliro-answers.php`, which turns Unifaun and Ingrid on and off again.

`config-save.spec.ts` saves every section of Stores > Configuration as it stands, at the default
scope and at the first website (`E2E_CONFIG_WEBSITE_ID`, 1 by default), and each has to answer
that it was saved. The module takes part in every configuration save, so a section of another
module can stop saving because of it. It seeds nothing and takes about three minutes.

## The store under test

Any Magento the module is installed into. Both 2.4.8 and 2.4.9 are covered. It needs:

- the module enabled, `setup:upgrade` run
- `payment/qliroone/active 1` and any value in the two `qliro_api` credential fields
- `payment/qliroone/api/capture_on_invoice 0`, otherwise invoicing calls Qliro and fails
- `admin/security/use_form_key 0`, so the tests can open admin URLs directly
- `Magento_TwoFactorAuth` disabled
- `carriers/freeshipping/active 1` with `carriers/freeshipping/free_shipping_subtotal 1`, next to the Flat Rate every store ships with
- `Test/E2e/seed/seed-qliro-order.php`, `Test/E2e/seed/seed-shipping-mismatch.php`, `Test/E2e/seed/seed-line-differences.php`, `Test/E2e/seed/seed-address-text.php`, `Test/E2e/seed/seed-configurable-order.php`, `Test/E2e/seed/seed-paid-currency.php`, `Test/E2e/seed/print-pdf-payment-block.php`, `Test/E2e/seed/capture-hold.php`, `Test/E2e/seed/order-confirmation.php`, `Test/E2e/seed/map-shipment.php`, `Test/E2e/seed/transaction-status.php`, `Test/E2e/seed/status-for-state.php`, `Test/E2e/seed/credit-memo-fee.php`, `Test/E2e/seed/log-deadlock.php`, `Test/E2e/seed/shipping-notification.php`, `Test/E2e/seed/saved-card.php` and `Test/E2e/seed/callback-credentials.php` copied to the store's `var/` directory
- the Luma sample data, or another in stock configurable set as `E2E_CONFIGURABLE_SKU`, and `payment/checkmo/active 1`, for `tests/source-item-lookup.spec.ts`
- `Test/E2e/fixture/QliroE2e/SecondaryOption` copied to `app/code/QliroE2e/SecondaryOption`, `module:enable QliroE2e_SecondaryOption` and `setup:upgrade` run, for `tests/secondary-option.spec.ts`. It is a copy, so copy it again when the fixture changes
- `Test/E2e/fixture/QliroE2e/SuccessPage` copied to `app/code/QliroE2e/SuccessPage` and enabled the same way, for `tests/success-page-tracking.spec.ts`. It puts any order on the caller's session, so it answers only in developer mode and never belongs on a live store
- `Test/E2e/fixture/QliroE2e/HeldStatus` copied to `app/code/QliroE2e/HeldStatus` and enabled the same way, for `tests/order-confirmation.spec.ts`, `tests/status-for-state.spec.ts` and `tests/buyer-return.spec.ts`. It answers for Qliro on the orders a test seeded, because the store applies a pushed status only after reading it from Qliro
- `google/gtag/analytics4/active 1` and any `google/gtag/analytics4/measurement_id`, for the same spec, which reads the purchase Magento's own GA4 module pushes
- Unifaun and Ingrid off, they take the shipping update down their own paths. `tests/source-item-lookup.spec.ts` turns both on for its run and restores the settings
- an industry in `analytics/general/vertical`, for example `Apps and Games`, for `tests/config-save.spec.ts`: Magento refuses to save the Advanced Reporting section without one
- `SE` left out of `general/region/state_required`. The seeded addresses carry no region, so a store that requires one for Sweden refuses to place the order with `"regionId" is required`

## Running

```bash
cd Test/E2e
npm install
npx playwright install chromium
npx playwright test
```

Point it at your own store with environment variables, the defaults describe the local 2.4.9
stand:

| Variable | Default |
| --- | --- |
| `MAGENTO_BASE_URL` | `https://localhost:8445` |
| `MAGENTO_CONTAINER` | `magento249-phpfpm-1` |
| `MAGENTO_ADMIN_PATH` | `/admin` |
| `MAGENTO_ADMIN_USER` | `admin` |
| `MAGENTO_ADMIN_PASSWORD` | `Admin123!` |
| `MAGENTO_DB_CONTAINER` | the app container with `-phpfpm-` swapped for `-db-` |

`MAGENTO_CONTAINER` is the container the seeder runs in, through `docker exec`.

## What the seeder does

`seed/seed-qliro-order.php` creates the product if it is missing, builds a guest quote, and hands
`PlaceOrder` a Qliro order, which is the same object the module builds from a `GetOrder` response.
The payment method and the shape of the fee lines come from `Test/Fixtures/qliro`, the contract
fixtures PIS pins from the Qliro sandbox, so the payload is theirs rather than ours. Flags:

- `--fixture=external-capture` which fixture the payment method comes from, the default is the
  Ironman pay later one, `QLIROPAYLATER_INVOICE14` over `INVOICE`
- `--fees=29,10` the amounts of the fee lines, their shape comes from the fee fixture
- `--no-name` leave `PaymentMethodName` out, which is what an order placed before the module
  recorded the name looks like

Worth knowing when reading the assertions: `PaymentMethodName` is the product and
`PaymentTypeCode` the instrument behind it, so the code says `INVOICE` for every pay later
product. Neither is a display name.

It prints a JSON object with the ids it created, and the global setup keeps it in `.seeded.json`.

## Coverage, and what breaks it

Reverting the fee accumulation in `OrderItemsConverter` or the name in `Block/Info/QliroOne`
turns four of the eight tests red, so they are pinned to the behaviour rather than to the markup.

## A log write that hits a deadlock

`tests/log-deadlock.spec.ts` puts a trigger on `qliroone_log` that answers the first inserts of one
log line with MariaDB's deadlock error, 1213, and checks the row that lands. The trigger and its
counter table, `qliroe2e_log_deadlock`, are dropped at the start and end of each run. The store's database user needs
the right to create a trigger (on MySQL 8 with binary logging, `SUPER` or
`log_bin_trust_function_creators`), and the server has to allow MyISAM, which keeps the counter
when the failed insert is rolled back.

## The checkout test

`checkout-guest-email.spec.ts` guards the regression where Magento refused its own
`set-payment-information` calls because the thin checkout never filled the guest email. It needs
a store whose only payment method is Qliro, because that is what makes Magento select it by
itself, which is what triggers the call. With a second method enabled the regression is invisible.

```bash
QLIRO_CHECKOUT_E2E=1 \
QLIRO_E2E_PRODUCT_URL=/some-simple-product \
npx playwright test checkout-guest-email
```

| Variable | Default |
| --- | --- |
| `QLIRO_CHECKOUT_E2E` | unset, which skips the test |
| `QLIRO_E2E_PRODUCT_URL` | `/` |
| `QLIRO_E2E_EMAIL` | `qliro-e2e@example.com` |
| `QLIRO_E2E_POSTCODE` | `11329` |
| `QLIRO_E2E_LOCALE` | `sv-SE` |
| `QLIRO_E2E_USER_AGENT` | a desktop Chrome string |

## Lines that differ from the Qliro order

`tests/line-differences-hold.spec.ts` places an order whose cart lost a line after the validate
callback passed. `seed/seed-line-differences.php` builds a cart of two products, the spec posts the
validate callback for it, and the seeder takes the Qliro order lines before it drops one product
from the quote and places the order. The order has to be on hold with a comment naming the line,
stay on hold through a later Completed status, and go to its state once released in the admin. An
order whose lines match is placed as before.

Its second part runs with `QLIRO_CHECKOUT_E2E=1` against a store on a Qliro test merchant: it pays a
real sandbox order of two products through `seed/seed-sandbox-order.php`, so the Qliro side of the
comparison is what the merchant API's GetOrder returns. An order whose lines match is not held, and
one whose cart lost a product after the payment is.

## A buyer Magento would refuse as Qliro sends them

`tests/address-text.spec.ts` covers a buyer named `Anna/Maria` `Hans (Jr)` in `St. Gallen (Ost) 2`
with a 22-character phone. Magento 2.4.8 and 2.4.9 refuse the names, 2.4.8 also the city and the
phone, and the validate callback declined such a buyer as a wrong postcode. `seed/seed-address-text.php`
builds a guest quote and puts the buyer on it the way the checkout's customer update does, the spec
posts the validate callback, and the seeder places the order from a Qliro order with the same
buyer. Validation has to pass and both addresses carry `Anna Maria` `Hans Jr`. The city and the
phone are reduced to `St Gallen Ost` and `+467012345678910` only where the store refuses them, so
2.4.8 gets those and 2.4.9 keeps them as sent. Reverting the fix declines the validation.

## The delivery the buyer chose

`tests/shipping-selection.spec.ts` covers PLIN-461, an order placed with a delivery the buyer had
already moved away from. `seed/seed-shipping-mismatch.php` leaves a quote on Flat Rate while the
Qliro side says free shipping, the tests send the validate callback to the store and place the order
from that Qliro order. The browser test holds the first of two delivery updates back on the network,
which is how the second one used to overtake it, and reads which delivery the quote ended on.
Reverting the fix turns all four red.

## A secondary option of the merchant's own

`tests/secondary-option.spec.ts` covers PLIN-492. The fixture module stands in for a merchant's code:
it adds two pickup points to Flat Rate on `qliroone_shipping_method_build_after`, only for a quote
with the e2e product so a manual checkout on the same store is left alone, and on
`qliroone_shipping_method_update_before` records the option it got in
`var/qliro-e2e/secondary-option-<quote id>.json`, setting `can_save_quote` when the option differs
from the last one recorded. One test reads the pickup points from the shipping methods callback,
the others select an option through the checkout's own model and read what was recorded.
Reverting the fix turns three of the five red.

The same spec sends Qliro's validate callback for a quote from `seed/seed-shipping-mismatch.php`
with a method and a `SelectedShippingSecondaryOption`, and reads what the observer recorded, with
`validateCallback` true. It also places orders whose Qliro shipping line holds an option in its
metadata, or none, and reads the option on the order's payment.

## A bundle priced by its children

`tests/dynamic-bundle.spec.ts` needs Qliro, so it runs only with `QLIRO_CHECKOUT_E2E=1`, and seeds its
own orders through `seed/seed-sandbox-order.php --bundle`, which creates `QLIRO-E2E-BUNDLE` on its first
run with one child at 4.79 and one at 34.00. It checks the lines and the reservation Qliro holds, then
captures one order by its invoice and one by a shipment, and reads what Qliro captured with
`seed/qliro-transactions.php`. It switches the two capture settings for its run and puts them back.
Reverting the fix turns all three red. The invoice Magento creates when Qliro confirms a shipment
capture is left to the unit tests, the sandbox cannot call back a local store. The store needs:

- a Qliro test merchant on staging
- a tax rule that taxes Taxable Goods in Sweden, the seeder refuses a child without VAT
- `SE` left out of `general/region/state_required`
- `Test/E2e/seed/seed-sandbox-order.php` and `Test/E2e/seed/qliro-transactions.php` in `var/`

```bash
QLIRO_CHECKOUT_E2E=1 MAGENTO_SKIP_SEED=1 npx playwright test dynamic-bundle
```

## A capture confirmed before the shipment is saved

`tests/capture-confirmed-early.spec.ts` needs Qliro, so it runs only with `QLIRO_CHECKOUT_E2E=1`, and
seeds its own orders, so `MAGENTO_SKIP_SEED=1` is fine. `seed/seed-sandbox-order.php` places a real
sandbox order: the module creates the Qliro order, the buyer's side is completed over Qliro's checkout
webapi with invoice and the staging pass-through personal number, and the module places the order.
The test then ships it over REST, which captures it at Qliro. The store needs:

- a Qliro test merchant on staging, `payment/qliroone/api/capture_on_shipment 1`
- `SE` left out of `general/region/state_required`
- `Test/E2e/seed/seed-sandbox-order.php` and `Test/E2e/seed/capture-reconciliation.php` in `var/`
- `Test/E2e/fixture/QliroE2e/EarlyCaptureCallback` copied to `app/code/QliroE2e/EarlyCaptureCallback`
  and enabled. It sends Qliro's capture callback from inside the shipment save, which is what Qliro
  does half a second after the capture and what the sandbox cannot do to a local store
- `MAGENTO_INTERNAL_URL`, the store as the container reaches it, when it is not the app container on
  port 8443

The callback then finds no record of the capture, as it did in production. Without the fix the
order stays without an invoice and both tests fail at the reconciliation.

## A capture sent again after its answer was lost

`tests/capture-retry.spec.ts` needs Qliro, so it runs only with `QLIRO_CHECKOUT_E2E=1`, and seeds its own
orders. The fixture module sends the first capture to Qliro for real and then fails the call the way a
timeout does, so Qliro holds the capture and Magento rolls the document back. The spec sends Qliro's
notification of that capture to the store, then creates the same invoice in the admin, or the same
shipment over REST, again. Qliro refuses the repeat as `DUPLICATE_REQUEST`, and the document has to
complete with the one capture Qliro made. The store needs:

- a Qliro test merchant on staging, `payment/qliroone/api/capture_on_invoice 1` and `capture_on_shipment 1`
- `SE` left out of `general/region/state_required`
- `Test/E2e/seed/seed-sandbox-order.php`, `Test/E2e/seed/capture-reconciliation.php` and
  `Test/E2e/seed/capture-retry.php` in `var/`
- `Test/E2e/fixture/QliroE2e/LostCaptureAnswer` copied to `app/code/QliroE2e/LostCaptureAnswer` and
  enabled. It acts only on a Qliro order the spec names in `var/qliro-e2e/lose-capture-<qliro order id>`
- `MAGENTO_INTERNAL_URL`, as for the test above

Without the fix both retries fail, the invoice says "Request to Qliro One has failed." after the lost
answer.

## Invoices recorded on the preauthorization

`tests/capture-relink.spec.ts` needs Qliro, so it runs only with `QLIRO_CHECKOUT_E2E=1`, and seeds its
own orders through `seed/seed-sandbox-order.php`. It invoices a real sandbox order over REST, which
captures it, then `seed/capture-relink.php break` puts the invoices back on the preauthorization with the
status row the refusal left, as before 1.8.2. A refund is refused by Qliro until
`qliroone:capture:relink` moves the invoice onto its capture, then it goes through. Two invoices on one
preauthorization each get their own capture back, and an order refunded in part is left alone. The store
needs:

- a Qliro test merchant on staging, `payment/qliroone/api/capture_on_invoice 1`
- `SE` left out of `general/region/state_required`
- `Test/E2e/seed/seed-sandbox-order.php` and `Test/E2e/seed/capture-relink.php` in `var/`

```bash
QLIRO_CHECKOUT_E2E=1 MAGENTO_SKIP_SEED=1 npx playwright test capture-relink
```

## Purchase tracking on the success page

`tests/success-page-tracking.spec.ts` checks the purchase `Magento_GoogleGtag` pushes to
`window.dataLayer`. The fixture module puts a seeded order on the success session, which is the last
step of `PollPending`, and records each success event a server-side listener would get in
`var/qliro-e2e/success-events-<order id>.log`. A success page request whose page never ran in a
browser, as when the buyer is still in a bank app on mobile, must leave the purchase for the page
they see, while core's event stays once per order. A page that has loaded must not count the
purchase again on a reload, and one whose report never arrives repeats it on every render.

The fixture puts any order on the caller's session, so besides developer mode it wants the secret
the spec writes to `var/qliro-e2e-secret` with `docker exec` before it runs. A store without that
file answers 404.

## The merchant reference, once per order

`tests/merchant-reference-once.spec.ts` needs Qliro, so it runs only with `QLIRO_CHECKOUT_E2E=1`, and
seeds its own orders through `seed/seed-sandbox-order.php`. It sends Qliro's Completed callback to the
store again and counts the `updatemerchantreference` calls `seed/merchant-reference.php` reads from
`qliroone_log`: one per order. Its second test takes the mark off a placed order and fails the next
order save with the fixture module, as a store whose save failed after the call is left: the
callback answers 500, Qliro's repeat must not send the number again, and the refusal Qliro gives for
a number the order already carries is no failure. Without the fix the number goes out twice and both
refusals are logged as errors. The store needs:

- a Qliro test merchant on staging, `payment/qliroone/merchant/use_increment_id_as_reference 0`
- order numbers the Qliro merchant has not seen, a shared test merchant refuses a taken one
- `SE` left out of `general/region/state_required`
- `Test/E2e/seed/seed-sandbox-order.php` and `Test/E2e/seed/merchant-reference.php` in `var/`
- `Test/E2e/fixture/QliroE2e/FailingOrderSave` copied to `app/code/QliroE2e/FailingOrderSave` and
  enabled. It fails one save of an order named in `var/qliro-e2e/fail-order-save-<increment id>`

```bash
QLIRO_CHECKOUT_E2E=1 MAGENTO_SKIP_SEED=1 npx playwright test merchant-reference-once
```

## The order confirmation

`tests/order-confirmation.spec.ts` checks that the confirmation goes out only once Qliro has approved
the purchase. It places orders with `Completed`, `InProcess` and `OnHold`, sends the later status on
the store's own checkoutStatus callback and counts the confirmations each buyer got. Qliro does not
know these orders, so the callback keeps the status it was sent. It reads the store's mail from a
MailCatcher, `MAGENTO_MAIL_URL`, `http://localhost:1090` by default, needs
`sales_email/general/async_sending 0` and check / money order enabled for the case of another
payment method. Reverting the observer turns three of the five red.

## A shipment mapped from a payload

`tests/shipment-mapping.spec.ts` maps a shipment payload into a new Qliro shipment with the store's
own container mapper and DI, through `seed/map-shipment.php`. It needs no order and no Qliro, so
`MAGENTO_SKIP_SEED=1` is fine. Without the fix both tests fail on the uninitialised order items.

## An order paid in another display currency

`tests/paid-currency.spec.ts` with `seed/seed-paid-currency.php`, copied to `var/` like the other
seeds. The first step builds the cart in the currency the buyer switched to. Qliro's delivery
methods call and the checkout status push that places the order then run in processes of their
own, as they do on a store: without the buyer's session, so without their currency, and both save
the quote. The order must be in that currency at the cart's rate, with the total
Qliro was paid. It needs a display currency that is not the store's default and a rate to it (use
one with more than 4 decimals, the quote keeps 4), so it is off unless asked for:

```bash
E2E_PAY_CURRENCY=EUR MAGENTO_SKIP_SEED=1 npx playwright test paid-currency
```

## The invoice fee on credit memos

`tests/credit-memo-fee.spec.ts` seeds an order with a fee, invoices it offline and refunds it from the
invoice in three offline credit memos through `seed/credit-memo-fee.php`. The memo that leaves 0.50 of
the order unrefunded must not return the fee, the one that refunds the rest must, and the admin view of
each saved memo shows the fee only on the last. Its second test places the order in another display
currency of the store and runs only with `E2E_PAY_CURRENCY` set, as `tests/paid-currency.spec.ts` does.
`seed/seed-qliro-order.php` takes `--price` for the line's price and `--currency` for the order's
currency for it. Reverting the fix turns both red.

## A shipping provider notification before the order

`tests/shipping-notification.spec.ts` with `seed/shipping-notification.php`. The seed makes a quote
and its link with no order, the test posts Qliro's shipping provider notification to the store's
callback and then places the order through `PlaceOrder`. Qliro takes a notification as delivered only
when the body's `CallbackResponse` is `received`, so every accepted one must answer that. The one sent
before the order exists is accepted and its shipping description lands on the order. A later one
before placement replaces it, and a redelivery of an older one, by Qliro's `Timestamp`, replaces nothing. With the Qliro order locked, as a placement holds it, the store answers
409 without `received` and Qliro's retry is applied. On main the first three answer 404.

```bash
MAGENTO_SKIP_SEED=1 npx playwright test shipping-notification
```

## A refused checkout status push

`tests/checkout-status-refusal.spec.ts` sends Qliro's checkout status push to the store and reads the
cause in the answer: no link for the Qliro order, a status the order cannot take, and a placement that
fails. It seeds its own orders, so `MAGENTO_SKIP_SEED=1` is fine. The placement needs Qliro:
`seed/seed-sandbox-order.php --unplaced` leaves a paid sandbox order without a Magento order, the
test takes the product out of stock, pushes Completed, then puts it back and pushes again. That one
runs only with `QLIRO_CHECKOUT_E2E=1`. The store needs:

- `Test/E2e/seed/checkout-status.php` in `var/`, and for the placement `Test/E2e/seed/seed-sandbox-order.php`
- for the placement, a Qliro test merchant on staging and `SE` left out of `general/region/state_required`
- a store the sandbox cannot call back, or Qliro's own push places the order before the test does

```bash
QLIRO_CHECKOUT_E2E=1 MAGENTO_SKIP_SEED=1 npx playwright test checkout-status-refusal
```

On a module without the fix all three fail, each answered "Order not found".

## A transaction status push without an order

`tests/transaction-status-without-order.spec.ts` sends Qliro's transaction status push to the store.
A push for a Qliro order with no link, or with a link and no Magento order, is answered `received`
with a `Message`, since Qliro resends anything else. A push for a cancelled order's deactivated link
is stored for that order. A capture on an active link without an order is answered 500, since the order may
still be placed. A push that cannot be stored (a trigger makes the insert fail) is answered
500, and its retry is received. No Qliro calls, it seeds its own orders. The store needs
`Test/E2e/seed/transaction-status.php` in `var/`.

```bash
MAGENTO_SKIP_SEED=1 npx playwright test transaction-status-without-order
```

On a module without the fix all five fail, each answered "Order not found" with 500.
