# Change Log

## [1.9.10] - 2026-12-29

### Security

- Downloading the logs and the settings in the admin checks the login and the "QliroOne Download Logs" permission again, as it did before 1.6.7
- The settings file hides replaced API keys, as it does the current ones
- The cookie that brings a buyer back to the pending page is signed, so it opens only the order the store wrote into it. A payment under way during the upgrade is still placed, but its buyer can land in the cart instead of on the success page

### Fixed

- A log or settings download that fails brings the admin back to the settings with a message instead of an error page
- Magento no longer renders its own checkout behind the redirect to the Qliro checkout
- The minicart is refreshed after a Qliro order instead of showing the paid cart
- Fees from Qliro are added to the base totals of the order too, converted at the order's rate on the order, its invoices and credit memos, and their VAT is in the tax amounts and the tax report. The fee row shows the price without VAT where subtotals are shown without tax, so the rows add up. Documents of orders placed before the upgrade are totalled as before
- A checkout status push is refused, for Qliro to send again, when the status cannot be read from Qliro. The pushed status was applied before
- A purchase Qliro refused before the store had an order no longer places one just to cancel it, and the buyer keeps the cart
- The lock on the cart, login and logout during a payment ends after 30 minutes, and its message names the checkout as the way out (new `locked_at` column)
- With Unifaun or Ingrid the order gets the delivery price Qliro charges, not the one the browser sent
- With Unifaun or Ingrid a delivery price in another currency than the store's base currency was converted twice

## [1.9.9] - 2026-12-23

### Fixed

- With shipping prices that include VAT, the delivery options sent to Qliro carried the same price with and without VAT: the rates were collected again after the totals and overwrote the price without VAT. They are now collected once, inside the totals
- A free delivery from nShift (Unifaun) or Ingrid was charged at the carrier's fallback price, which can be 999999999, and a first price of zero was not stored. Zero is now a price; the fallback is used only when no price is known. A new link starts with no nShift price instead of 0, so the fallback still covers a checkout Qliro has not reported a price for
- The checkout could be blocked by Magento's Content Security Policy, enforced on the checkout page since 2.4.7: the whitelist now covers Qliro's hosts for scripts, frames, requests, images, styles and fonts, and the PaymentIQ hosts for requests

## [1.9.8] - 2026-12-23

### Fixed

- In the embedded iframe mode, a guest who opened Qliro, went back and corrected the email got the order and its confirmation on the old one: Qliro keeps the email its order was created with. The widget is now fetched again when the guest email changes, and a Qliro order still in process that was created with another email is replaced. The link keeps only a keyed hash of that email (new `guest_email_hash` column). An email Qliro reports back no longer overwrites the one typed in the checkout, it only fills an empty one

## [1.9.7] - 2026-12-23

### Fixed

- On Magento 2.4.9 the checkout started over when the Qliro order had the buyer's name but no mobile number yet: Magento refused to save the cart without a phone number. While the checkout is open the cart is now saved whichever address field is missing, not only the name. Validating and placing the order still check the address in full

## [1.9.4] - 2026-12-02

### Fixed

- A cart with a dynamic bundle could be declined at validation with "lines differ": when the buyer's details came in, the cart was saved twice in one request, Magento gave the bundle's parts their catalog price with VAT on the second save, and Qliro got that price as the price without VAT. The module's saves of the cart no longer let Magento rebuild the bundle, also in the validation callback, and the order lines are built from the cart as it is, not from lines built earlier in the request

## [1.9.3] - 2026-11-27

### Fixed

- On Magento 2.4.9 a company buyer, most often Norwegian, could not get through the checkout: Qliro has the company's address before its contact name, and Magento refused to save the cart with "The shipping address contains invalid data: "First Name" is a required value". The checkout showed "Couldn't fetch the QliroOne order" and started over, and the shipping methods callback declined. While the checkout is open the cart is now saved without a name; placing the order still checks the address in full, and by then Qliro has the name

## [1.9.2] - 2026-11-26

### Added

- "Only allow private customers" in the Qliro settings. With it on, every Qliro order is created for private customers only, so the checkout offers no company option, also to a buyer who typed a company in Magento. Recurring payments of subscriptions are sent for a private customer too. "Only use B2B checkout on companies" is hidden and has no effect while it is on. Off by default

## [1.9.1] - 2026-11-24

### Fixed

- Saving a configuration section failed with "Warning: Array to string conversion in Plugin/Magento/Config/RememberReplacedCredentials.php" when it held a multiselect or a table field of any module: the plugin that keeps the replaced API key and secret runs for every setting and read each value as a string. Since 1.8.52. It now looks only at the four settings it watches
- Log Retention refuses a value that is not text, as it refuses any other that is no number of days, instead of failing with the same warning. No form posts one
- Recurring frequency options saved as text, with `bin/magento config:set`, made the payment section fail to open. They are read as no options

### Added

- `Test/Unit/Etc/ConfigSaveTest.php` runs every setting of `etc/adminhtml/system.xml` and a few of other modules through the save plugin, and the module's backend models, in every shape a form posts: text, nothing, a multiselect, a table field, a file. Every public method of the plugin is run, and what a backend model stored is read back. A PHP warning fails it. It also fails when a plugin on the save path or on a backend model, a replaced class of that path, an observer of a configuration save or a backend model is added without being run there
- `Test/E2e/tests/config-save.spec.ts` saves every section of Stores > Configuration at the default scope and at a website

## [1.9.0] - 2026-11-17

### Changed

- The release after 1.8.52 is numbered 1.9.0. It holds 1.8.53 to 1.8.60 below and no other change

## [1.8.60] - 2026-11-17

### Fixed

- A transaction status push for a Qliro order the store has no link for, or whose link has no Magento order, was answered "Order not found" with 500, so Qliro resent it until it gave up. Most are Reversal pushes for checkouts that never became an order. It is now answered `received` with 200 and a `Message` saying which of the two it was and that nothing was updated, and the same is logged with the push's merchant reference: as a warning for a successful capture or debit, else at info. Qliro stops resending only when the body says `received`. A successful capture or debit on an active link without an order is the exception: the order may still be placed, so it is answered "Order not placed yet" with 500 and Qliro sends it again. A push whose status could not be stored, or whose link lookup failed, is answered "Transaction status could not be applied" with 500, so Qliro sends it again
- A push for an order whose link was deactivated, a cancelled or refused one, was answered "Order not found" as well, so its status was never applied. A deactivated link is now looked up too, the one with the order first

### Added

- `Test/E2e/tests/transaction-status-without-order.spec.ts` with `seed/transaction-status.php`: pushes for no link, a link without an order, a capture before the order, a deactivated link and a status that cannot be stored

## [1.8.59] - 2026-11-17

### Added

- `bin/magento qliroone:capture:relink` moves invoices that carry a Qliro preauthorization onto the capture. From 1.7.17 to 1.8.1 an invoice Qliro refused as already shipped took the id from the refusal, which is the preauthorization, and Qliro refunds against a capture only, so a credit memo of such an invoice was refused. The command finds those orders by the status row the refusal left, reads each order at Qliro and gives every such invoice the capture of its amount that no other invoice carries, with the captured amount, and notes it on the order. Of captures of one amount a settled one goes first, then the oldest, and the next invoice gets the one after it; a capture within half an öre per unit is taken too, a per unit discount is divided to the öre. The other invoices of the order get their captured amount as well, since a refund splits by it across the captures that have one and ignores the rest. So an order changes as a whole or not at all: when one of its invoices has no settled capture that fits or carries no Qliro capture, a settled capture is carried by no invoice, or Qliro already refunded part of the order and it is not known from which capture, the whole order is listed for a manual check. The status row the refusal left is marked Success, so `qliroone:capture:reconcile` no longer applies the preauthorization's status to the order. `--from` and `--to` limit the period by invoice date, `--order` takes increment ids, `--dry-run` asks Qliro and lists without changing anything. It asks for `--from` or `--order`
- The status row of a capture Qliro refused as already shipped keeps its message, `Capture already registered at Qliro (<trigger>)`, now named in `Payment::ADOPTED_CAPTURE_MESSAGE`
- Unit tests for the command, the relink, the order held as a whole and the choice between captures of one amount
- `Test/E2e/tests/capture-relink.spec.ts` with `seed/capture-relink.php`, against the Qliro sandbox: an invoice put back on the preauthorization is refused a refund, the command moves it onto the capture, and the refund then goes through; two invoices put on one preauthorization each get their own capture back

## [1.8.58] - 2026-11-17

### Fixed

- A cancellation Qliro refuses or does not answer is no longer silent. Magento still cancels the order, because the module itself cancels orders Qliro already refused or failed and those must close, but the order history now says Qliro did not cancel the payment and that the amount may still be reserved, and the admin who cancelled it sees the same warning. Before, the refusal went to the debug log only
- A cancel of an order already cancelled in Qliro's Merchant Hub counts as done. The module meant to treat Qliro's `ORDER_HAS_BEEN_CANCELLED` that way, but the check never saw the code, which reaches it inside the exception every refusal is wrapped in

### Added

- `Test/E2e/tests/cancel-refused.spec.ts`: an admin cancel of a seeded order whose Qliro order the configured merchant does not know. Needs `seed/seed-qliro-order.php` in the store's `var/` and credentials Qliro refuses

## [1.8.57] - 2026-11-13

### Fixed

- A refund goes to Qliro as one line per VAT rate, not one line at 0% VAT when the credit memo mixes rates
- Products count at their own rate after discount, shipping at the order's shipping rate, the invoice fee at Qliro's rate; adjustments follow those amounts
- A refund spread over several captures puts each rate on the captures that charged it, up to what each has left under that rate, so every Qliro invoice books its own VAT. Captures made before this release have nothing recorded and take the credit memo's mix
- The refund line's reference always names its rate (`Refund-25`), also when the refund has one rate. Qliro refuses a reference and inc VAT price it already holds on the capture at another ex VAT price, which a plain `Refund` could meet from an earlier refund of the same sum

### Added

- Each capture records what it holds under each VAT rate on the payment (`qliro_capture_vat`), and each refund what it took back once Qliro confirms it
- Unit tests for the split by rate, the split per capture and the ledger

## [1.8.56] - 2026-11-09

### Fixed

- A buyer whose name, city or phone Magento 2.4.8 or 2.4.9 refuses can pay again. Since 2.4.8 Magento checks a guest's address, and the validate callback declined such a buyer as a wrong postcode: on both versions for a name with `/` or parentheses, on 2.4.8 also for a city with a dot or a digit (`St. Gallen`) or a phone over 20 characters. A name, city or phone from Qliro that the store's own address check refuses is now reduced to what both versions accept before it reaches the quote: the city keeps letters, spaces, `-` and `'`, names lose the characters Magento's name check refuses, and a long phone keeps only its digits and a leading `+`. A value the store accepts is kept as sent, so a 2.4.9 store keeps `St. Gallen` and a store before 2.4.8 changes nothing. A value with nothing left keeps what the quote holds

### Added

- Unit tests that check every reduced value against copies of the 2.4.8 and 2.4.9 address checks, and that only a value the store refuses is reduced
- `Test/E2e/tests/address-text.spec.ts` with `seed/seed-address-text.php`: such a buyer passes the validate callback and the order carries the reduced values

## [1.8.52] - 2026-11-05

### Fixed

- A callback refused because its token did not verify with the API secret, or was issued for another merchant API key, is logged at warning with the reason. These were at debug, so a store whose older orders stopped updating after a credentials change had nothing to see: Qliro's capture and refund pushes for those orders were answered "Authenticate error" and their status rows never moved. The callback urls are open to anyone, so the warning is rate limited per store: once an hour for a wrong secret, once an hour per presented key for another key, at most five keys an hour plus one line per key the store replaced. The rest goes to debug, and a caller who knows the merchant key can take the hourly lines. A malformed token stays at debug, now with the reason, and so does a refused checkout token, which concerns one customer
- Changing the Merchant API Key or Secret, or ticking "Use Default" or "Use system value" on one that was set, keeps the pair in use before, encrypted, for each website that used it then, the last five pairs per website. Callback tokens signed with a kept pair are accepted on that website for as many days after the change as the new setting Callback > Accept Replaced API Credentials (days) says, 90 by default. A change at the default scope keeps, for each website inheriting the changed half, the pair that website used, its own other half included. Each acceptance is logged at info, once an hour. Checkout tokens live two hours and are never accepted with a kept pair
- Setting the window to 0 refuses those tokens and drops every kept pair, so raising it later revives none; nothing is kept while it is 0. Changing the API type drops the pairs of that website, every pair at the default scope, and keeps none from the rest of that save, so a sandbox pair is not accepted in production. Change the credentials before or with the API type: credentials changed in a later save keep the pair of the previous type
- Only a change saved from the admin or with `bin/magento config:set` from this release on is kept, not one deployed through `env.php`, `config.php` or `app:config:import`. A store that changed its credentials earlier can save the old pair once and then the current one again: both changes are kept, and tokens of either pair are accepted from then on. The list is a sensitive setting, so `app:config:dump` leaves it out. It is not re-encrypted by an encryption key change; once the old key is removed from `env.php`, it reads as empty
- A kept pair replaced longer ago than the longest window the setting allows, 1095 days, is dropped the next time a pair is kept, so an old secret does not stay in the database for good

### Added

- Unit tests for the refusal levels, reasons and rate limit, tokens signed with a kept pair, where a kept pair is accepted, the pairs kept or dropped on each kind of change, and the new setting
- `Test/E2e/tests/callback-credentials.spec.ts` with `seed/callback-credentials.php`: Qliro's capture status push for an order created before the credentials change, with the window on and off


## [1.8.51] - 2026-11-05

### Added

- A customer can remove the saved card of a cancelled subscription from My Subscriptions through Qliro. Qliro deletes the card token, the subscription shows the card as removed, and the original order gets a comment saying so. The card of an active subscription stays: its next recurring order would be charged to a card Qliro no longer has, so the customer cancels the subscription first. A card Qliro already deleted or never had counts as removed, and the order comment says which
- The sales order grid has a Saved Card Removed column, hidden by default
- `qliroone_recurring_info.saved_credit_card_removed_at`, set when Qliro deleted the card. The card id stays on the row

### Fixed

- The recurring orders cron saved each subscription it had loaded once the order was placed, so a subscription cancelled while the cron ran became active again. It now moves the next order date only, and only on a subscription still active
- With more than one subscription on the page, Cancel Subscription bound every cancel button to every subscription's form: one click opened a confirmation per subscription, and confirming the one on top could cancel another subscription than the one clicked. Each confirmation now belongs to its own form


## [1.8.50] - 2026-11-04

### Fixed

- A cart emptied in another tab while the checkout was open sent Qliro an order update and then a new order with no lines. Qliro refused both, and the link was left without a Qliro order, so the next read went out as `GET orders/*`. Neither the create nor the update is sent now for a request without a product or bundle line. The quote id, the reason and the cart items are logged. An empty cart sends the buyer back to the cart with a message: the checkout page redirects, the cart refresh and the embedded snippet answer with the cart URL. A cart whose products all have no Qliro line, such as downloadable products without a type handler, says so in place of the widget, so another payment method can be chosen
- A placeholder in an API endpoint left empty by an empty string or `false` went out as an empty path segment. It is refused before the call like a missing value
- Reading a checkout's Qliro order and polling for its placement stop before the call when the link has no Qliro order id

### Added

- Unit tests for the refusal on create and update, the cart redirect of the page and both ajax calls, the endpoint placeholders and the polls without a Qliro order id
- `Test/E2e/tests/checkout-emptied-cart.spec.ts`, against the Qliro sandbox: the cart is emptied while the checkout is open and the refresh lands on the cart with the message, with no create or update without lines and no `orders/*` in the log. Off unless `QLIRO_CHECKOUT_E2E=1`


## [1.8.49] - 2026-11-04

### Fixed

- Qliro's checkout status push was answered "Order not found" with 500 whatever went wrong, so Qliro's logs could not tell a missing order from a failed placement. The answer now names the cause: "Link not found" with 404 when the store has no active link for the Qliro order, "Order placement failed: <error>" when placing the order threw, and "Order status could not be applied" when the order would not take the status, followed by the status Magento does not handle or by the error. The last two stay 500. The error is one line of at most 200 characters. Qliro counts a push as delivered only when the body says `received`, so it keeps retrying all three as before
- A placement failure is logged as "Order placement failed: <error>" with the Qliro order id
- A database error is named in the answer but not quoted, since Qliro logs the answer and the error's text can hold the values of a row. The store's log keeps the whole message
- A database error while looking up the link no longer counts as a missing link, so it no longer tries to cancel the Qliro order

### Added

- `Test/E2e/tests/checkout-status-refusal.spec.ts` with `seed/checkout-status.php`, and `--unplaced` on `seed/seed-sandbox-order.php`: a push for an unknown Qliro order, a status the order cannot take, and, against the Qliro sandbox, a paid order whose product sold out, then its retry once the product is back


## [1.8.48] - 2026-11-04

### Fixed

- Qliro's shipping provider notification is answered `{"CallbackResponse": "received"}` once it is handled. Qliro takes a notification as delivered only on that body, whatever the HTTP status, so the old answers "Shipping Provider Update handled successfully" and "already handled" counted as failures and were sent again, about nine times per order
- A notification that arrives before the Magento order is placed is kept against the link and answered `received`, where it was answered 404 until the order existed. The placement puts it on the order before the order confirmation goes out and saves it with the order's status; the kept one is dropped only after that save, so a failed save leaves it for a later checkout status push. A later notification before placement replaces the kept one, one after placement is applied to the order and drops the kept one. A refused order does not get it at placement, nor a canceled one later. A notification for a refused or replaced checkout, whose link is inactive, is kept and acknowledged rather than answered 500 again and again
- Updates are ordered by Qliro's `Timestamp`, which Qliro keeps on a redelivery, so an older update sent again after a newer one replaces neither the kept one nor the one on the order. The module read the field as `TimeStamp` and never got it, the accessors are now `getTimestamp`/`setTimestamp`
- An update the order held from before times were kept takes the time of its first redelivery, so an older update redelivered after it does not replace it
- While another process holds the Qliro order's lock, as a placement does, the store waits up to 0.8 seconds and then answers 409 without `received`, so Qliro sends it again
- A notification whose payload lacks the carrier name or id no longer fails on the shipping description, the order keeps its description and gets the payload. The provider is compared without case, so `unifaun` and `ingrid` also name the carrier

### Added

- Table `qliroone_pending_shipping_update`, and cron `qliroone_prune_pending_shipping_updates` that drops updates kept longer than 30 days, of orders never placed
- Unit tests for the notification handler and the kept update, `Test/E2e/tests/shipping-notification.spec.ts` with `Test/E2e/seed/shipping-notification.php`


## [1.8.47] - 2026-11-04

### Fixed

- The secondary option of a shipping method that is not Unifaun or Ingrid, a pickup point for example, reached merchant code only through the browser update, so an observer kept the old option when that update was late or lost. The validate callback of an accepted order now dispatches `qliroone_shipping_method_update_before` with Qliro's method and `SelectedShippingSecondaryOption`, in the quote's store view. `can_save_quote` starts true when the callback moved the quote to Qliro's method, and the quote is saved when it is true after the observers. The container carries `qliro_validate_callback` true and `qliro_order_validated` false, also on a resent callback, since the callback may still write the quote. Observers run after the validation, changes to `shipping_method` and `shipping_price` are ignored there, and a quote whose grand total or shipping an observer changed is not saved, since Qliro has confirmed the totals it validated. Other quote changes are saved as they are. A failing observer or save is logged and the order is accepted
- An order placed from a Qliro checkout keeps the option of Qliro's shipping line, `ShippingMethodSecondaryOptionMerchantReference` in its metadata, as `qliro_shipping_secondary_option` in the payment's additional information. The log of an order placed with another delivery than the Qliro order names the option

### Added

- Unit tests for the option on the validate callback and on placement
- `Test/E2e/tests/secondary-option.spec.ts`: the validate callback passes the option on, also with a corrected method, and the placed order keeps it


## [1.8.46] - 2026-11-04

### Fixed

- A log line whose insert into `qliroone_log` hit a database deadlock was lost on the retry, or stored without its message and level. The first attempt replaced the record with its formatted part, so the next one read the wrong array. The row is now built once and every attempt inserts the same values. After the third deadlock the write still gives up without an error

### Added

- `Test/Unit/Model/Logger/HandlerTest.php` and `Test/E2e/tests/log-deadlock.spec.ts` with `seed/log-deadlock.php`, which fails the first inserts of a log line with MariaDB's deadlock error through a trigger


## [1.8.45] - 2026-11-04

### Fixed

- The Magento order number went to Qliro twice on stores that do not use the increment id as the reference, and Qliro refused the second call with "Order has reference set to 'N' already". The mark that the number was sent was saved with the order at the end of the status update, so when that save failed Qliro repeated its callback and the number went out again. The mark is now saved on the payment before the call
- A refusal saying the order already carries the number being sent is a success: no critical "Failed to set the Magento order reference", and the API line is logged as info. The same refusal for another number, or "Order with reference 'N' already exists", is still a failure
- A subscription order placed with Qliro's status Completed sent the number with no mark at all, it now takes the same mark

### Added

- Unit tests for the mark saved before the call, a second callback, the refusal for the same and for another number, and the log level of an expected refusal
- `Test/E2e/tests/merchant-reference-once.spec.ts` against the Qliro sandbox, with `seed/merchant-reference.php` and the fixture module `QliroE2e_FailingOrderSave`: repeated callbacks send the number once, and a failed order save after the call does not send it again


## [1.8.44] - 2026-11-04

### Fixed

- A credit memo returned the invoice fee before the whole order was refunded. The check compared whole units only, so 99.10 refunded of 99.60 counted as full, and it added the refunded total in the base currency to the order's and the memo's totals and the fee in the order currency, so on a store whose order currency differs from the base currency the fee was returned too early or kept. Every amount is now in the order currency and compared to the cent
- The fee read for one credit memo was kept for the next one in the same request, whatever order it belonged to
- The view of a saved credit memo counted it twice, once in the order's refunded total and once on its own, so an early memo of a fully refunded order showed the fee it never returned. A saved memo now counts the memos before it

### Added

- Unit tests for the fee refund check: short of the order by less than a unit, refunded in full, an order in a currency other than the base one, and a saved memo
- `Test/E2e/tests/credit-memo-fee.spec.ts` with `seed/credit-memo-fee.php`: credit memos from the invoice, refunded offline, short by 0.50, then in full, and an order in another display currency when `E2E_PAY_CURRENCY` is set. `seed/seed-qliro-order.php` takes `--price` and `--currency`


## [1.8.43] - 2026-11-04

### Added

- Static analysis in CI: PHPStan at level 5 with a baseline of the errors that exist today, and the Magento coding standard (errors) over all production code and templates. Both run locally with `composer static-analysis`, see CONTRIBUTING.md

### Fixed

- The order pending page escapes the loader image URL, the loader text and the poll URL it writes into its JSON config, so a translation or URL holding a quote no longer breaks the page

### Removed

- `Jenkinsfile`. It targeted a Magento 2.3 Jenkins agent and reported to Bitbucket. CI is GitHub Actions in `.github/workflows`


## [1.8.42] - 2026-11-04

### Fixed

- A blank value Qliro sends for an address field (name, street, city, postcode, company, email, phone) no longer overwrites what the quote holds. Only a null was skipped before, so an empty or whitespace string replaced a working value, and a required field left empty failed the order placement. A blank postcode no longer counts as an address that may replace the country, and a blank country is not one

### Added

- `AddressConverterTest`: blank fields keep the quote's values, a blank postcode keeps the country


## [1.8.41] - 2026-11-04

### Fixed

- An order no longer gets a status that is not assigned to its state. A capture Qliro put on hold set the order to `pending_payment` and kept its old status, and placing the order did the same before Qliro completed it, so the order stood on pairs such as `pending_payment` / `pending` that Magento has no row for, and the order grid and its status filter missed it. These orders now get the default status of `pending_payment`
- The New Order Status from the settings is used only while it is assigned to `new`. If the merchant unassigned it, the order gets the default status of `new` and a warning is logged
- A checkout status delivered again after the order was invoiced, shipped or closed no longer moves the order back. A repeated `Completed` set an invoiced order back to `new`, and a repeated `OnHold` set it to `payment_review`. The order now stays as it is and a warning is logged. A held order that is still in checkout keeps its hold and gets the new state as the state it returns to when it is released, also when the order is placed
- A refused subscription order that was held is released and canceled, as one that was not held
- A capture Qliro returns OnHold no longer takes a held order off hold. The order stays on hold, returns to `pending_payment` when released, and the order history says so. Before, the handlers set `pending_payment` over the hold, so an order held for a failed capture lost its hold without `unhold()`

### Changed

- `Qliro\QliroOne\Model\Order\StateStatus` is the one class that decides the state and status of an order. It replaces `HoldAwareState` from 1.8.22, removed, whose hold handling is now `StateStatus::setKeepingHold()`, and the status check `CaptureHold` from 1.8.27 did after a released hold, now `StateStatus::keepAssigned()` and `isAssigned()`. `CaptureHold` takes `StateStatus` in its constructor. As before, the authorization on a held order that returns to the same state keeps the status it returns to. A status not assigned after a released hold now gives the state's default when assigned, else its first assigned status, and is logged as a warning too

### Added

- `Model/Order/StateStatus`, `Test/Unit/Model/Order/StateStatusTest`, `PaymentAuthorizationStateTest` and `Handler/CaptureOnHoldTest`
- `Test/E2e/tests/status-for-state.spec.ts`: an order placed while Qliro is in process, a repeated `Completed` and `OnHold` on an invoiced order, a capture put on hold, and a New Order Status not assigned to `new`, each checked against the statuses assigned to the state and the order grid


## [1.8.40] - 2026-11-04

### Fixed

- An invoice or shipment captured again after Qliro did not answer the first capture fails no longer. The retry goes under the same `RequestId`, and Qliro refuses it with `DUPLICATE_REQUEST` because the first one was booked. The module now reads the order at Qliro and completes the document with the capture the first attempt made: its transaction id goes on the payment, and the OM status row and the captured units are recorded as for an answered capture
- Only a capture of exactly the amount sent that no invoice and no OM status row of a document holds is taken for the first attempt. Qliro's own notification of the lost capture does not count as a record. When none or more than one fits, the document is refused with a message to check the order in Qliro Merchant Hub
- A capture is sent and recorded under a lock on the Qliro order, so a second request sending the same capture meanwhile finds it on the books instead of taking it for a lost one. A shipment captures inside its own save transaction, where its rows show only with the commit, and Magento runs two shipments of one order side by side, so a recorded capture there keeps the lock until the commit. A capture that fails lets it go at once. A rollback after a recorded capture leaves the lock to the end of the database session
- When Qliro failed the first attempt, nothing was captured, and the capture is sent again under a `RequestId` derived from the failed capture, so a retry is not refused for good
- A capture Qliro did not answer (no connection, a timeout, a 5xx, or a 408 or 499 from a proxy) says that it may have gone through and that the same document created again unchanged is not captured twice, instead of "Request to Qliro One has failed"

### Added

- `Model/QliroOrder/Admin/RepeatedCapture` and its test, cases in `Test/Unit/Model/Management/PaymentCaptureTest`
- `Test/E2e/tests/capture-retry.spec.ts` with the fixture module `QliroE2e_LostCaptureAnswer` and `Test/E2e/seed/capture-retry.php`: the answer of a real sandbox capture is lost, Qliro's notification of it arrives, and the invoice and the shipment sent again complete with the one capture Qliro made


## [1.8.39] - 2026-11-03

### Fixed

- An order paid in a display currency other than the store's default is placed in that currency when Qliro's checkout status push places it. The push has no storefront session, so Magento priced and saved the quote in the store's default display currency at a rate of 1: a cart of 7.23 EUR on a SEK store became an order of 83.00 SEK while Qliro held 7.23 EUR. Qliro's delivery methods and validate calls saved the quote the same way before the push came. All three now keep the quote's currency and the rate the checkout was priced at, today's rate while it still rounds to the quote's `base_to_quote_rate`, else that one. Nothing changes when the store's base currency is no longer the quote's, or for a store with one currency. The request's currency context gets the store's default currency as its default: the response's page cache vary string reads it, and without one each of those calls answered 500, as did the pending page's poll when it placed the order

### Added

- `Test/E2e/tests/paid-currency.spec.ts` with `seed/seed-paid-currency.php`: the cart in the buyer's currency, then Qliro's delivery methods call and the placement, each in a process of its own as Qliro's calls run. Off unless `E2E_PAY_CURRENCY` is set


## [1.8.38] - 2026-11-03

### Fixed

- A bundle priced by its children was captured at nothing. The checkout sends it as a bundle line at zero and a line per child, and the capture on invoice and on shipment sent the zero line and dropped the children, so Qliro took the shipping only while Magento recorded the invoice as paid in full. The capture now carries the children at the price and quantity the invoice or shipment holds
- A shipment of such a bundle shipped together holds the bundle row only, so each child now ships its share of the bundle quantity
- The bundle line and its children never go out for more than Qliro reserved of them less what was already captured, read from the reservation and the captured units the payment records, since Magento puts the bundle row on every invoice and shipment. Magento's invoiced quantity cannot tell: an invoice captures only with capture on invoice on, and a shipment is invoiced only once Qliro confirms it. An order reserved before this release holds one bundle's worth of each child at the rate read back from the prices, and is captured at that, which Qliro accepts at the child's own rate, so a later invoice of its other bundles has nothing left at Qliro and is refused rather than recorded as paid. With capture on shipment, the invoice Qliro's confirmation creates still records every bundle shipped, as Magento invoices what was shipped. An order placed without the recorded reservation, before 1.8.19 or from a checkout whose Qliro order held none of the cart's discount, is sent as it is, and Qliro refuses a capture of more than one bundle
- The children of a bundle priced by its children went to the checkout counted for one bundle, so two bundles in the cart were reserved at Qliro as one. A child now goes out for every bundle in the cart. A checkout open while this release is deployed still holds the old quantity, and its validate callback is declined once, until the checkout sends Qliro the new lines
- A child of such a bundle went to Qliro with a rate read back from its rounded prices, 25.05 for an item at 4.79 before VAT, instead of the 25 Magento taxed it at. A child line takes the tax percent of its parent so that a configurable gets its parent's rate, and Magento gives such a bundle's parent none. The child now keeps its own tax percent under a bundle priced by its children. Configurables and fixed price bundles keep their parent's rate
- An invoice after a shipment capture is matched to it by the children of such a bundle rather than by the bundle row, whose quantity Magento sets on every document whatever children it holds. The same goes for the invoice Qliro's confirmation of a shipment capture creates: such a bundle is invoiced by its children, each for what it ships as far as it is left to invoice, where the bundle row alone counted as invoiced after any invoice of it, so its captured children were never invoiced
- Whether the bundle line goes out at zero is read off the cart or order item rather than the product as it is now, so a bundle switched to a fixed price after the order cannot be captured twice

### Added

- Unit tests for the child rate, the child quantity in the cart, the capture of such a bundle on invoice, on a shipment shipped together and separately, against the reservation and against what was already captured, the quantities an invoice is matched to a shipment capture by, and the invoice a confirmed capture of a bundle shipped together creates
- `Test/E2e/tests/dynamic-bundle.spec.ts`, against the Qliro sandbox: two bundles reach Qliro with each child at 25 and the reservation equal to the order, an invoice captures the order in full, and so does a shipment. `Test/E2e/seed/seed-sandbox-order.php --bundle` buys the bundle and prints the lines Qliro holds, `Test/E2e/seed/qliro-transactions.php` prints what Qliro reserved and captured


## [1.8.37] - 2026-11-03

### Fixed

- `OrderSourceProvider::getSourceItemByMerchantReference()` returns the order item or null instead of a TypeError when no item has the quote item id of the reference, as with the bare sku of an order placed before 1.7.42. It finds the item by sku, then by the product that has the sku, so a configurable line gets its child, and it skips items whose product is gone. It also reads the line metadata the type handlers pass. Nothing in the module calls it on the order side yet
- `QuoteSourceProvider`, used by the checkout, finds the cart item of a bare sku in the line metadata instead of failing on it. Both providers read references through `LineReference`, so a sku with a colon stays whole
- The Unifaun and Ingrid rates no longer fail on a request without items, with items not keyed from 0, or on a description like `Unifaun -X`. The titles are split where the provider name and ` - ` stand, so a service name with ` - ` stays whole, and a request without items no longer prices from the previous quote's link

### Added

- Unit tests for both source providers, `LineReference::fromMetadata()` and the carrier titles
- `Test/E2e/tests/source-item-lookup.spec.ts` with `seed/seed-configurable-order.php`: lookups on a placed order, a configurable order and a guest cart, and the carrier titles through the guest shipping estimate


## [1.8.36] - 2026-11-03

### Fixed

- The container mapper can fill a new Qliro shipment from a payload. The shipment had no order items until a builder set them, so reading them before that died on an uninitialised property, and its setter named no item type, so the items of a payload could not be mapped. A new shipment starts with no items, and the items of a payload come back as order items. Nothing maps a payload into a shipment today, the builders set the items first

### Added

- Cases in `ContainerMapperTest` for a payload with order items mapped into a new shipment
- `Test/E2e/tests/shipment-mapping.spec.ts` runs the store's own mapper on a shipment payload through `Test/E2e/seed/map-shipment.php`


## [1.8.35] - 2026-11-03

### Fixed

- The order confirmation went out at placement, also while Qliro still reported the purchase as `InProcess` or `OnHold`, so a buyer could get it for a purchase Qliro then refused. Core sends it from `submit()` unless the order's `can_send_new_email` flag is off, and the module never turned it off. A new observer on `sales_model_service_quote_submit_before` turns it off for Qliro orders, and the confirmation goes out once, when the Qliro status becomes `Completed`, at placement or on a later callback. A refused order gets none. Other payment methods are not affected
- The send on `Completed` sends when the order's flag is on or the module held the confirmation. When Qliro is `Completed` at placement, an extension that turned the flag off itself on `sales_model_service_quote_submit_before`, before the module's observer, still keeps the confirmation back. One that turns it off later, for example on `sales_order_place_before`, does not. Subscription orders use the same check
- A subscription renewal is a merchant payment, which Qliro sends no checkout status for, so its link keeps `MerchantPaymentCreated` and never reaches `Completed`. `PlaceRecurringOrder` sends its held confirmation on that status at placement, as core did before the hold, and only if it was not sent yet. It sends it on the order placement saved, not on its injected `Order`, which is one instance for every renewal in a cron run and would format a later renewal's prices in the first one's currency

### Changed

- An order placed while Qliro reports `InProcess` or `OnHold` gets its confirmation only when the `Completed` callback reaches the store. A store Qliro cannot call back, for example behind basic auth or with an expired callback token, sends none for such an order

### Added

- `Observer/HoldOrderConfirmation` and unit tests for it and for the confirmation on `Completed` at placement, `InProcess` then `Completed`, `OnHold` then `Completed`, `OnHold` then `Refused`, a repeated `Completed` and a flag another extension turned off, for the checkout and the subscription placement, and for a renewal confirmed once at placement
- `Test/E2e/tests/order-confirmation.spec.ts`, which places orders with each status, sends the later status on the store's own callback and counts the confirmations in the store's mail. `seed-qliro-order.php` takes `--status` and `--email`, and `seed/order-confirmation.php` places an order with another payment method and reads an order's state


## [1.8.34] - 2026-11-03

### Fixed

- The checkout loads with recurring payments on and no frequency options saved, for example when recurring payments were turned on with `config:set`, a config dump or in a scope with no options of its own. `Config::getRecurringFrequencyOptions()` returned the missing value as null where a string was declared, so every checkout page load failed with a TypeError. It returns an empty list now, and the checkout offers no frequency choice. Rows set as an array in `app/etc/config.php` are returned as JSON too
- `Service\RecurringPayments\Data::formatRecurringFrequencyOptionsJson()` gives an empty list for an empty or invalid value and skips a row without its label, frequency or time unit

### Added

- `Test/Unit/Service/RecurringPayments/DataFrequencyOptionsTest`, `Test/Unit/Model/ConfigRecurringFrequencyOptionsTest`, and a case in `CheckoutConfigProviderTest` that builds the checkout config with recurring payments on and no options saved
- `Test/E2e/tests/recurring-no-frequency-options.spec.ts` for the cart and the checkout with recurring payments on and no options saved, and with options saved. It sets both settings for its run and restores them

## [1.8.27] - 2026-10-30

### Fixed

- A capture that succeeds releases the hold only once every failed capture has succeeded. Before, a capture Qliro reported as Error (or UserInteraction) put the order on hold, and a success of any capture on the order released it, so capture B's success released an order whose capture A had moved no money. The failed transactions are kept on the payment, and the hold comes off only when all of them succeed (Qliro heals an Error to Success on the same transaction), with the status the order had before the hold. A capture that succeeds while another is still failed says so in the order history. An Error for a capture that already succeeded is ignored
- A hold the merchant placed is no longer released by a capture success, only a hold the module placed for a failed capture. A hold or release through Magento's hold and unhold (admin, mass action, API) ends the module's tracking of the failures so far. Every hold comment now names the capture
- A shipment capture that succeeds on a held order still invoices it. The hold comes back afterwards with the status from before the hold, or is released with that status when it was the last failed capture, so the invoice's own status does not replace it
- When the status the order had before the hold is no longer assigned to its state, the order gets the state's default status and the order history says so
- An Error for a capture on an order Magento cannot hold (complete, closed, canceled, payment review) is written to the order history instead of failing the callback
- An order held for a failed capture before this version is not released by a capture success any more: release it by hand

### Added

- `Test/Unit/Model/OrderManagementStatus/Update/CaptureHoldTest`, `Test/Unit/Plugin/Magento/Sales/Model/OrderHoldPluginTest`
- `Test/E2e/tests/capture-hold.spec.ts`: invoice and shipment captures, one failing, over Qliro's transaction status callback; a merchant's hold, an unassigned status, a late Error. `seed-qliro-order.php` takes `--qty`

## [1.8.22] - 2026-10-27

### Fixed

- An order whose product lines differ from the Qliro order is placed on hold. Before placing, the module compares the lines of the recalculated quote with the product lines of the Qliro order the same way the validate callback does: by merchant reference, quantity, price and type, shipping and fee lines left out. Anything that changed the quote between the validate callback and placement used to give a Magento order with other items than the customer paid for, and nothing said so. The order now gets a history comment with every line that differs, its reference and the quantity on each side, and both prices for a price difference. The mismatch is logged as critical with both line lists. An order whose lines match is placed as before
- The held order gets no order confirmation on Completed, it would list other items than the customer paid for. The merchant sends it from the order once the lines are sorted out
- The hold stays through Qliro's later status callbacks: a Completed or OnHold status is kept as the state the order returns to when the merchant releases it. A Refused status releases the hold and cancels the order, as for any refused order. This holds for any hold, so a hold the merchant set by hand is no longer lifted by a later checkout status callback or by a retry that takes the order over
- An order a retry takes over from an earlier attempt is compared and held the same way, once: an order held before and released by the merchant is not held again
- A comparison that cannot run, for example because an observer of `qliroone_order_item_build_after` throws, is logged as critical and the order is placed without a hold. A cart or a Qliro order without lines is not compared, as in the validate callback. A hold that cannot be saved is logged as critical and does not keep the order from its link

### Changed

- `Qliro\QliroOne\Model\Order\HoldAwareState` sets the state of an order on placement and on the checkout status callbacks, keeping a hold
- `PlaceOrder` takes an optional `OrderItemsBuilder` and `LineDifferences` after the `DiscountLines`, `ValidateOrderBuilder` an optional `LineDifferences` last, all wired in `etc/di.xml`. The comparison of the validate callback moved to `Qliro\QliroOne\Model\QliroOrder\LineDifferences`, it compares prices to the öre now, so a drift below one öre between two computations of the same price no longer declines the callback, and its log entry lists every line that differs, with the quantities and prices on both sides, in one record

### Added

- Unit tests for `LineDifferences` and `HoldAwareState`, and `PlaceOrderLineDifferencesTest`: a line removed from the quote between validation and placement, matching lines, a Completed and a Refused status on the held order, no confirmation for it, an adopted order, an order held before, a Qliro order without lines, a price difference, a comparison that fails and a hold that cannot be saved
- `Test/E2e/tests/line-differences-hold.spec.ts`, with a part against the Qliro sandbox. `seed-sandbox-order.php` takes `--second` and `--drop`, and the Qliro order `seed-qliro-order.php` places from now carries the product lines too

## [1.8.20] - 2026-10-23

### Fixed

- A guest who opens My Subscriptions (`checkout/qliro_recurring/history`) is sent to the login page and back to the page after logging in, instead of getting a 500 "Invalid return type". The page relied on core's login plugin for customer account pages, which answers a guest with nothing and leaves the redirect to the deprecated controller base the page no longer extends. It checks the login itself now. With recurring payments off, a guest gets the 404 straight away instead of the login page first

### Added

- `Test/Unit/Controller/Qliro/Recurring/HistoryTest`, and a case in `ActionInterfacesTest` that keeps every controller off the deprecated base away from core's login plugin
- `Test/E2e/tests/subscriptions-page.spec.ts` for a guest and a logged in customer on the page. It turns recurring payments on for its run and restores the setting

## [1.8.19] - 2026-10-26

### Fixed

- A partial invoice or partial shipment of an order with a cart discount could not be captured. Since 1.7.6 the checkout reserved the discount as one order level line of quantity 1, and the first capture took all of it whatever items it held, so a first invoice worth less than the discount asked Qliro for a negative total, which it refuses with `EVALUATION_FAILURE`. A first invoice of one product at 152.10 and the shipping at 59.00 against 319.50 off came to -108.40. A capture that stayed positive still took the whole discount, so no partial capture matched its Magento invoice
- The checkout now reserves the discount per product line: `DSC_<line reference>` at the discount per unit, and when the row discount does not divide into the units, `DSC_<line reference>_R` at one öre more for as many units as the öre left over, so no unit takes more discount than its price. A discount on the shipping goes on `DSC_SHIPPING`, and anything the lines leave out on `DSC_ORDER`. The discount of a configurable is taken from its parent, a bundle priced by its children leaves it to them
- When the order is placed, the discount lines Qliro reserved and the quantity of each product line are recorded on the payment. A capture repeats those lines at the reserved prices: one unit of discount for each unit of a product line it captures, the units of `DSC_<line reference>_R` last. An order level line, the shipping discount or the single line of an order placed before this release, goes whole with the first capture that stays positive with it, or with the last capture when none did. The units of each line Qliro accepted are counted on the payment, so a line is never sent twice; on a capture by shipment the payment is saved right away, since a shipment saved through its repository alone never saves the order, and a payment that cannot be saved then is logged as critical rather than failing a shipment Qliro has captured. An order whose first capture ran on an earlier release is taken to have sent its single line then
- An invoice for the whole order sends the same total as before
- What this does not cover. A per unit discount is the row discount divided down to the öre, where Magento rounds each invoice to the nearest öre, so a capture between the first and the last of a line can differ from its Magento invoice by an öre per line; the last units make up the difference. An order placed before this release keeps its single line, so a capture can only take it whole: when no capture but the last is large enough, the last one still turns negative and Qliro refuses it, and the invoices of such an order have to be combined. A checkout open while this release is deployed still holds the old single line, and its validate callback is declined once, until the checkout sends Qliro the new lines. A bundle priced by its children has its discount reserved on the child lines, which the capture does not send, as before for their prices
- A merchant payment of a subscription records its reservation the same way, so its captures repeat the lines it reserved
- The `ROUNDING` line of a reservation is left out of the recorded discount lines, its own handler replays it on the first capture, so a capture never carries it twice
- A cart the per line discounts would take to Qliro's 200 lines keeps one `DSC_ORDER` line for the whole discount, captured as an order level line, which leaves room for the rounding line. A Qliro order whose lines hold none of a discounted cart's discount is not recorded, so its capture sends the one order level line rather than none
- A capture Qliro refuses as already shipped, with more than one capture on the order, is matched by the amount the refused request asked for before the invoice's own amount. A capture of a discounted order need not be its invoice's amount, and the invoice would otherwise complete without its capture's transaction id, which a refund of it looks for

### Changed

- The capture handlers run in the order shipping fee, invoice fee, applied rules, so the discount handler sees the full capture total
- The merchant references of discount lines change from `DSC_<rule ids>` and `DSC_QUOTE_DISCOUNT` to `DSC_<line reference>`, `DSC_<line reference>_R`, `DSC_SHIPPING` and `DSC_ORDER`. An export or an integration that reads the old ones has to follow
- `qliroone_order_item_build_after` fires once for every discount line rather than once for the discount. An observer that changes the amount of one changes what Qliro reserves for that line, and no other line makes up for it
- `Qliro\QliroOne\Model\QliroOrder\Builder\Handler\AppliedRulesHandler` and its order management counterpart take new constructor arguments, and `PlaceOrder` and `PlaceRecurringOrder` take an optional `DiscountLines` after the rounding stamp, taken from the object manager when it is not passed. `Management\Payment` takes an optional `OrderPaymentRepositoryInterface` the same way. A store that constructs one of the handlers itself has to follow

### Added

- Unit tests for the per unit split and the units an öre more, a discount within an öre a unit of the price, a configurable, a dynamic bundle, the shipping discount, a first partial invoice worth less than the order discount, the units an öre more on the last units, a whole order invoice, an order captured before this release, a new order shipped after an invoice, the last shipment past a virtual item, and the count of accepted units on the payment

## [1.8.18] - 2026-10-23

### Fixed

- `HtmlSnippet::get()` returned a `Phrase` instead of a string when the checkout failed to load. It now returns the message with the reload link as a string, and `get()` and `fetch()` declare a `string` return type

### Added

- `Test/Unit/Model/Management/HtmlSnippetTest` for the snippet, the pending-page redirect, the unsupported cart message and the failure message

## [1.8.17] - 2026-10-23

### Fixed

- The admin order view opens for an order that is not virtual and has no shipping method, for example one created or imported without a delivery choice, and says "No shipping information available". The module replaces core's shipping block on every order view, and its Unifaun and Ingrid checks called a method on the empty value Magento returns for such an order, so the page failed. A shipping method without an underscore no longer fails the page either
- The order view no longer fails on incomplete shipping details: Ingrid details without a session or a delivery group, Unifaun or Ingrid details stored as something other than an array, a Unifaun order without a shipping address, or an order without a payment record. Unifaun and Ingrid fields that are missing or not text show empty, and the Ingrid session id shows without a delivery group

### Added

- `Test/Unit/ViewModel/Adminhtml/Order/View/ShippingTest` for the carrier checks and the shipping block of the order view

## [1.8.16] - 2026-10-23

### Fixed

- The `qliroone:api:*` console commands print Qliro's data as it is. They passed the order payload and the error messages to `fprintf` as the format, so a `%` in an item name or an error ended the command with a PHP error before it printed anything
- A failed call to Qliro is printed instead of ending in a PHP error. The commands looked for the HTTP exchange right under the exception the client throws, while it is two levels down, and a timeout or refused connection has no response at all. The request URI, which came out as `{}`, and the response body, which came out empty, are printed too, a timeout prints the request it gave up on, and credentials and personal data in them are masked as in the log. `qliroone:api:test` caught an exception the client never throws and now prints the failure the same way
- The `create` argument of `qliroone:api:getorder` is read as a boolean, so `false` no longer asks for a Magento order, and a value that is not a boolean is refused
- `getorder` and `test` exit with 1 when the call fails, `lock` and `unlock` when the lock was not taken or released

### Added

- `Test/Unit/Console/ApiCommandOutputTest` for output that contains `100%`, `%s` and a tag, for failures with and without Qliro's response, built as the client builds them, for the masking and for the exit codes

## [1.8.15] - 2026-10-23

### Fixed

- A placement that fails no longer takes the order out of reach. The link was deactivated on any error, so every later callback from Qliro answered that the order was not found, the merchant reference was never updated, and a cancel in Magento never reached Qliro. The link now stays active, and the next callback or poll tries again
- A retry links the order an earlier attempt already committed instead of placing a second one. Core saves the order before its submit observers run, so an attempt can fail with the order in place. Only such an order still new, pending payment or on hold is linked. One that was canceled, shipped or invoiced in the meantime is not brought back
- The link gets the order id only after the payment transaction is saved. Without that transaction Magento cancels the order offline and Qliro keeps the reservation
- A PHP error during placement from the pending page releases the lock at once, instead of leaving callbacks pending for up to ten minutes

### Added

- `Test/Unit/Model/Management/PlaceOrderRetryTest` and `Test/Unit/Model/Order/PlacedOrderFinderTest`

## [1.8.14] - 2026-10-21

### Fixed

- A private buyer with a company on the address, such as a delivery to a workplace, no longer gets their personal number in `vat_id`: Qliro's juridical type `Physical` now rules the number out
- A company name that starts with a digit now loses the organisation number in front of it. A number that goes on after a hyphen, dot or slash, `964969-1240 AB`, is still read as one longer number and kept

## [1.8.12] - 2026-10-21

### Fixed

- A purchase is no longer lost to analytics when the first render of the success page never reached the buyer. The page dispatched `checkout_onepage_controller_success_action` once and marked itself as shown in the same request, before the browser ran it. On mobile that request often lands in a tab nobody sees (the buyer is still in the bank app, iOS reloads a discarded tab, a payment app opens a second tab), so the page the buyer did see had no purchase. The page now reports to `checkout/qliro_ajax/successDisplayed` once it has loaded, from its own block so a theme that overrides `checkout/success.phtml` keeps it. Every render before that report dispatches `qliroone_checkout_success_repeat` with `repeat`, 1 for the first, which the module hooks Magento's own GA4 block onto and other page tracking can be hooked onto, see README. It is not capped, because more than one render can go unseen on the way back from a bank. Core's event still fires once per order, so server-side listeners do not see the order twice, and a render whose listener throws gives the event back, so the listeners after it run on the next render instead of never

### Added

- `Test/Unit/Controller/Qliro/Ajax/SuccessDisplayedTest`, `Test/Unit/Observer/RepeatGoogleGtagPurchaseTest` and cases in `SuccessTest` and `SessionTest` for the report, the repeat, and a second poll of the same order
- `Test/E2e/tests/success-page-tracking.spec.ts` with the fixture module `QliroE2e_SuccessPage`, reading the purchase `Magento_GoogleGtag` pushes to `dataLayer`. The fixture answers only in developer mode and only to the secret the spec writes to the store's `var/` directory for its run

## [1.8.11] - 2026-10-21

### Fixed

- A shipment whose capture Qliro confirmed is invoiced. Qliro confirms a capture on shipment about half a second after `MarkItemsAsShipped`, while Magento is still saving the shipment, so the callback found no record of the capture, was answered `received` and was never sent again. The order kept a shipment and no invoice, and stayed in processing although Qliro had captured the money. Such a callback is still stored, and the new cron job `qliroone_reconcile_captures` reads the capture from Qliro once the shipment is saved and handles its status as the callback would have, every five minutes, so the invoice follows within minutes. A callback skipped because another handling held the lock is picked up the same way, and so is a capture with no callback stored at all, once fifteen minutes have passed: one that never arrived, or failed before it was stored and was answered so that Qliro stopped sending it, leaves nothing else to find. A capture on invoice is reconciled the same way. The REST API invoices inside one transaction, so its capture row is just as unsaved when Qliro calls back, and the confirmation is what stores `captured_amount`, which a refund split over several captures reads. A Success whose handling failed is tried again, up to three times: it adds nothing to the order until it invoices. A failed Error or Cancelled is not, it holds the order and comments on it
- A status is handled once. The row is saved as handled before the lock is released, and the check is repeated under the lock. The latest handled row is read by id rather than by date, which the capture row and its callback often share to the second. Qliro's callback and the reconciliation can both reach the handler for the same capture, and the second one would invoice the shipment twice. A callback that finds the lock taken waits up to three seconds for it instead of being dropped at once

### Added

- `bin/magento qliroone:capture:reconcile` does the same for captures the cron job does not cover, those older than three days and those from before this release. `--from` and `--to` limit the period, `--order` takes increment ids, `--dry-run` asks Qliro and lists without changing anything. Only a capture Qliro reports as Success is applied, one it reports as Error or Cancelled is listed for a manual check. It also retries a capture whose handling failed, every time, where the cron job stops after three attempts at a Success and leaves an Error or Cancelled alone. It asks for `--from` or `--order`, since every capture is a call to Qliro and a store's whole history is several thousand of them, `--from=2000-01-01` is that run. Invoices it creates carry today's date
- `Test/E2e/tests/capture-confirmed-early.spec.ts` ships a real sandbox order over REST while the fixture module `QliroE2e_EarlyCaptureCallback` sends Qliro's capture callback from inside the shipment save. The cron job invoices it, a late callback and a second run do not invoice it again, and a capture older than three days is left to the command

## [1.8.10] - 2026-10-21

### Fixed

- The order summary on the QliroOne checkout page showed only the products. Core shows subtotal, discount, shipping and grand total only after the shipping step, which this page never passes. A buyer who applied a discount code could not see it taken off
- The shipping line in that summary names the delivery chosen in Qliro. `updateShippingMethod` now answers with the method the quote ended up with, and the page selects that rate. Before a delivery is chosen the line says "Not yet calculated" instead of "Selected shipping method is not available"
- The method is selected again when the rates for the buyer's address arrive after the answer, which they can, since the two requests start together. Without it the core resolver fell back to the method the page was rendered with, or to none. A quote the store answers with no method, or with one the rates do not offer, clears the selection rather than keeping a delivery the quote no longer has
- The summary is reloaded after a quote update whose total moved. That update can change the quote by itself, from what Qliro reports, and nothing else reloaded the totals for it
- The storefront gets the iframe mode only when "Show as payment method" is on too, and never on the QliroOne checkout page, which stays reachable in that mode. A store that left the stored mode at iframe after turning that off, or a buyer opening the page in the embedded mode, had the page skip the address sync, so no shipping rates were loaded for the summary

### Changed

- The totals are not reloaded after a shipping price update that wrote nothing, one request less per delivery change on a store without Unifaun or Ingrid

### Added

- Unit tests for the method in the `updateShippingMethod` answer, for the render mode sent to the storefront and for `Config::isEmbeddedIframeMode()`

## [1.8.5] - 2026-10-13

### Fixed

- The secondary option a customer selects for a shipping method that is not Unifaun or Ingrid was lost. A merchant can add secondary options, pickup points for example, to any shipping method on `qliroone_shipping_method_build_after`, and Qliro's widget posts the selected one as `secondaryOption`. Since 1.5.7 `UpdateShippingMethod` read it only when Unifaun was enabled, so `qliroone_shipping_method_update_before` got `secondary_option` null for every other method and an observer could not tell which option the customer chose. The controller now passes `secondaryOption` on for these methods too. Unifaun and Ingrid are unchanged. When the customer changes only the option and keeps the method, `can_save_quote` is still false, and the observer that saves the option has to set it. It should set it only when the option differs from the one it saved: Qliro sends the same choice again during identity verification, and once the module refuses a quote write after validation, an observer setting it on every call turns that resend into a 423 in front of the buyer

### Added

- `Test/Unit/Controller/Qliro/Ajax/UpdateShippingMethodTest` covers the option passed on for a custom method, a missing option passed as null, and Unifaun and Ingrid as before
- `Test/E2e/tests/secondary-option.spec.ts` with the fixture module `QliroE2e_SecondaryOption` in the merchant's place: the options it adds reach the shipping methods callback, the selected one reaches `qliroone_shipping_method_update_before`, another option on the same method saves the quote, and the same option sent again does not

## [1.8.4] - 2026-10-12

### Fixed

- The address Qliro sends with the validation callback is put on the quote before the carriers are asked. Qliro masks the buyer's street and city until they identify, so a quote reaches that callback holding a country and a postcode and nothing else, and the callback itself carries the rest. `QuoteFromValidateConverter` applied it only to a virtual quote, which is the one kind of order that has no delivery to correct, so a physical order was rated against half an address. A carrier that answers only a complete destination then returns nothing: the merchant's own DHL module refuses outright on a missing street or city, which is why every one of these refusals took milliseconds and looked as though the carrier had never been asked. The delivery Qliro stated was therefore not among the rates, and the order was declined with `ShippingIsNotSupportedForPostalCode` whatever the buyer tried to pay with. On the reporting store, running a build with an earlier attempt at this, the rescue ran twelve times in ten days and succeeded none of them, and seventeen separate checkouts reached the payment step and could not pay. The condition has been there since the first release
- The buyer's address is fetched when the customer event arrives, not when the browser gets round to asking for it. Qliro withholds the address from that event, sending `{"isMasked": true}` in its place until the buyer has identified, so the only way to learn it is to read the order back over the merchant API. That read used to happen in the cart refresh the checkout makes afterwards, which put the timing of the whole delivery step in the hands of whichever script owns the customer handler. On the reporting store, where a mixin of the merchant's own had replaced it and polled an endpoint of its own first, nine seconds passed between the event and the address, and the widget had rendered the payment step before the shipping methods reached it, so the buyer never saw a delivery to choose. The read now happens in `QliroOrder::refreshAfterCustomerEvent()`, which the customer event reaches whoever owns the handler, and only while the quote still has no postcode and country of its own, its Qliro order already exists and no Magento order has been placed from it. It reads the order and pushes the methods itself rather than going through `get()`, because `get()` rates the whole quote to hash an update payload whether anything changed or not, and this runs on the buyer's critical path while the address is still masked. A fetch that fails changes nothing: the customer payload is applied either way and the cart refresh still follows
- The totals collected against the store placeholder are dropped on both restore paths. The branch that reloads a row a Qliro callback has already filled in returned without clearing the flag, so the quote object kept the store's own delivery cost in a grand total that nothing would collect again. `Quote::recalculateAndSaveQuote()` resets it, a caller saving through `CartRepository` directly does not
- The shipping method event states whether Qliro has validated the order, the way the shipping price event already did. Without it an observer on `qliroone_shipping_method_update_before` had no way to see that the quote is closed for changes and wrote to it unguarded
- Restoring the address the placeholder replaced keeps the row id. `setData()` replaces the whole data array, so an id assigned to the object while the carriers were rating was dropped, the save that follows was skipped as a new address, and the next save of the quote inserted a second `quote_address` row
- A delivery Qliro validates against is no longer declined over an öre. The store's price and Qliro's reach the comparison through different rounding, the store's from the tax collector and Qliro's from what the shipping method builder advertised, and the threshold was below one minor unit. A single öre of disagreement therefore declined an order the buyer had already paid for, which is what applying the selection exists to prevent. Two öre and up is a difference in price and still a decline
- The address is only read back from a row that is still there. `load()` replaces nothing when the row is gone and says nothing about it, and the id on the object is its own, so the fallback that clears the placeholder never ran for the case it was written for and the store's own address stayed on the quote the create path then saved
- A customer payload that was applied is no longer answered with a 400 because something after it failed. Only the read back was guarded, so anything raised by the link lookup escaped `updateCustomer()` and the controller turned an applied payload into a failed update
- A region is cleared with an address copied from the address book too. The clear spared one, which read like respecting the buyer's own choice, but a postcode that really moves makes the converter drop `customer_address_id` a few lines later, so the address stops being the saved one either way and a Göteborg street was left standing under a Stockholm region
- Unlocking a quote an order was already placed from no longer takes the validation mark off with the lock. Unlock answers an endpoint the browser calls on `onPaymentProcessEnd` and runs on every snippet fetch, so a checkout that had already produced an order could be reopened to delivery writes by a call anyone can make. A payment that ended without an order still clears the mark, because the buyer is still in the checkout and the delivery they pick next has to reach the quote
- The store's own address no longer outlives the rating it was borrowed for. `preset_address` puts the store address on the quote so that a carrier answering only a complete destination returns something before the buyer has identified, and the values were put back on the object afterwards. That was not enough: a carrier rating the placeholder can save the address it was handed, the update path saves no quote after the rating, and the placeholder stayed in the database. The buyer's street, city and postcode were written over it when Qliro reported them, the region never was, and the rates collected for the store stayed valid, so a delivery to a service point in the store's own town could still be chosen for an address hundreds of kilometres away. An order was placed with a Stockholm postcode under the store's own county and a parcel locker in the store's town, and the parcel was labelled to that town. The restore now writes the buyer's address back to the database and drops the rates the placeholder produced
- A region the buyer's own address has replaced is cleared with it. Qliro sends no region, so the converter could never overwrite one, and only a change of country took it off. A quote rated against the placeholder of an earlier release therefore kept the store's region under the buyer's street, which is the second half of the same order. Only a postcode that really replaces another is read this way, so a repeated payload changes nothing and a merchant whose countries require a region keeps it until the buyer's address actually moves
- The guest's email reaches the quote, and the checkout in the browser with it. Magento renders the checkout with the email from `customer_email`, which the module wrote only when the order was placed, so `quote.guestEmail` stayed empty for the page's whole life. Every core call that carries it then went out with `email: null`: `set-payment-information`, which the automatic selection of a single payment method triggers on each totals refresh, and `place-order`. Magento answered `"email" is required`, twice per refresh in the reporting store's browser log, over an address the buyer had typed minutes earlier. The email is written to the quote when Qliro reports the buyer and pushed into the checkout's own model in the same moment. It also travels with the cart refresh, which every checkout runs and which a store that has replaced the customer handler with one of its own still calls, so the correction does not depend on that handler being ours. A logged in buyer's account email is left alone
- A shipping price that changes nothing is no longer refused after validation. The widget sends one after every delivery change, and on a store with neither Unifaun nor Ingrid that call can write nothing at all, so the refusal reached the buyer as an error dialog over a call the same checkout answered `SKIPPED` two minutes later. The refusal is now made where the write is, inside `Management\Quote::updateShippingPrice()` and `Management\ShippingMethod::update()`, because whether a payload writes anything is only known once the store's own observers have seen it. A caller deciding beforehand either refuses calls that write nothing, which is what the buyer saw, or lets through ones that write. The delivery method is refused the same way and for the same reason: Qliro re-sends the buyer's choice during identity verification, and refusing a choice the quote already carried put the same dialog in front of them
- A refusal the buyer has to act on reaches the browser as a message rather than as an error page. `UpdateQuote` answers the cart refresh every checkout runs, and it caught only one of the two exception types the refresh can raise, so an unsupported country and a cart Qliro cannot carry both left the controller as Magento's 500 page and the checkout showed `Internal Server Error`
- A checkout Qliro has no payment methods for says so. The country comes from the country selector and the currency from the store view, and nothing pairs them, so a buyer switching country on a store view priced in another currency asked Qliro for a combination the merchant has no methods for: Sweden with EUR on a Finnish store view, Denmark with SEK on a Swedish one. The create was refused, the link was saved without an order id, every call after it failed on that missing id, and thirty-two buyers in nine days were left looking at an empty checkout with nothing to read. The refusal is now shown in the widget's place
- A call with nothing to put in a path placeholder is refused before it is sent. `applyParams()` skips anything that is not scalar, so an order id that was never assigned left `{OrderId}` standing and the endpoint went out as `orders/*`. Qliro answered `The value '*' is not valid`, which then replaced the failure that left the id empty in the first place, thirty-seven times in nine days
- The pending page no longer fails for a visitor with no checkout to resume. `fetchRelevantQuote()` is documented as returning null and every caller branches on that, but its own last line called a method on the result, so a missing `QOMR` cookie became a fatal instead of the redirect to the cart. The lookup is also skipped when there is no cookie, because a reference of `null` can only throw, and it threw at a critical
- An order the buyer had completed could be declined with `ShippingIsNotSupportedForPostalCode`. Qliro sends its final delivery choice while the payment is already in progress, and the two AJAX endpoints that carry it refused everything once the quote was locked, so the choice never reached the quote and the validation callback then found no shipping method to validate against. The refusal now starts where it was meant to, at the validation Qliro performs before placing the order, and not at the payment the buyer has only begun. The link carries `validated_at` for that, and it is cleared together with the lock, so a payment that ended without an order leaves the buyer free to pick a delivery again
- The validation callback no longer declines a quote that lost the delivery the buyer picked. Qliro states its selection in the validation request, and the quote can be without it for reasons that are not the buyer's: the rates were collected again under an address that arrived later and dropped the code, or the update carrying it was refused. The selection is applied to the quote when the carriers still offer it and the store prices it as Qliro does, rated in the quote's own store view. A price the store disagrees with is left as a decline, because the buyer pays Qliro's total and the line comparison skips shipping lines, so an order placed on a re-rated price would be an order placed for more than was charged
- The validate callback puts the quote on the delivery Qliro selected in every case the quote disagrees with it, not only when it has none. The two rescues this release and 1.7.58 each added are one method now: a code missing from the saved rates is rated again in the quote's own store view, a quote on no delivery that the carriers still do not offer it for is declined as a shipping refusal, a quote on a delivery of its own keeps it as before, and a delivery the store prices differently than Qliro is declined like a product line that disagrees. A declined quote is left on the method it had
- A call refused over an empty path placeholder raises the `TerminalException` it was written to raise. Under the strict types of 1.7.56 the `Phrase` handed to `\Exception` was a `TypeError`, so the refusal became a fatal
- Putting the quote on Qliro's delivery no longer asks the carriers again when the saved rates already hold the code and were rated for the address on the quote. The totals collection re-rated whenever the address carried the storefront's collect flag, inside the seconds Qliro waits for the validation answer. An address the callback changed, or free shipping a cart rule granted since, is still rated again, because the order is placed on a fresh rating and the saved price would no longer be the one compared
- A shipping price the widget posts as something other than a number is refused as a bad request. It used to become a price of zero, which is free shipping, on the way to the float the endpoint returns

### Changed

- The refusal says what the rating answered. It named the code it could not find and nothing else, which cannot tell a carrier that returned nothing apart from one that returned a different set, and those two have nothing in common. It now carries the codes that were offered and which parts of the address were filled, the parts rather than the values, because the values are the buyer's
- `UpdateShippingMethod` and `UpdateShippingPrice` no longer take a link repository. The lock check that used it moved into the management classes in this release, and an injected dependency nobody calls invites the next reader to put the check back where it caused the refusals
- The update payload is built once. Building it is what rates the quote, and an update whose payload had changed built it twice, once to hash and once to send, so every carrier was asked twice. On the reporting store, where the carrier calls an external service, that second pass ran 477 times in nine days and cost about 366 of the roughly 1700 seconds the module spent rating
- The poller losing the placement race is a debug line rather than a critical with a stack trace. The callback takes the lock before the browser starts polling and holds it for the seconds the placement takes, so the loser is the designed outcome: `PollPending` answers `PENDING` and the page asks again. Sixty criticals in nine days, on fifteen orders that were all placed. The catch itself stays, because without it the exception reaches the general one below, which releases the lock, and the loser would free the winner's
- Only the process that took the lock releases it. The status check throws before the lock is taken and its handler released one anyway, which freed the lock of whoever was placing that order at the time
- The decline log names the area of a postcode instead of the postcode. `postcode` is a key the redaction masks by name, so the one field the line exists to show read `[redacted]` and a decline could not be told from any other
- `UpdateShippingPrice::getShippingPrice()` returns null for a payload that carries no price, rather than raising a `TypeError` against its own return type

## [1.8.3] - 2026-10-12

### Fixed

- A cart whose unit price carries more than two decimals no longer stops at the checkout. An order line states one price per unit and Qliro reads the total of a line as that price times the quantity, while Magento keeps the unit price unrounded and rounds the row once: a catalogue priced without VAT puts the two at odds, 19.75 plus 25 percent is 24.6875 a unit, so 25 of them cost 617.19 in the store and 617.25 on the line. The browser compares the two totals on every order update and keeps the Qliro iframe locked while they disagree, which is why the customer never reached a payment method. The difference now goes out as a line of its own, `Model/QliroOrder/RoundingAdjustment.php`, so every product line keeps the price the cart shows and the totals still agree to the öre. Reported by a merchant, where a cart of 50 of one sku at 57.425 a unit was 25 öre apart and a cart of three lines was 6 öre apart
- The figure the checkout hands the browser and the figure the order lines are built to add up to are now the same one, `Model/QliroOrder/LinesTotal.php`. The delivery and the invoice fee are lines Qliro puts on the order itself, so both leave them out, and neither can drift from the other

### Changed

- The adjustment is bounded by what rounding can honestly produce, half an öre per unit plus the öre the store's own total is rounded by. A larger disagreement is not rounding and is left to the checkout guard rather than absorbed into a line, because a line that hid it would let the customer pay a total nothing checked
- An order the module places is stamped with the adjustment its reservation holds, `qliro_rounding_adjustment` on the payment, and the first capture replays that line rather than deriving a new one. The amount belongs to the cart as a whole, like the discount, so it goes out once and whole. A reservation that needs no adjustment clears the stamp instead of leaving the one an earlier, failed placement attempt wrote. An order placed before this release carries no stamp and is captured exactly as it was reserved, without one, because Qliro refuses a capture whose lines disagree with the reservation and refuses it terminally
- A fee line the module sent itself is no longer read back as one of Qliro's, `Model/QliroOrder/Converter/OrderItemsConverter.php`. Qliro's own fee lines become a fee on the Magento order, and an adjustment that went out as a fee would have been added to the order a second time

## [1.8.2] - 2026-10-06

### Fixed

- An order whose shipment and invoice are created in separate requests is captured once again. Capture on shipment and capture on invoice are both on by default, and since 1.7.6 nothing stopped the second trigger when the first had fired in an earlier request: the flag of 1.7.17 lives on the order object of a single request. A store whose ERP or shipping integration ships first and invoices a moment later sent the capture twice. Qliro refused the second one with "Another transaction is already in process", which rolled the invoice back and left the order shipped but not invoiced, or with "All items already shipped", which was already accepted. The invoice now takes the transaction of a shipment capture that ships every line it invoices and that no other invoice took yet, and sends nothing. A shipment whose every line invoices already captured at Qliro sends nothing either. What was captured is read from what is saved: the shipment capture records, where a capture Qliro failed counts for nothing, and the invoices carrying a Qliro capture, which leaves out an invoice captured offline and one Magento named itself because the capture never reached Qliro. Anything that does not match exactly, an invoice spanning two shipment captures or a shipment of lines not yet captured, still sends its own capture as before
- Qliro's "Another transaction is already in process" no longer reaches the merchant as Qliro's raw error. The document fails with a message that names the Qliro order and says to try again in a minute
- An invoice with nothing Qliro can capture is no longer sent as an empty request, which Qliro refused as invalid input. An invoice of nothing completes without a call, any other one fails with a message saying nothing in it can be captured
- Qliro's confirmation of a shipment capture no longer fails when the store already invoiced everything that shipment shipped. It used to answer "Order does not allow to capture"; it now records the capture and creates no second invoice. A shipment with lines still to invoice that Magento refuses to invoice still fails
- A capture accepted as already done at Qliro records its status row against the payment, as every other capture row does, instead of the order. The row is how Qliro's later confirmation finds what it confirms, and the payment confirmation read the order id as a payment id
- A capture Qliro refuses as already shipped takes the capture transaction from the order at Qliro instead of the id in the refusal, which is the preauthorization and could not be refunded against. An invoice skips captures other invoices carry, and of several takes the one of its amount; anything else is left unidentified as before. A capture read that way which a shipment row already records gets no payment row on top, so Qliro's confirmation still reaches the shipment

### Added

- `Model/QliroOrder/Admin/CaptureCoverage`, and unit tests for it, for the two capture paths and for the shipment confirmation: an invoice after a captured shipment, a shipment capture Qliro failed, an invoice of more than was shipped, a shipment capture an invoice already took, invoices taking shipment captures in turn, an invoice spanning two captures, a configurable's child line, a shipment after an invoice captured at Qliro, captured offline and captured by Magento alone, a cancelled invoice, an earlier shipment saved without registering it, the refusal while another transaction runs, an invoice with nothing to capture, and an order already invoiced when Qliro confirms

## [1.8.1] - 2026-10-05

### Added

- Every call to Qliro carries the module version in an `x-module-version` header, next to `x-platform: Magento`, so Qliro can tell which release a merchant runs when its calls start failing. The version is read once from the module's own `composer.json`, and a file that cannot be read sends `unknown` rather than failing the call
- Unit tests for the version read, what cannot be read reported as unknown, and the header on a capture call

## [1.8.0] - 2026-09-30

### Fixed

- A buyer shopping in a second currency could be shown the next cached page in the default one. Magento writes the store and the currency into the page cache vary cookie from a plugin on the deprecated `AbstractAction` only, so a controller on the action interfaces rewrote the cookie without them, or deleted it where nothing else was set. `lockQuote`, `unlockQuote`, `updateCountry`, `setRecurring` and `updateRecurring` were already on the interfaces, and `lockQuote` runs every time a buyer starts to pay. Measured on 2.4.9 with SEK and EUR: an EUR buyer's `X-Magento-Vary` came back deleted from `lockQuote`, and the product page then came from the cache at 199 SEK instead of €17.31. `Plugin/Controller/KeepVaryCookie` now flags the response of every storefront controller of the module, so the page cache leaves the cookie as the last page set it. A forward, `History` sending a buyer to the 404 page when recurring is off, is not flagged, since the page it forwards to sets the cookie itself

### Changed

- The controllers that extended the deprecated `Magento\Framework\App\Action\Action` implement `HttpPostActionInterface` instead: the four Qliro callbacks `CheckoutStatus`, `Validate`, `ShippingMethods` and `TransactionStatus`, the AJAX actions `GetSnippet`, `PollPending`, `UpdateCustomer`, `UpdatePaymentMethod`, `UpdateQuote`, `UpdateShippingMethod` and `UpdateShippingPrice`. Each is called with POST only: the AJAX actions by `view/frontend/web/js`, the callbacks by Qliro with a JSON body. A GET to one of them now gets a 404 where it used to reach the controller, as `MerchantNotification` and `SavedCreditCard` already did
- The six Qliro callbacks declare their CSRF exemption through `CsrfAwareActionInterface`. Qliro posts them server to server without a form key, and the token in the URL is what proves the call. `Plugin/Callbacks/CsrfValidatorSkip`, the around plugin on Magento's CSRF validator that skipped every request whose controller path was `qliro_callback`, is removed. Replayed on 2.4.9 against main, every callback answers the same with and without the plugin, the token failure path included, apart from the GET above
- `Index`, `Pending` and `Success` still extend Magento's checkout controllers, which sit on the deprecated base themselves, and take the checkout page and its guest checks from them. Moving them would mean copying that code out of Magento_Checkout

### Added

- `Test/Unit/Controller/ActionInterfacesTest` fails on a controller that calls a method or reads a property it does not have. A helper or property of the old base, `$this->getRequest()` or `$this->messageManager`, is a fatal on a class that no longer extends it, and a branch written against the old base merges in without a conflict: the snippet fetch of the iframe mode read the guest email that way and is moved to the request it is given

### Removed

- `Controller/Checkout/Totals` and `Controller/Link/Expire`, `/checkout/checkout/totals` and `/checkout/link/expire`. Nothing in the module ever called `Totals`, and the listener that posted to `Expire` was removed in 1.6.9, when an expired Qliro order started reloading the checkout instead

### Breaking

- The constructors of the controllers above take `Magento\Framework\App\Request\Http $request` where they took `Magento\Framework\App\Action\Context $context`, and the inherited `getRequest()`, `messageManager`, `resultFactory` and the rest of `Action` are gone from them. A store that extends one of these controllers, or passes the `context` argument to one in its own `di.xml`, has to follow. `Qliro\QliroOne\Plugin\Callbacks\CsrfValidatorSkip`, `Qliro\QliroOne\Controller\Checkout\Totals` and `Qliro\QliroOne\Controller\Link\Expire` no longer exist, which is why this release is 1.8.0

## [1.7.63] - 2026-09-30

### Fixed

- `TransactionResponse` filled only two of its five fields. It is the container `OrderManagement` maps Qliro's answer into for `MarkItemsAsShipped`, `AddItemsToInvoice`, `cancelOrder` and `updatemerchantreference`, and for each payment transaction of a recurring `merchantpayment`. `setType()`, `setReversalPaymentTransactionId()` and `setReversalPaymentTransactionStatus()` had a `TODO` for a body, and the three matching getters read the field without returning it, so `Type` and both reversal fields read back null on every response. The setters now store the value and return the container, the getters return it. Nothing in the module reads these three fields yet, so no flow changes; a store's own code reading them now gets what Qliro sent
- `ShippingOrderItemBuilder` priced the shipping line in base currency. The shipping rate carries a base currency price and the tax helper converts nothing, so a store with base currency SEK selling in DKK sent the SEK amount as DKK. The price is now converted into the quote currency first, the way `ShippingMethodsBuilder` does for the delivery options. The tax helper is also given the quote's store, so the shipping tax class and the price-includes-tax setting are the quote's store view's rather than those of the store the request runs in
- `ShippingOrderItemBuilder` ended in a fatal error, `getPrice()` on `false`, for a quote whose shipping method has no collected rate. It now throws a `LogicException`, as it already did for a missing quote

### Changed

- `FeeBuilder`, `ShippingOrderItemBuilder` and `CreditMemoItemsBuilder` stay. Nothing in the module wires any of them up, and they are kept rather than deleted because a public class may be wired up by a store on its own, so removing one would be a breaking change for that store. The defects found on the first two were already fixed in 1.7.29: the inc VAT and ex VAT amounts of `FeeBuilder` are no longer swapped, both builders state a VAT rate, and every price is rounded by `Item` where it is set. The rate is the one Magento's tax calculation gives for the customer and the store, not one read off the line's own amounts, so where the quote is taxed differently from that, a guest shipping to a country without a tax rule or a quote with an exempt customer tax class, the rate can disagree with the two amounts

## [1.7.62] - 2026-09-30

### Fixed

- The shipping step layout processor from 1.7.51 never ran on the storefront. It was registered in the global `etc/di.xml`, and Magento_Checkout declares the same `layoutProcessors` argument of `Magento\Checkout\Block\Onepage` in its frontend `di.xml`, which replaces the global value instead of merging with it. The registration now lives in `etc/frontend/di.xml`, so the step is emptied on the QliroOne checkout page even when the theme does not load the mixin
- The Magento shipping step no longer shows above the QliroOne widget on the checkout page. It was hidden by a mixin that empties the shipping component's template only when the configured checkout URL matches the address in the browser character for character, so a query string, a fragment, or a link without the trailing slash left the native address form, the shipping rate list and its "Next" button on the page. A buyer who used them could set a delivery the Qliro checkout never offered and be declined when Qliro validated the order, and most buyers stopped at that broken step without scrolling down to the real one. The component is now emptied by a layout processor that runs on the QliroOne checkout page, so it follows the page and not the address that reached it, and the mixin no longer compares addresses at all: it reads `isQliroCheckoutPage`, which the QliroOne checkout config sets only while the QliroOne checkout page is rendered, so a buyer on another host of the store, such as the one without `www`, does not get the step back either. The component itself still loads, so shipping rates are collected as before

### Added

- "Hide the Magento shipping step" under Stores > Configuration > Sales > Payment Methods > QliroOne Checkout > General Module Settings. It is set to Yes, which is how the checkout has always been meant to look, and a merchant whose theme needs the native step on the QliroOne checkout page can set it to No and get the step back. The setting has no effect when QliroOne runs as a payment method, because the native checkout keeps its own shipping step in that mode

## [1.7.59] - 2026-09-30

### Fixed

- The embedded iframe no longer stays dimmed and frozen once it is on the page. Subscribing to `q1.onOrderUpdated` is what makes the widget poll the order, and the widget holds itself busy under its own dimmer until the store calls `q1.unlock()`. Since 1.7.18 the module subscribed once, as soon as the widget loaded, and released it only after a quote update whose total it could compare, which the iframe mode of 1.7.45 never gave it: the iframe is fetched when the buyer picks Qliro, after the quote updates of the shipping step, so nothing released it: the widget polled Qliro twice a second for as long as the page was open and the buyer could not click into it. The module now subscribes after each quote update, and on load only when an update was answered before the widget existed
- A quote update after the first one reaches the widget again, on the standalone page as well. `q1.lock()` does not start the polling and `q1.unlock()` stops it, so with a single subscription every update after the first unlock went unseen: measured on a sandbox checkout, a cart going from 199 to 318.40 to 477.60 SEK showed 318.40 after the second update on the iframe, and on the standalone page, depending on when the page's own first update settled, 199 after both. The lock waited out the 10 second watchdog each time. Subscribing per update makes the widget fetch the order Qliro now holds, and the lock is released on the matching total again. Each update also forgets the total the one before it expected, so an order Qliro reports while a newer update is on its way no longer releases the lock early, and a watchdog left armed by the update before is cleared, so it cannot release the newer one before its answer. An answer that arrives after its widget was taken off the page is dropped rather than compared against the next one
- With **Eager Checkout Refresh** on, the module never locks or unlocks the widget, so a subscription could leave it busy, and its totals were not refreshed: the same cart stayed at 199 SEK through both updates. The module now asks for the order through `q1.getOrderUpdates` there, whose handler returning `true` has Qliro release the widget itself on the first order it reports
- A Qliro order the embedded iframe creates carries the email a guest typed in the shipping step. Magento keeps it in the browser until `set-payment-information`, which the payment step sends at the same moment as the snippet fetch, so the Qliro order was created without it and the widget identified the buyer with `email: null`. The snippet fetch now sends it, and `Model/Quote/GuestEmail` keeps it on the quote object the order is built from, never on an address: the snippet fetch saves the quote, and an address it changed would be saved from the copy it loaded before `set-payment-information` ran, which could write over what that request saved. It is kept only for a guest, only when Magento's own address validator accepts it, internationalised domains included, and only when the quote holds no email yet. A Qliro order that already exists, one created before this release or reused on a reload, does not get it, because the update request carries no customer
- A total that does not match no longer keeps the widget polling Qliro for as long as the page is open. The lock is kept when Qliro reports another total than the store expects, so the buyer cannot pay it, but only `q1.unlock()` stops the polling, so when the 10 second watchdog finds that every order Qliro reported disagreed, the module now releases and locks again: still locked, no longer polling, and the message is shown. The next quote update subscribes again
- A quote change made while the snippet is loading reaches Qliro. The payment step dropped a shipping method, address or cart change until the widget was mounted, so on a checkout that shows both on one page the widget came up with the total of the moment it was requested. Such a change is now held and sent once the widget is on the page

### Added

- Unit tests for `Model/Quote/GuestEmail` and `CustomerBuilder`: the email kept on a guest's quote with no address touched, the kept email sent to Qliro and an email on the address winning over it, an internationalised address accepted, a logged in buyer keeping the account email, an email already on the quote winning, and what is not an email being ignored
- An end to end spec, `Test/E2e/tests/checkout-iframe-unlock.spec.ts`, runs a guest checkout into the iframe against a Qliro test merchant. It fails while the widget's first field cannot be clicked or the widget keeps polling, and while Qliro is not handed the email typed in the shipping step. It is off unless `QLIRO_CHECKOUT_E2E=1` is set

### Changed

- Merchant names and data from the orders they reported are gone from this changelog, the code comments and the unit tests. The organisation number a test used is Qliro's own test number for a Norwegian company, and the product and company names in the test carts are placeholders

## [1.7.58] - 2026-09-30

### Fixed

- An order is no longer placed with a delivery the buyer had moved away from. The checkout sent every delivery the buyer picked to the store at once, and the store could process those requests in another order than they were sent, so the last one processed could be a choice already changed: the buyer picked free shipping in Qliro and the order was placed with a 99 SEK delivery that the reservation did not carry. The Qliro checkout script now sends its requests that write the quote, the delivery, the customer, the payment method, the cart refresh and the lock, one at a time, each after the one before it has been answered, because each of them saves the shipping address with its method. Qliro's own server callbacks are not part of that order, which is what the two changes below are for
- The validate callback puts the delivery Qliro states on the quote and saves it, when the quote is on another one. It used to apply `SelectedShippingMethod` only to a virtual quote, and the line comparison skips shipping lines, so the mismatch was accepted. When it moves the quote, it declines the order if the store prices that delivery more than an öre away from Qliro's shipping line, or charges for it where the Qliro order has no shipping line. A code the quote was never rated for is logged and accepted as before. Unifaun and Ingrid keep their own code and are not affected
- Placing the order takes the delivery from the shipping line of the Qliro order, not from whatever the quote was last left on, when the quote was rated for that code. Only placing does: the refresh during checkout still leaves the delivery to the checkout, which can be ahead of the Qliro order. An order placed with another delivery or another delivery price than the Qliro order carries is logged

## [1.7.57] - 2026-09-29

### Fixed

- The c/o the buyer gives in the checkout now reaches the order. Qliro sends it as `CareOf` in the validate callback and in the order read before placement, and `AddressConverter` set it on the quote address as `care_of`, a field Magento does not have, so it was dropped when the quote was saved and the order was placed with an incomplete address. It is now written as a street line under the street, `c/o Rosi Röckl`, on both the billing and the shipping address, which is where the admin, the invoice, the PDF and a shipping integration read the address from. It goes under the street and not above it because an integration takes the first line as the street its carrier validates. No schema change, so nothing has to be installed for it. A repeated payload does not add the line twice, a c/o the buyer typed with the prefix keeps theirs, a c/o the buyer removes in the checkout is removed from the quote, and no c/o is written while Qliro sends no street, so a half filled address never gets a c/o in place of the street
- A quote address carrying such a line is sent to Qliro with the c/o in `CareOf` and the street without it, so a recurring order or a prefilled checkout does not hand Qliro the c/o glued to the street. The first line is always read as the street

### Added

- Unit tests for the c/o on the quote address, a repeated payload, a prefix typed by the buyer, a c/o the street already carries in another case, a removed c/o, a masked or empty street, and the c/o line sent back to Qliro in its own field

## [1.7.56] - 2026-09-27

### Changed

- Every PHP file of the module declares `strict_types=1`. Until now 181 of 434 did, split by the age of the file, so two classes calling each other could disagree on whether `"100.0000"` becomes a float or a `TypeError`. Strict types only govern the calls a file makes, its returns and its typed properties, so no signature Magento calls into changed: every fix is an explicit cast where the module makes the call. Valid input gives the result weak mode gave
- The call sites that would have failed were found with a PHPStan rule over native types only, since a docblock `@return float` on a Magento getter says nothing about the database string it returns, and read file by file for what the rule cannot see: dynamic calls, `$proceed`, untyped receivers. Money paths first: order lines, fees, capture and refund builders, then the checkout, the callbacks and the API client, then the rest
- `ContainerMapper` hands a typed setter the type it declares when the value comes from Qliro's JSON: a number into a string setter, a whole number string into an int or float setter. The saved card callback carries `CardBin` and `ExpiryMonth` as numbers into string setters, which is a fatal under strict types. A fraction or an id past the int range is not truncated into an int setter, it fails as before
- Call sites that weak mode converted silently and strict types would have turned into fatals are made explicit. None of them failed before this release. The ones on every order: `Helper/Data::formatPrice()` passed `false` as the thousands separator, which is the price of every order line, fee and discount sent to Qliro, and `Service` passed the int Qliro order id to `str_replace` when building the URL of every GET and PUT. Besides those, exceptions built from a `Phrase` or from `getCode()` of a database exception, which is a string, and ids, quantities and totals read from the database reaching `int` and `float` parameters as strings
- Where a cast would turn a value weak mode rejected into a plausible wrong one on a money path, the conversion is guarded instead. The parent transaction id and the Qliro order id of a refund are converted only when they are a whole number, since `(int) "123-capture"` is `123` and would refund against another transaction. `formatPrice()` converts only a number or null, so a value that is not a price still fails rather than being sent as `0.00`
- `UpdateShippingPrice` reads a price posted as a numeric string as a float. The widget posts a JSON number, which already worked; a string used to be converted by weak mode and would otherwise fail
- `CONTRIBUTING.md` records the conventions: strict types in every file, casts at the call site and never on a signature Magento owns, constructor property promotion with `private readonly` for new code

### Fixed

- The `@inheirtDoc` and `@inerhitDoc` typos

### Added

- `Test/Unit/StrictTypesTest.php` fails on any PHP file without `declare(strict_types=1)`, and unit tests for the JSON to setter conversion, `formatPrice`, the shipping price the widget posts, and the ids the refund reads from the database
## [1.7.48] - 2026-09-22

### Fixed

- The organisation number no longer reaches the order printed in front of the company name. Qliro sends a business buyer's company as one string, `123456785 Test Kommune`, and `AddressConverter` wrote it to the quote address as it stood, so the billing and the shipping address of the order both carried the number as part of the name. The number is now taken off the front of the name and written to `vat_id` on the placed order, and only where the name really starts with it, digit by digit and whatever separators either side spells it with, so a name Qliro sends on its own is left untouched. A number that is only the start of a longer one is not a match: `123456785` against `1234567850 AB` used to leave `0 AB` as the company name. A name that is nothing but the number is kept as it is rather than emptied, because an empty company would announce the buyer to Qliro as a private person on the next order update
- The number is written to the order and never to the quote. `vat_id` on a quote address is the field Magento validates online against VIES when **Stores > Configuration > Customers > Customer Configuration > Create New Account Options > Enable Automatic Assignment to Customer Group** is on, and it moves the buyer into the group the store keeps for an invalid VAT id when the answer is no. An organisation number is not a VAT number, so that answer is no for every company buying through Qliro: measured on 2.4.9, a Swedish quote carrying `5566778899` moved from group 0 to the invalid group and spent 0.58 s in the VIES call, inside the order fetch the checkout waits for. `Model/Order/OrganizationNumber` writes the number onto the billing and shipping address of the order once it is placed, so it reaches the invoice, the shipping label and the admin without any of it touching the group, the tax or the total Qliro was given. A number already on the address is left as it is
- The buyer's own identity number is never written to `vat_id`. Qliro carries the organisation number in the customer's `PersonalNumber`, which for everybody else is their personal identity number, so the number is only read as a company's where the address carries a company name. That is the same rule `CustomerBuilder` already sends the juridical type by
- A company the identified buyer does not have is cleared from the quote address, and only the company: a `vat_id` the store's own checkout form or address book put there is left alone. The converter writes no null, so nothing could take a company off a quote once it was on one: a buyer who starts the checkout as a company and completes it as themselves kept it, and so does a quote that took the store name from the shipping placeholder of a release before 1.7.26, which is the order a merchant reported with the store's own name on the shipping address of a private customer. Only an address that carries a postcode is read this way, because Qliro masks the address, the company with it, until the buyer is identified, and an empty company name there says nothing about the buyer

### Added

- `Model/QliroOrder/Customer` accepts `VatNumber`, and it is preferred over `PersonalNumber` as the organisation number wherever Qliro fills it. The field is in the payload and empty today, and `ContainerMapper` drops any key the container has no setter for, so the module would have thrown it away the day the checkout starts sending the two apart. Both numbers are tried when the company name is split, because the one that answers for the order is not always the one the name was glued to: a `VatNumber` carries the country prefix, a name carries the bare number. It is on the container and not on `QliroOrderCustomerInterface`, so nothing implementing that interface has to change
- Unit tests for `AddressConverter` and `Model/Order/OrganizationNumber`, pinning the number split off the company name, the number never reaching the quote, a name whose number merely starts with the one Qliro sent, the separators either side can carry, a company name Qliro sends without the number, a name that is only the number, `VatNumber` winning over `PersonalNumber`, a private buyer's identity number never reaching `vat_id`, the company cleared for an identified buyer who has none, and the company kept while the buyer is not identified yet
## [1.7.47] - 2026-09-22

### Fixed

- A call to Qliro that is never answered no longer holds the checkout open. `Model/Api/Service` was handed a bare `GuzzleHttp\Client` with no configuration, and Guzzle's own defaults are no connect timeout and no request timeout, so the client waited for as long as the connection stayed open. Every checkout render, quote update and shipping change goes through it inside the customer's own request, so one unanswered connection held a PHP worker until the web server killed it, and the customer watched a spinner until then. Every call now carries both timeouts

### Added

- **Payment Methods > QliroOne Checkout > API Timeouts**, four fields in seconds, per store view: the connect and the request timeout for a call somebody is waiting for, defaulting to 5 and 15, and the same pair for a call nobody is waiting for, defaulting to 5 and 60. The first pair is short because a customer or an admin is watching the page it renders. The second is longer because nobody is, and abandoning a capture Qliro has already accepted is worse than waiting for the answer. Both accept 1 to 300 seconds, and a field left empty or holding anything that is not a whole number of seconds falls back to its default rather than to no timeout at all, because 0 is what Guzzle reads as an unlimited wait
- The call says which pair it wants, not the class it goes through. `Service::get()`, `post()` and `put()` take the profile as a last argument, and the callers name it: the checkout render and the admin order screen are calls somebody waits for, the status push, the pending page poll, the recurring placement, the reservation read before a capture, the capture, the refund and the cancellation are not. The same client serves both sides in each case, which is why the class could not decide it. A call that names no profile keeps the one its instance was built with, and that default is the shorter pair, so anything constructing a `Service` by hand is unaffected
- A capture or a refund is sent under a `RequestId` that repeats when the merchant sends the same document again, `Model/Api/RequestId`. A settlement that times out may have been booked by Qliro before the answer was lost, Magento rolls its own invoice or credit memo back, and the merchant does it again: under the fresh id the module used to stamp, that is the buyer's money taken or given back twice. Qliro books a repeated id once. The id is built from the order, what it had already settled, and the transactions and amounts being settled, because the invoice and the credit memo have no id until Magento saves them, which happens after this call. A settlement the merchant really means a second time differs in what the order had already settled, so Qliro books that one
- Unit tests for the new settings and for the calls that carry them: the fall back to the default rather than to no timeout, the cap at 300 seconds, each call type reading its own fields, the values read for the store the call is made for, and a timed out call surfacing as the `TerminalException` the checkout controllers already answer with a customer facing message rather than as a fatal
## [1.7.46] - 2026-09-22

### Fixed

- A capture no longer settles a quantity nobody asked for. Qliro carries the quantity of an order line as a whole number, and the capture cast the Magento quantity to an integer on the way out: an invoice of 0.5 became 0, which dropped the line out of the capture entirely while Magento recorded it as invoiced, and 2.5 became 2, which captured less than the invoice. Both paths are affected, the capture on invoice and the capture on shipment
- The cart is refused before a Qliro order is created for it, with a message naming the line the buyer has to change. The refusal sits where the create request is built, which is the one point the standalone checkout page, the payment method in the native checkout and the merchant payment all pass through, so no mode can slip past it. A store selling by weight or length, or using a fractional `qty_increments`, is what produces such a cart. Truncating it made the line total wrong, and Qliro refuses the whole order on a totals mismatch halfway through the checkout, which is what a buyer saw instead
- The validate callback declines a cart that turned fractional after the Qliro order was created, naming every such line in the log from the same reading the refusal above uses. Otherwise the order would be placed for a quantity Qliro was never told about
- An order that already holds a fractional line, placed before this release or through the admin or the API, is refused at the capture and at the shipment, naming the line. Settling such a line at a quantity of the module's own invention is worse than not settling it, and the merchant is told to settle the order outside Magento
- `CreditMemoItemsBuilder` truncated a refunded quantity the same way, 1.5 refunded as 1. Nothing in the module wires that builder up, it is kept because a store may have wired it up on its own, and it now refuses the line rather than refunding a part of it
- A whole quantity is sent to the checkout as a whole number. Magento computes the quantity of a child line, a bundle selection times the bundle's own quantity, so a line of three could reach the payload as 2.9999999999999996, and Qliro reads that as a fraction and refuses the order over it. A quantity that is not whole is still sent as it stands, because the cart it belongs to is refused before that and rounding it would charge a quantity nobody asked for
- The invoice the module creates from a Qliro shipment callback carries the quantity that was shipped. It cast that quantity to an integer too, and that invoice is Magento's own, where a decimal quantity is what a store selling by weight records

### Changed

- The quantity of a line is decided in one place, `Model/QliroOrder/LineQuantity.php`, which the checkout, the capture, the shipment and the refund all ask. A settlement asks at the one point the quantity reaches Qliro rather than per invoice line, so a line the capture never sends, the child of a bundle, cannot refuse an invoice whose capture is correct, and the quantity left to invoice on a configurable, which replaces the shipped one, is checked as the one that goes out. It rounds rather than casts, because a quantity reaches a builder through a float and a cart of three can arrive as 2.9999999999999996, which the cast turned into two. A quantity within a millionth of a whole number is that number, which is far below the smallest fraction a store can sell, `qty` being `decimal(12,4)`
- The refusal reaches the buyer wherever Qliro is shown: on the checkout page in place of the widget, instead of "QliroOne Checkout has failed to load. Please try to reload page." which is what a reload cannot fix, and in the payment panel of the iframe mode instead of "Qliro checkout could not be loaded". It travels as `Model/Exception/UnsupportedQuoteException`, so only this refusal is shown and every other failure keeps the message it had
- The README says that the payment method carries a whole quantity only, and what happens to an order that holds a fraction

### Added

- Unit tests: the quantity class, the cart validator, the observer that refuses the cart before the order is placed, the validate callback decline, a fractional quantity refused by the capture, the shipment and the refund, a fraction on a line that is never sent leaving the capture alone, a fraction left to invoice on a configurable, and a whole quantity reaching the checkout payload as a whole number
## [1.7.45] - 2026-09-22

### Added

- Qliro can open inside the native checkout instead of sending the buyer to its own page. **Payment Methods > QliroOne Checkout > General > Payment method display**, on a store that already shows Qliro as a payment method, chooses between the redirect it has always done and an iframe in the payment panel. The default is the redirect, so a store that upgrades keeps the checkout it has
- The iframe is fetched when the buyer picks Qliro, through `checkout/qliro_ajax/getSnippet`, and not when the payment step loads. A buyer who pays with another method never creates a Qliro order

### Changed

- The native checkout owns identity, address and delivery in the iframe mode, and Qliro is told so. The customer block is sent locked, with `LockCustomerInformation` on the block itself, which is where Qliro reads it: measured against the sandbox, the widget then offers neither its change button nor the personal number lookup, while the same flag at the top level of the create request changes nothing. The lock holds the whole block, the mobile number with it, because a `LockCustomerMobileNumber: false` beside it does not reopen that field, and in this mode the phone is the one the native checkout collected. The block is sent whether or not the quote carries an email: Magento gives a guest quote one only when the order is paid for, so gating the block on it left every guest with nothing prefilled and nothing locked. An address that is still empty is never locked, because a virtual cart takes the billing address and the native checkout collects that inside the payment step, so it can be blank at the moment Qliro is picked, and a locked empty address leaves the buyer with no field to type one into anywhere. The phone number is locked with the rest of the block, because Qliro offers no way to keep one field of a locked block open, and the buyer changes it in the checkout step above the widget
- Qliro is sent only the delivery method the buyer already chose, so the iframe shows no delivery picker of its own and the order cannot move off the method Magento rated. The reduction happens in `ShippingMethodsBuilder`, which both the create request and the quote update come through, so the two cannot disagree and the picker cannot reappear after a cart change. A selection that is not among the rated methods sends the full list and logs why, because the cost of delivery travels on that list and has no line of its own
- The Qliro order is created for the country on the quote, in the iframe mode, and that country is left on the quote. Everywhere else the country comes from the country selector, GeoIP and the store default and is written back to both quote addresses, which is harmless where Qliro owns the address. Here it would replace a country the buyer chose with one they did not and leave a delivery method and a tax that belong to neither, and creating the order for the resolved country while sending a locked address of another would hand Qliro one country's address under another country's rules, with no field for the buyer to correct it in
- An address Qliro reports back is not written onto the quote in the iframe mode, where the native checkout owns it, and the snippet request reuses the fetch the checkout page makes rather than repeating it
- A buyer who has already paid and returns to the checkout reaches the pending page that waits for their Magento order, rather than a panel that fails to load for good. The snippet request also clears a link the widget left locked, which the redirect mode cleared by reopening the Qliro page and nothing else would clear here: a locked link refuses every later change to the cart
## [1.7.44] - 2026-09-18

### Fixed

- An order placed before 1.7.0 can be captured again on a store that has upgraded to 1.7.42 or later. Every version before 1.7.0 reserved its order lines with the cart item id in front of the sku, 1.7.0 through 1.7.41 reserved them with the sku alone, and 1.7.42 read an order carrying no stamp as one of the second kind. A store coming straight from 1.6.x therefore captured its open orders under a line reference Qliro had never reserved, and Qliro refuses such a capture for good, so those orders could not be captured at all

### Changed

- The format a reservation holds is read from the reservation instead of assumed. Before the first capture of an order that carries no stamp, the module fetches the Qliro order and matches its line references against the order's own items in both formats, then stamps the answer on the payment the way an order placed from 1.7.42 on stamps itself. That is one extra call per order, once, and it stops happening as the orders predating the stamp are captured
- A reservation that cannot be read, or whose lines answer both formats or neither, leaves the order unstamped and read the way this version already reads an unstamped order, so a capture is never sent on a guess. The capture goes to the same API, so an outage is reported by the capture itself
- `Qliro\QliroOne\Api\Client\OrderManagementInterface::getOrder()` takes an optional store id and sends it with the request, and every call site passes one: the capture the store its order belongs to, the merchant payment the store of its quote, and the admin lookup the store of the order behind the link. A merchant running more than one store with its own Qliro credentials would otherwise have read the order with the credentials of whichever store the admin is in

## [1.7.43] - 2026-09-14

### Fixed

- The validate callback no longer declines orders a Multi Source Inventory store can ship. It asked the legacy stock registry, which reads `cataloginventory_stock_item`, and on an MSI store that is not what Magento sells from (GitHub issue #50)
- The stock check counts the quantity in the cart. It read the in-stock flag alone, so a cart of ten against a stock of one passed it
- The `OutOfStock` flag sent to Ingrid comes from the same reading as the callback, so the two cannot disagree. It came from the same legacy stock row

### Changed

- Stock is read in one place, `Qliro\QliroOne\Api\StockAvailabilityInterface`: MSI when the inventory modules are enabled, the legacy stock registry when they are not. The inventory modules stay optional, `composer.json` requires none of them
- A cart is read the way Magento reads it when it takes the stock for an order, `Model/Stock/QuoteLines.php`: a line with children is answered by its children, a child counts for its own quantity times its parent's, and the same sku on two lines is one quantity
- A type that keeps no quantity of its own, a bundle, a configurable or a grouped product, is not refused on stock, and neither is a cart that has already become an order. An inventory that cannot be read lets the line through and logs why, because Magento checks the stock again for real when it places the order
## [1.7.42] - 2026-09-14

### Fixed

- A cart holding one sku on more than one line no longer stops at the last step of the checkout. `Model/Product/Type/Handler/DefaultHandler.php` has labelled every order line with the sku alone since 1.7.0, and Qliro identifies a line by that label: it merged two lines carrying the same one into a single line of the summed quantity. The validate callback then compared the cart against the Qliro order, saw 25 against 50 and declined the purchase, which is the right call on a total it cannot verify and the wrong number to be comparing. The label carries the cart item id again, the format the module used before 1.7.0 and the one the line metadata has carried all along, so two lines of one sku stay two lines. Reported by a merchant, where it stopped 11 of the 12 checkouts that reached the payment step over four days, and where the buyer had usually identified with a personal identity number before the refusal
- The same cart failed the comparison even when Qliro kept the two lines apart, because the lines were priced differently. `Model/QliroOrder/Builder/ValidateOrderBuilder.php` indexes both sides by the label, so the second line of a sku replaced the first on each side, and the surviving pair was compared across lines: 19.75 against 20.08 on a cart of two lines priced 24.69 and 25.10. A label that stands for two lines now ends the comparison and says so in the log, naming the label and the side it came from. The module keeps the label unique per line, so this is a store's own line builder or a third party, and the amounts of whichever line the index dropped were never checked
- A credit memo line is matched to its order line by the whole label rather than by the sku, `Model/QliroOrder/Builder/CreditMemoItemsBuilder.php`, so two lines of one sku each take their own refunded quantity instead of both taking the first one's. A line that is not a product is no longer also looked up as one. Nothing in the module wires this builder up, it is kept because a store may wire it up on its own

### Changed

- An order the module places is stamped with the format its reservation was built in, `qliro_line_reference_carries_item_id` on the payment. Qliro refuses a capture whose lines disagree with the reservation, and refuses it terminally, so an order placed before this release would have become uncapturable rather than merely mislabelled: its reservation holds the bare sku and its capture would have asked for a line Qliro has never seen. `InvoiceShipmentsBuilder`, `ShipmentShipmentsBuilder` and `CreditMemoItemsBuilder` put their product lines back into the shape the order was reserved with when the stamp is absent, so orders open at upgrade time still capture and refund
- A checkout already open when the store upgrades relabels itself on its next quote update, which the checkout sends whenever the cart, the address or the delivery method moves. Until it does, its Qliro order holds the old labels and the validate callback declines the purchase rather than comparing a cart against lines it cannot find, which is the same refusal as any other disagreement and is cleared by the update
- The label, its two formats and the stamp live in one class, `Model/QliroOrder/LineReference.php`, rather than a `sprintf()` in the handler and an `explode()` in each place that reads one back. A sku may hold the separator itself, so the cart item id is everything before the first one and the sku is the rest
## [1.7.41] - 2026-09-14

### Added

- Unit tests for the builders that decide what a buyer is charged, so a change in the amounts is caught before it reaches a merchant. Nothing a store installs changes in this release
- The order lines a cart is sent as, `OrderItemsBuilder` through the type pool `etc/di.xml` wires: a simple line carries the cart's two amounts and the rate Magento calculated, a configurable is one line priced and counted from its parent rather than two, a bundle priced from its children sends the bundle line at zero, a line no handler claims or that lost its merchant reference is left out, and the builder releases the cart it built from. The pool the tests build is checked against `etc/di.xml`, so the two cannot drift apart
- The delivery options, `ShippingMethodBuilder`: the option the cart has selected is sent with the totals the cart collected for it, every other option is priced from its own rate taxed for the address, and both amounts carry the two decimals Qliro accepts
- The capture, `InvoiceShipmentsBuilder`: a partial invoice carries the quantity being invoiced now, a configurable is captured at its parent's quantity, a child whose parent is not in the invoice is left out, an invoice that captures nothing sends no shipment, and only the first invoice of an order is marked as the first capture, which is what the shipping and fee handlers read
- The refund, `AddItemsToInvoiceBuilder`: one negative line against the capture, at the credit memo's total and the rate its lines are taxed with, no rate at all when the memo mixes rates, the rate read only from the lines actually refunded, and a refund spread over several captures carrying each share and each rate
- The update a changed cart is pushed with, `UpdateRequestBuilder`: the lines and the delivery options both reach the update, and a store with no delivery integration sends no delivery configuration

## [1.7.38] - 2026-09-10

### Fixed

- A callback endpoint answers a malformed token with a refusal rather than a server error. The token is a query parameter of an endpoint open to the internet, so `?token[]=x` reached `explode()` as an array and returned a 500, and an absent one raised a deprecation. Anything that is not a non-empty string is refused before it is read, and a throwable from decoding is a refusal too
- A store that is active with no API credentials configured no longer accepts every token. The signature was computed with an empty key, which anyone can compute, and the merchant claim was compared against an empty configured key, which an empty claim matches, so every callback token was forgeable while the store was mid setup. There is nothing to verify against, so nothing verifies
- The callback token's signature is compared with `hash_equals()`. `Model/Security/Jwt.php` compared it with `!=`, which returns on the first byte that differs and so reports, in the time it takes, how much of a forged signature was right. The same operator compares two numeric looking strings as numbers, so a signature of `0` and one of `0e12` were equal to it, and an HMAC is raw bytes that can take either shape. The algorithm named in the token header must also be one this module signs with, and a header naming `none` or `RS256`, or naming nothing at all, is refused before any signature is computed. The verifier is told which algorithm to expect rather than reading it out of the token, so a header cannot talk the check into one of the other supported algorithms either
- A failed token check no longer writes the merchant API key, the presented merchant id or the token itself into the log. The mismatch line logged the configured key next to the presented one, and the expiry line logged the whole decoded payload plus the token, on an endpoint anyone on the internet can post to. Both lines now carry a fingerprint of each value, which still tells an operator whether the two differ

### Changed

- The callback token expires on a schedule a merchant can defend. It was minted with a three year lifetime, which is not an expiry so much as the absence of one: a url leaked from a create request stayed replayable for the life of the integration. The lifetime is now **Payment Methods > QliroOne Checkout > Notification Callbacks > Callback Token Lifetime (days)**, 1 to 1095 days
- Changing that setting cannot break a callback already registered with Qliro. Each token carries the expiry it was minted with and the check reads it from there, never from the configuration, so the setting only decides the life of tokens minted after it changes. A token minted with the old three year expiry keeps working until it runs out, which is also why the upgrade needs no data patch to protect existing orders: they are already protected by the tokens they carry, and the new default applies to every store's future orders alike. The window has to outlast the time between placing an order and its last capture or refund, because those push to the url the order was created with, which is why the shipped default is 1095 days, the length of the Swedish right of complaint, and why it is a setting rather than a constant: only the merchant knows when their orders stop settling. What an expired token costs is concrete, so the default does not gamble on it: the callback is refused, the capture or the refund is never confirmed on the order, an order held for capture confirmation stays held, a queued sequential refund stops advancing, and nothing reconciles any of it later because the module polls no status. A store that settles sooner should shorten the window, and a refusal for this reason is logged as a warning naming the setting
- `Jwt::decode()` verifies against `HS256` unless a caller names another algorithm, where before it took the algorithm out of the token being checked. Everything this module has ever minted is `HS256`, so no token in the wild is affected, but the class is public: a store or an extension calling `decode()` on an `HS384` or `HS512` token of its own has to pass that algorithm as the new fourth argument. Passing `null` there keeps the old behaviour of trusting the token's own header, which is what this release exists to stop relying on
- The checkout token keeps its own two hour life and its own words. It runs through the same class, so without that the routine case of a customer leaving a tab open would have logged a warning about a refused callback, naming a setting that has nothing to do with it

### Added

- Unit tests for the token: a token the module signed, a payload rewritten under a valid signature, a signature tampered in each of the shapes a loose comparison would have accepted, `none` and the other unsupported algorithms, a token signed with another secret, a malformed one, an expired one, one issued for another merchant, that a failed check writes neither key nor token, that the lifetime is the configured one, and that a token minted with the old three year expiry is still accepted

## [1.7.37] - 2026-09-10

### Fixed

- The callback token check no longer writes the store's own API key into the log. `Model/Security/CallbackToken.php` logged the configured key next to the one a callback presented on every merchant mismatch, and logged the decoded token payload whole when a token had expired, whose merchant claim is that same key. Both lines now carry a fingerprint of each key, which still tells an operator whether the two differ, and neither carries a key
- The callback urls no longer give the credentials away. Every create and update request carries five `Merchant*Url` fields, and each one ends in `?token=` with a JWT whose payload is the merchant API key in base64: masking by key name cannot see it, and masking by value cannot either, because the key is encoded. A store using Callback HTTP Auth also had its username and password in those urls, in cleartext, on every checkout, and the inbound `uri` of every callback carried the same token back. The credential part of a url is now masked wherever a url appears, the user and password before the host, the token in the query and a JWT anywhere at all
- The merchant API key is no longer written to the log. `Model/Api/Service.php` injects `MerchantApiKey` into the outbound body and then logs that same body, so every API call wrote the key into `qliroone_log` and into `var/log/qliroone.log`. Every key named like a credential is now masked before any handler can write it, at any depth and under any spelling, and so is a credential spelled out inside a serialized body that reached the log as text (GDPR and PCI)
- Customer data in request and response bodies is masked the same way: the email, the mobile number, the personal identity number, the first and last name, the care of, the company name, the street, the postal code and the city, under Qliro's spellings and Magento's own. `taxvat` and `dob` are covered too, which is where a Swedish Magento store keeps the identity number and the date of birth, and a field holding a list is masked whole, which is how Magento keeps a street. An email address and a Nordic identity number are also masked wherever they turn up in free text, because a callback body carries a customer record and sets no tag at all
- The `sensitive` tag now does what its name claims, and covers everything it should. `Model/Api/Client/Merchant.php` had been wrapping three of its calls in `addTag('sensitive')` since the beginning while nothing ever filtered on it: the manager only collected the tag and the handler wrote it into a column. The tag is now set in `Model/Api/Service.php`, so it covers every exchange with Qliro rather than three merchant API calls, and in `Helper/Data::readPreparedPayload()`, so it covers the callback bodies Qliro posts back. A tagged line is additionally scanned for an international phone number, which outside a customer record is too easily an id. The three manual tags are gone, they were saying the same thing in fewer places
- An exception in the log context no longer writes a payload out. Magento's own formatters unpack a throwable after every processor has run, and the file log printed its message in full, which for a rejected request is Guzzle's message with the response body in it. An exception is now kept as its class, its masked message, its file, its code and its masked trace, which is what it is logged for. An object of any other kind is unpacked to its public properties before the masking rather than after, and a structure that holds itself terminates instead of exhausting the stack
- The tags of the log manager are counted rather than kept as a set. Five places now open a sensitive scope, and with a set the first scope nested inside another would have had its end take the tag the outer one still held, quietly turning the masking down for the rest of that scope. `setMark()` has kept a stack of its own since the beginning, and the tags now keep the same promise

### Changed

- The store's own credentials are masked by value as well as by key name, `Model/Logger/SecretProvider.php`. Masking by key name holds only as long as every call site names its keys the way the redaction expects, and the two token check lines above did not: they wrote the key out under `configured` and as a `merchant` claim. Whatever a value is called, if it is the configured API key or secret it is masked
- The masking is one class, `Model/Logger/Redactor.php`, applied by `Model/Logger/Processor/Redact.php` on the QliroOne log channel rather than at each call site. A line reaches the table and the log files masked whoever logged it, the API service, a callback controller or an exception message, and a new call site cannot forget to ask for it. The processor cannot break a checkout either: Monolog lets an exception from a processor out into the flow, so a failure inside the masking is caught and the line is written with nothing readable in it
- The API response is logged as the array it is instead of `print_r()` of it. As text its keys were invisible to any masking, and the log line is more readable this way. A field spelled out in text is masked as well, in JSON and in the `[Key] => value` of a dump, so a payload that reaches the log as text from anywhere else is covered
- The merchant reference of a line is never masked, wherever it appears in that line. Many stores number orders as a date and a counter, `20260909-0001`, which is exactly the shape of a Nordic identity number and nothing can tell the two apart by looking. The reference of the line being written is known, so it is held out of the patterns and put back after: any other value of that shape on the same line is still masked, and a reference from another line is not spared
- What a log line is found again by stays readable on a masked line: the endpoint, the uri, the request method, the status code, the order ids, the merchant reference and the amounts. The digit scanning the tag turns on would otherwise have taken a ten digit order id out of the endpoint and left nothing to correlate the line with
- The README says what the module logs, what is masked and how long rows are kept

## [1.7.36] - 2026-09-10

### Added

- `qliroone_log` is pruned. Every API call and callback writes a row there, payloads included, whatever Debug Mode says, and nothing ever deleted one. A nightly cron job, `qliroone_prune_log`, and `bin/magento qliroone:log:prune` both delete the rows behind the retention window
- The window is a merchant setting, Debugging > Log Retention (days). The module ships with 0, keep everything, and a data patch opts an installation with an empty log table into 30 days. Deleting payloads cannot be undone and the code is deployed before `setup:upgrade` runs, so the safe state is the shipped one
- The setting lives on the default scope only, and is refused on any other: a log row carries no store id, so one window covers the table. The ticket asked for it per store, which such a table cannot honour
- Deletion runs in batches of 5000 rows on the indexed `date` column, at most 200 batches per run, ordered by `date, id` so a replica deletes the same rows. A run that stopped at the cap says so, in the log and in the console

## [1.7.35] - 2026-09-10

### Fixed

- The two unused checkout builders, `FeeBuilder` and `ShippingOrderItemBuilder`, stated no VAT rate at all, and `FeeBuilder` had the two amounts the wrong way round, the inc VAT amount on the ex VAT field and the ex VAT amount on the inc VAT field. Nothing in the module wires either builder up, they are kept because a public class may be wired up by a store on its own. Both now state the rate the line is taxed with, asked from Magento's tax calculation for the fee tax class and the shipping tax class, because the fee model and the tax helper hand over amounts they have already rounded and a rate read off those would state one no jurisdiction charges, 5.99 over 4.79 reads back as 25.05
- `Fee::getQlirooneFeeExclTax()` returned the inc VAT amount unchanged when the fee is configured without tax. It runs the inc VAT amount through the tax calculation a second time to take the VAT off, and told that pass the amount excludes tax, so the calculation had nothing to take off. The second pass is now told the amount includes tax whatever the setting says, which it does by then. `FeeBuilder` is the only caller

### Changed

- The order line rounds itself. `Item::setPricePerItemIncVat()`, `setPricePerItemExVat()` and `setVatRate()` round to the two decimals the Qliro API accepts, so a value with more decimals cannot leave the module whichever builder produced the line, and a new builder cannot repeat the outage from GitHub issue #122 by forgetting to. The builders that already round keep doing so, the line is the last line of defence, not the first
- `Model/QliroOrder/LineVatRate.php` is the one owner of the precision, the rate derivation and now the reverse derivation too: `exVatFromIncVat()` gives the ex VAT amount a refund line has to carry for its inc VAT amount and rate, with the inc VAT amount rounded first so the ex VAT amount matches the one that is sent. `DefaultHandler` and `AddItemsToInvoiceBuilder` use the class instead of their own arithmetic, which was the same expression written out twice more, and `DiscountAmountResolver`, `InvoiceFeeHandler` and `AddItemsToInvoiceBuilder` take the precision from it rather than carrying their own `2`
- `DefaultHandler` still prefers the tax percent Magento calculated on the quote item and still falls back to the store calculation as a last resort. In between, the rate it reads off the two prices is read before they are rounded, the way `ShippingFeeHandler` has read it since 1.7.27, so the same prices give the same rate on the reservation and on the capture
- A product line for a tax exempt customer states 0, not the store rate. `DefaultHandler` took a tax percent of 0 on the quote item, which is what Magento writes for a customer group or destination without VAT, as no tax percent at all, then took the 0 the equal prices imply as no rate either, and asked the store calculation, which answered with the product's own class rate. The line went out as 100.00 / 100.00 / 25, a rate on amounts that hold no VAT. An explicit 0 is now a statement and equal prices state 0 too; only a line with no price at all still asks the store

### Added

- Unit tests for the `Item` guard, the `LineVatRate` reverse derivation, `DefaultHandler` and the two builders above. The new `LineVatRate` argument of `DefaultHandler` is optional, so a store's own product type handler calling the parent constructor with the old signature keeps working, and so is the tax calculation `ShippingOrderItemBuilder` now takes

## [1.7.34] - 2026-09-10

### Fixed

- The `shippingMethods` callback rates and prices the quote in the store view the quote belongs to. Qliro calls it back server to server, so the request carries no session, and whether it also loses the store view depends on `web/url/use_store`: the callback URL carries a store code only when that is on, and Magento ships it off, so by default the callback resolves to the default store view. A quote from any other store view was therefore built there: the delivery price was converted into the default store's currency while the Qliro order was created in the quote's currency, so the number Qliro charged was a Swedish figure spent as Danish kroner, the method names came out in the default store's language, and any carrier reading the current store rather than the rate request rated for the wrong store as well. `Model/Management/ShippingMethod.php` now emulates the quote's store around the whole build. Magento allows a single level of emulation and refuses a nested one silently, so the emulation is stopped only when the start actually moved the current store, otherwise a callback running inside someone else's emulation would end it early
- The shipping rate is converted into the quote's own currency rather than the current store's. `CreateRequestBuilder` states the quote's `getQuoteCurrencyCode()` as the order's currency and the order lines are priced in it, so the delivery line has to agree. A quote that never collected totals carries no currency code, and `Magento\Directory\Model\Currency::convert()` throws on an empty one rather than declining, so the quote's store default stands in for it

### Changed

- A decline that carries a rateable address now says what decided the rating. `logDecline()` in `Model/QliroOrder/Builder/ShippingMethodsBuilder.php` reported the postcode, the country and the number of rates it found, which reads the same whether the postcode really has no delivery or a carrier answered nothing for a reason of its own. It now also carries the store view the quote was rated in, whether the street and the city reached the quote at all, and, only for the notice a rateable address produces, the display and base currency of that store view, the quote's currency and the carriers Magento had to ask. The store view is the important one: without it the only way to tell which store view a request ran in is the language the product names came back in
- The currency pair is there because a third party carrier that reads the display currency while Magento denominates the amount it rates on in the base currency returns nothing wherever the two differ, which is a store view level failure that looked exactly like an unsupported postcode. Whether the street and the city arrived is there because a carrier can require them and rate on nothing without them, and Qliro reports `{"isMasked": true}` in place of the address until the customer has identified. The values themselves stay out of the log, only whether they are set
- The carrier lookup is paid for only on the notice, not on the debug line an address that cannot be rated yet produces, since that one is the normal state of every checkout before identification. The whole scope lookup is wrapped so a failure in it reports itself in the context and leaves the decline alone: a logging line must never be what turns a decline into a critical

## [1.7.32] - 2026-09-10

### Fixed

- Every fee line of the fetched Qliro order is booked on the Magento order, not only the last one. `OrderItemsConverter` replaced the whole `qliroone_fees` array on each fee line, so a second one was dropped from the grand total, the invoice, the credit memo and the capture, leaving the Magento order short by its amount. Qliro sends a single `InvoiceFee` line today and payments confirmed a second is contractually possible, so this was reachable rather than theoretical. An order carrying no fee line now stores an empty set instead of leaving a fee from an earlier conversion of the same quote in place
- A recurring order records the payment method of the order rather than of its last payment transaction. `PlaceRecurringOrder` stamped the quote once per transaction and each pass overwrote the previous, so with several transactions the last one in the array won and it can belong to a different PSP. It also wrote the transaction's `Type`, `Preauthorization` or `Capture`, into the payment method code, which is not a payment method at all. The order level `PaymentMethod` is final after routing has run, so that is what gets stored, falling back to the first transaction that names a method and writing no code at all when the order names none
- The order management `GetOrder` response carries that order level `PaymentMethod`, and `AdminOrder` had no setter for it, so the mapper dropped it before anything could read it. It is mapped now

### Changed

- The invoice, the credit memo and the shipment print the payment method, the Qliro order id and the Qliro reference. That template printed a hardcoded `Identification Number: 123` and nothing else, on every Qliro order of every merchant, which is the one document the customer keeps. Magento draws this block as plain lines rather than as the table the order view uses, so it is written that way, and a value the order does not carry is left out instead of printing an empty label
- The admin and the customer order view show `PaymentMethod.PaymentMethodName` instead of `PaymentMethod.PaymentTypeCode`, falling back to the code when no name was stored. The admin keeps the code in its own row for support, and only when it differs from the name. The printed documents get the same name, see the entry above. The name is the product, which is what the Ironman rollout renames: the six `QLIROPAYLATER_*` codes from the ticket arrive there. The type code is the instrument behind it, so it reads `INVOICE` for every pay later product, old and new alike, and on live orders it can be `MASTERCARD` or a bare number such as `704`. Neither field is a human readable label and Qliro sends none, so the identifier is what the order shows. A table of merchant facing wording was written and then dropped on the product team's call: the display names change monthly, `Qliro get now, pay in July` being their example, there is no way to fetch them today, and wording frozen into a release would be wrong within weeks
- Every value the order view prints is escaped on output. The method rows were printed raw, and so were the Qliro order id and the Qliro reference, in both the admin and the frontend template. All of them come from the payment's additional information, which is filled from what Qliro sends, so leaving half of them raw only made it look deliberate. The warning text is escaped too, though that branch cannot currently render
- The order view reads the additional-information keys through the `Config` constants the writer uses, instead of repeating the literals

### Added

- The labels the order view and the printed documents use are in `i18n/en_US.csv`, so a store in another language has something to translate. `Qliro Order Id` and `Qliro Reference` were never there either
- A browser end to end suite, `Test/E2e`, run with Playwright against a local Magento with the module installed. It seeds orders through the module's own placement path, taking the payment method and the fee line shape from those same contract fixtures, with no merchant API in the picture, so it needs no credentials and no test merchant, then checks what a merchant and a customer see: the method name and the code row on the admin order view, the fallback to the code on an order stored without a name, every fee line in the order totals and in the invoice, and the name on the guest order view, and the payment block Magento prints on the invoice. Reverting either fix in this release turns four of the eight red. It covers the store side only, the checkout iframe and everything that talks to Qliro still needs a test merchant
- The `GetOrder` contract fixtures PIS pins from the Qliro sandbox are copied into `Test/Fixtures/qliro`, and the module is tested against them: the payment method of a card order, of an invoice order with a fee line, of an Ironman pay later order and of a `QLIRO_INVOICE` order, the fee line itself, the order level method of an order management response, and that a field the module has no setter for is dropped rather than fatal. Written payloads prove what we imagined, these prove what Qliro sends
- Unit tests pinning that a payment method code passes through unchanged, for the six Ironman codes and for a legacy one, and that the name is returned as a string whatever the payload carried. The Ironman rollout rests on these needing no code change in the module, so it is now a test rather than an assertion

## [1.7.27] - 2026-09-08

### Fixed

- The shipping line and the invoice fee line of a capture state their VAT rate. `ShippingFeeHandler` and `InvoiceFeeHandler` set the two price fields and never called `setVatRate()`, so both lines left with the `Item` default of 0 while the product and discount lines in the same payload carried a rate. Qliro's invoice then stated no VAT on the shipping and the fee, and a finance user reconciling a capture against the Magento order found VAT missing on exactly those two rows. The capture payload now describes its own lines: the rate is derived from the amounts the line carries, taken before they are rounded for sending, and a line that genuinely carries no VAT still states 0. Reading it off the rounded figures instead would state a rate no jurisdiction charges: a shipping price of 4.79 taxed at 25 percent is 5.9875, goes out as 5.99, and 5.99 over 4.79 reads back as 25.05. The invoice a finance user reads still will not show that rate, which review confirmed on the payments side: nothing there reads `VatRate` from a capture, the V2 endpoint accepts the field but its mapper drops it before any validation or storage, and the invoice derives VAT from reservation-time data, with the invoicing adapter sent a null rate by design. The same review found why the rate disappears from the stored item after a capture, which is the payments side rebuilding the item without copying the stored rate and then writing it back. The missing VAT report is therefore a reservation-time fix, tracked on its own, and this release is not being claimed as the fix for it
- The invoice fee line rounds both of its amounts to two decimals. It sent `PricePerItemIncVat` and `PricePerItemExVat` exactly as they were stored on the payment, and the Qliro API refuses more than two decimal places with `SYSTEM_ERROR`, "Input must have no more than two decimal places", which is what took the checkout down in GitHub issue #122. The fee comes from Qliro's own checkout response so in practice it is öre exact already, and the rounding is what keeps it that way

### Changed

- The invoice fee line states the rate Qliro reserved the fee with when it has one, and the rate its amounts imply otherwise. The fee is Qliro's own line, taken from the checkout response and kept on the payment, so its own rate is the one the reservation holds; an order stored before the fee carried a rate has none and the amounts are all there is. A reserved rate of 0 counts as a rate and is sent as it stands, which is why the fallback asks whether the fee carries the field at all rather than whether the rate is above zero: the two differ exactly on a reservation that says 0 while its own amounts imply a rate
- Deriving a line's VAT rate from the two amounts it carries lives in one place, `Model/QliroOrder/LineVatRate.php`, shared by the two handlers above and by `DiscountAmountResolver`, which held the same expression. The rate itself is capped at two decimals there, for the same reason the amounts are. The epsilon below which an amount is nothing at all lives there too: `DiscountAmountResolver::EPSILON` keeps the name the handlers call it by and takes its value from `LineVatRate`, so the two cannot drift apart
- The amounts on both lines are unchanged, apart from the rounding above, so a capture still matches the reservation it was given. `VatRate` describes the amounts rather than setting them, and Qliro's `INVALID_ITEM` refusal is about changed SKUs, prices and quantities, which is why this needs none of the stamping the discount VAT change had to add

## [1.7.26] - 2026-09-03

### Fixed

- The address the store presets to rate shipping no longer survives on the quote. With Preset Shipping Address enabled and no address from Qliro yet, the quote shipping address is filled from Store Information so a carrier has something to rate. The cleanup that was supposed to drop it afterwards, `clearInstance()`, clears no data on a quote address: `_clearData()` is an empty stub on `Magento\Framework\Model\AbstractModel` and the model does not override it, so the `save()` after it only wrote the placeholder again. What the buyer's own address did not overwrite then stayed on the order, and a guest order shipped with the store name printed on its company line. The placeholder is now put back to the values the quote held before it as soon as the rates are collected
- The company and the telephone are no longer part of that placeholder at all. No carrier rates on either, and both are read elsewhere as the buyer's own: the company decides the juridical type sent to Qliro, so a private buyer could be announced as a company, and the phone is sent as the customer's mobile number. Only the street, city, postcode, region and country a rate needs are preset
- What decides whether the placeholder is applied is an empty postcode on the quote, not the customer group. That is every guest, which is why the merchant saw it as a customer group difference, and it is also a logged-in customer with no default shipping address, so an account can be affected as well. A customer whose own address is on the quote is untouched and keeps its company

### Changed

- The preset address is applied and taken back in `ShippingMethodsBuilder`, the one place that rates, instead of once at Qliro order creation. A request rates more than once: `Management\Quote::getLinkFromQuote()` builds the update hash right after creating the order, and `Quote\Address::collectShippingRates()` drops the rates it finds before collecting, so a placeholder that only existed for the create call left every later rating with an empty address, no methods to send and a `REASON_POSTAL_CODE` decline on an update the buyer never asked for. Every rating gets the placeholder now, none of them leaves it behind, and the restore sits in a `finally` so a carrier that throws cannot strand the store's address on the quote either. `CreateRequestBuilder` no longer takes `Magento\Store\Model\Information`, which is a constructor signature change for anything extending it

### Added

- Unit tests for `ShippingMethodsBuilder::create()`, pinning that the carriers are rated on the preset address, that a second rating gets it too, that the quote gets its own values back afterwards, that the store name and phone never reach the address, and that an address with a postcode of its own is rated as it stands. Unit tests for `CreateRequestBuilder::create()`, pinning that it writes nothing to the shipping address beyond the country the Qliro order was created for. Unit tests for `CustomerBuilder`, pinning the juridical type a buyer with and without a company is sent as

## [1.7.23] - 2026-09-02

### Added

- The success page leaves the order on the checkout session the way Magento's own checkout does: `last_order_id`, `last_real_order_id`, `last_quote_id`, `last_success_quote_id` and `last_order_status`, with the meaning `Magento\Checkout\Model\Type\Onepage::saveOrder()` gives them. Analytics extensions identify the order through `getLastRealOrderId()`, and on an order the buyer's own browser placed those keys were already there, `Magento\Quote\Model\QuoteManagement::placeOrder()` sets the same five. The gap is the other flow: when the `checkoutStatus` callback places the order while the buyer is still at Qliro, the keys were written in the callback's request, which is not the buyer's session, and the buyer came back to a success page that could not name its own order. The keys are written where the module already stores its success data, `Model/Success/Session.php`, which runs in the browser for both flows
- The `checkout_onepage_controller_success_action` event carries the order object next to `order_ids`, matching what core's success page dispatches. An extension reading `$observer->getEvent()->getOrder()` got null. The order is loaded from the id the success page owns rather than read back from the session, so the two can never describe different orders, and an order that cannot be loaded goes out as null rather than as core's empty order, which a listener would report as a purchase of zero. It still fires once per order, a reload of the success page does not repeat it
- A README section on tracking: the success page handle is `checkout_qliro_success`, with the layout snippet that maps a tracking block declared for `checkout_onepage_success` onto it, what the module now provides on that page, and the reason client side tracking undercounts on this checkout, an order can be placed by the `checkoutStatus` callback with no browser present. Merchants who need exact numbers are pointed at GA4 Measurement Protocol and offline conversion import

## [1.7.19] - 2026-08-31

### Fixed

- The discount line now carries the VAT of the discount in a store whose catalog prices exclude tax and whose tax is calculated after the discount, which is Magento's own default. `Magento/Tax/Model/Calculation/UnitBaseCalculator.php` hardcodes `discount_tax_compensation_amount` to 0 in that configuration and hands the discount over as an ex VAT figure, while the tax it charges does drop with the discount. The module read the missing compensation as "no VAT on this discount" and sent the same number on both price fields with `VatRate: 0`, so the Qliro order total stood above Magento's grand total by exactly the VAT of the discount, 2.50 on a 10.00 discount at 25 percent, and that is what the customer paid. The VAT now comes from the totals Magento already collected: the inc VAT subtotal and shipping are taxed before the discount and `tax_amount` is taxed after it, so their difference is the discount's VAT to the öre, also for a cart mixing several VAT rates and for a rule that discounts the shipping as well. Grossing the discount up with the cart's average rate was the alternative and it is only exact for a single rate cart
- Nothing changes in the three configurations that were already right: prices including tax with tax after the discount still takes the VAT part Magento states, and tax calculated before the discount still sends no VAT at all, because there the VAT does not move with the discount
- The shipping line of a capture carries the shipping VAT the checkout reserved. `ShippingFeeHandler` built it from `shipping_amount + shipping_tax_amount`, and `shipping_tax_amount` is the tax after the discount, while the checkout sends the shipping method at `shipping_incl_tax`, the tax before it. A rule that also discounts the shipping therefore left the capture short by the VAT the discount took off the shipping, and with the discount line now adding that VAT back it would have been subtracted twice. The line is built from `shipping_incl_tax`, falling back to the old sum on an order that has none

### Changed

- The inc and ex VAT amounts of the discount line, and the VAT rate that describes them, are resolved in one place, `Model/QliroOrder/DiscountAmountResolver.php`, for the checkout and for order management alike. It replaces the `getDiscountExclVat()` and `calculateVatRate()` copies that both `AppliedRulesHandler` classes carried
- A discount VAT larger than the cart's own VAT rates could produce is dropped rather than sent, and the store says so in `qliroone.log` with the amounts it was derived from. The difference the VAT is read out of describes the discount only while the lines and the shipping are the only things carrying tax, so another total collector taxing something the subtotals do not account for would push it either way, and the overcharging way is the one the customer feels. The ceiling is the highest rate among the order lines, with the rates the subtotals and the shipping imply added to it, so a store where Magento left no tax percent on the items still gets a ceiling rather than losing the VAT
- The discount VAT is added back only for an order whose reservation carries it. Qliro rejects a capture whose lines disagree with the reservation, `INVALID_ITEM`, and rejects it terminally, so an order reserved before this release would have become uncapturable rather than merely over-charged: its reservation holds the discount VAT free and its capture would have asked for 2.50 less on a 10.00 discount at 25 percent. The module now stamps `qliro_discount_carries_vat` on the payment when it places an order, and a capture without that stamp reproduces the line the reservation was built with. Orders open at upgrade time keep the over-charge they were reserved with, which is the only figure Qliro will accept for them, and they capture

## [1.7.18] - 2026-08-27

### Fixed

- Shipping methods were not loaded at all on a store view whose quote already carried the full address. The frontend skipped the address sync whenever the incoming address matched the quote, but an address equal to the quote does not mean the rates behind it were ever calculated: selecting the address is what triggers the rate request, so on such a store no request was made, `shippingRates()` stayed empty and no delivery methods appeared until the customer edited the address or reloaded the page. The skip now also requires the rates to exist. Reported on a Danish store view where the Swedish one worked
- `window.q1.lock()` no longer throws when the Qliro script has not initialised yet. It is created by Qliro's own script and nothing sequences that against the module's handlers, so `updateCart()` running during page initialisation raised "Cannot read properties of undefined (reading 'lock')". Because that happened inside a promise callback it abandoned everything after it in the same callback, including the address sync, so it could mask the defect above. Every use now goes through a guard, and a lock asked for too early is applied when the checkout announces itself rather than dropped
- Shipping methods still did not appear on the first attempt after 1.7.11, because the fix could not run. Qliro masks the address in the `updateCustomer` payload, so the store has nothing to store and the response carries no address. 1.7.10 made the frontend select an address only when there is one, and selecting an address is what triggers the Qliro order refresh that fetches the real address and pushes the shipping methods. With nothing to select, nothing was triggered and the refresh only happened on a page reload. The frontend now asks for that refresh directly when the store has no address yet
- The QliroOne iframe could stay locked for good. The frontend locks it while the store updates the quote and releases it when Qliro reports an order whose total matches, but the refresh above is asked for precisely when the store had nothing to apply, so there may be no quote change for Qliro to report and no order update to release the lock. A watchdog now releases it after ten seconds, and since `eager_checkout_refresh` defaults to off, locking is the default path rather than an edge case. It releases only a checkout that heard nothing at all: an order that did arrive and disagreed with the store keeps the iframe locked and says so, because unlocking there would let the customer pay a total the module already knows is wrong, and the mismatch message otherwise waits for the fourth one
- The mismatch counter and the total it compares against live at module scope instead of inside the order-update callback, and the callback is registered once. Each refresh used to get its own copy of both, so a later refresh compared Qliro's order against a total captured earlier and counted mismatches on a counter nothing else could reset, which is what raises the "totals don't match" message
- One quote update runs at a time, with one more after it if anything asked while it was in flight. `onCustomerInfoChanged` fires per masked-address payload and nothing on this side knows whether Qliro debounces it, so without the guard every payload took its own lock, its own round trip and its own watchdog, and they interleaved: an early response could set the expected total after a later one, and a watchdog could be armed for an update already superseded. The trailing run is what keeps the last state from being dropped
- A customer payload whose `address` arrives as a scalar no longer turns the log line that reports it into a 500. `array_keys()` raises a `TypeError`, which is an `Error` and escapes the surrounding `catch (\Exception)`

### Changed

- The `updateCustomer` log line now reports whether the quote ended up with a postcode and a country, and it is written on every call rather than only when nothing was applied. `CustomerConverter::convert()` returns true for a new email on its own, so a payload whose address was masked reported as applied while the quote still had nothing to rate shipping on, and the old line stayed silent in exactly that case. Field names only, never values, since the payload carries personal data

## [1.7.17] - 2026-08-26

### Fixed

- A capture is now sent once per order instead of once per enabled trigger. `capture_on_shipment` and `capture_on_invoice` are independent settings, and with both on one admin action fired both paths: the first `MarkItemsAsShipped` succeeded and took the money, the second was refused with `NO_ITEMS_LEFT_IN_RESERVATION`, and that refusal rolled the whole action back. The result was money captured at Qliro, no invoice in Magento, and an order that could never be closed, because the reservation was spent and every retry hit the same refusal. Qliro stamps a fresh `RequestId` per call, so it could not recognise the second submission as a repeat of the first. Reported by a merchant
- A capture Qliro reports as already shipped no longer fails the Magento document. The money moved, so the invoice must be allowed to complete rather than rolled back
- An accepted capture keeps its Qliro transaction id and its `OrderManagementStatus` row. Accepting one without them would have traded an unclosable order for an unrefundable one: `CaptureTransactionUpdater` looks the capture transaction up by that id to write `captured_amount`, and `CaptureRefundAllocator::getCaptures()` skips any capture that has none, so the invoice would record the capture under a txn_id of Magento's own making and the refund allocator would never see it. The id comes from the capture this module took in the same request, or from the transaction Qliro names in the refusal itself, and when neither is available the order says so in its status history instead of the miss surfacing later as a refund that does not work
- Order-management failures now say what Qliro actually answered. `Model/Api/Service.php` wraps every API failure in a `TerminalException`, so the branch in the API clients that formats Qliro's `ErrorCode` could never be reached and every refusal surfaced as "Request to Qliro One has failed", whether it was an already-shipped reservation, an order Qliro has never heard of, or a timeout
- A capture against a Qliro order id that Qliro does not know now names the id and says that retrying will not help, instead of the generic failure above. That is what a store sees for an order created against the other Qliro environment, test against production or the reverse

### Changed

- The admin help text for both capture triggers says to pick one, not both

## [1.7.15] - 2026-08-26

### Fixed

- The module now runs on Magento 2.4.9. Its console commands declared `execute()` without a return type, while 2.4.9 ships `symfony/console` 7 where the base method is declared `: int`. Magento loads every module's commands to build the CLI, so the incompatible declaration was a fatal error that took down all of `bin/magento`, and cron and `setup:upgrade` with it. Verified against real `magento/framework` 103.0.9: without this the module's own `Console/AbstractCommand.php` fatals on load, with it all eight commands load
- The QliroOne checkout no longer fails to load on PHP 8.5, which Magento 2.4.9 supports. `TypePoolHandler` indexed its handler pool with the value `TypeResolver` returns, which is `null` for an item it cannot resolve. PHP 8.5 deprecates a null array offset and developer mode raises that as an exception, so one unresolvable line ended the whole checkout with "Couldn't fetch the QliroOne order." on the storefront. Silent on 8.2 to 8.4, which is why it surfaced only on 2.4.9 stores

### Changed

- CI runs the unit suite on PHP 8.2, 8.3, 8.4 and 8.5, and the suite now fails on a deprecation. The checkout defect above was a deprecation on 8.5 only, so the single 8.4 job could not have caught it. The range is what the Magento releases inside `magento/framework: ^103.0` support: 2.4.7 and 2.4.8 still allow 8.2, only 2.4.9 dropped it

## [1.7.12] - 2026-08-21

### Fixed

- A callback that arrives without a Qliro order id no longer loads an unrelated customer's quote. `qliro_order_id` is an integer column, so `getByField()` turned an empty lookup value into `WHERE qliro_order_id = ''`, MySQL cast that to `0`, and the filter matched any active link that has no Qliro order yet, of which the country selector and a failed order creation both leave plenty. `ShippingMethod::get()` then wrote the incoming payload address into that stranger's quote, saved it, and answered Qliro with shipping methods priced from a foreign cart. Every lookup now rejects `null`, an empty string and a zero before the query is issued. Reported by a merchant
- Callback URLs handed to Qliro no longer carry a slash before the query string. Magento appends one after the action name, so the URL read `.../shippingMethods/?token=...`, setups that strip the slash answer with a redirect, and a client that does not resend the body on a redirect turns the callback into a POST with an empty body. That is how the callback above ended up with no order id in the first place
- `Repository::get()` filters on the `link_id` column. It passed `null` as the field name, so its active-links branch could not work at all
- Shipping methods stayed missing on a store view whose country is not the one the checkout was created with, Denmark in the report while Sweden worked. The country on the quote is written once, when the Qliro order is created, and nothing corrected it afterwards: `AddressConverter` filled an empty country but kept an existing one, and `CreateRequestBuilder` stamps a country onto both quote addresses before any address is known, so the guard was permanently closed. Postcode, city and street were updated as the buyer typed while the country stayed at its initial guess, Magento rated the carrier for Sweden on a Danish postcode and collected no rate at all. The country Qliro reports in the shipping methods callback now replaces a stored country that differs from it. Reported by a merchant
- The default country `ShippingMethod::update()` falls back to is resolved for the quote's store rather than the current one, and the store to website to default cascade it walked by hand is what `ScopeConfig` already does
- `CreateRequestBuilder` resolves its default country for the quote's store too. Hardening rather than a fix for the report above, the builder runs in a browser request where the current store is correct
- The callback token is cached per store. `UrlBuilder` is a singleton and the token is signed with the store's API credentials, so one token per process handed stores 2..n a token signed by the first store the recurring orders cron emulated, and `verifyToken()` rejected those pushes with a merchant id mismatch
- A lookup value that is not a positive integer is rejected on the `link_id`, `quote_id`, `qliro_order_id` and `order_id` columns. Rejecting the empty ones was not enough, MySQL reads `'abc'` as `0` just as it reads `''`, so a garbled id could still match a link that has no Qliro order yet
- Callback URLs build their query string themselves instead of going through the shared query params resolver. That resolver is a singleton and keeps what it is given, so the callback token was appended to other URLs generated in the same request
- A rejected link lookup names the value it rejected. The message said "empty" for anything unusable, which is what sent the investigation after the wrong cause once already

### Changed

- `qliro_order_id` on `qliroone_link` is nullable, and a data patch turns the zeroes already stored into null, so a comparison against an empty value can no longer match a link that has no Qliro order. The patch walks the table in batches of 5000, the zeroes are the abandoned checkouts and on a long lived shop they are most of the rows
- A callback with no `OrderId` in the payload is declined in the controller and logged as a missing order id. Qliro still receives `PostalCodeIsNotSupported`, the only reason the callback response defines, but the module log now names the real cause. The report above took a week to trace because the log named the postal code
- The callback URL logic lives in `Service\Callback\UrlBuilder` instead of being duplicated in the two create request builders

## [1.7.11] - 2026-08-19

### Fixed

- Shipping methods stayed missing until the checkout page was reloaded, for customers whose address Qliro already has on file. Qliro sends `Address: {"isMasked": true}` in the browser `updateCustomer` payload, so the quote cannot learn the address from it, and the unmasked address only arrives when the module fetches the order over the merchant API. `QliroOrder::get()` pushed the order update, which carries `AvailableShippingMethods`, before that fetch, so the update was always built from a quote with no address and Qliro received order items and nothing else. The address landed on the quote a moment later, which is why a reload showed the methods. The update is now pushed again when the fetched order actually changed the quote.

### Changed

- The converters report a change rather than the presence of a value, so a repeated payload no longer counts as an update. Without this the fix above would push an order update to Qliro on every checkout request

## [1.7.10] - 2026-08-18

### Fixed

- Shipping methods were missing on the first attempt for a new customer, and appeared after a reload or an address edit. One chain with two links:
  - `CustomerConverter` applied nothing at all, the address included, when `Customer.Email` was absent. Qliro's `onCustomerInfoChanged` delivers the address from the personal number lookup before the email is typed, so on the first event no postcode reached the quote, while `updateCustomer` still answered `OK`. Returning customers have the email from the first event, which is why this only reproduced for new ones. Email and address are now applied independently, and the address write no longer depends on the email.
  - The frontend then called Magento's `checkoutDataResolver.resolveShippingAddress()`, which resolves only from checkout local storage and the customer address book. Both are empty for a first time customer, so an empty address was selected. That assignment both estimated shipping on `postcode: null` and was the only trigger that rebuilds the Qliro order, so `AvailableShippingMethods` was rebuilt from an address-less quote and the checkout got `DeclineReason: POSTAL_CODE`. `updateCustomer` now returns the address it stored on the quote and the frontend selects that one instead.
- `updateCustomer` no longer answers `OK` after applying nothing. The converters report whether anything was written, and a payload that changed nothing is logged

### Added

- The shipping methods callback falls back to `Customer.Address` when the payload carries no `ShippingAddress`. Hardening rather than a fix for the report above, the callback is a server to server request that is not ordered against the browser call storing the address, so it should not depend on that address already being on the quote
- A decline from the shipping methods callback is logged with the postcode, country and number of collected rates, so an empty method list can be diagnosed from the module log alone

## [1.7.9] - 2026-08-16

### Fixed

- Order-management calls now target the Qliro order the order was placed against. `applyQliroOrderStatus()` re-loaded the link by Magento order id, which can return a stale/foreign row after a store DB reset/restore reuses an order id; `updatemerchantreference` was then sent to another merchant's Qliro order (`MERCHANT_MISMATCH` / `ORDER_NOT_FOUND`) and the placed order kept its temporary generated reference (e.g. `Z11kwQ` instead of `3000000020`). The callers now pass the link they already resolved by Qliro order id.
- A failed `updatemerchantreference` is now logged as a failure instead of "New merchant reference was assigned". `updateMerchantReference()` returns `null` on any API error, which the caller logged as success. The call stays fire-once (it runs inside a Qliro notification handler on every status callback, so it must not re-attempt or write to the order on each call), but the log now tells the truth so a stuck reference is visible.

## [1.7.8] - 2026-08-14

### Fixed

- Discount line VAT rate is now rounded to two decimals. A discount whose ex VAT amount does not land on whole öre produced a rate like `24.137931034483`, which the Qliro API rejects with `SYSTEM_ERROR`, "Input must have no more than two decimal places", so the order could neither be created nor updated and the checkout showed "Cannot fetch Qliro One order." (GitHub issue #122)

## [1.7.7] - 2026-08-06

### Fixed

- Order item-limit check now counts the number of order lines actually sent to Qliro (from `OrderItemsBuilder`) instead of summing item quantities over the visible quote items. A single product with a high quantity is one line and is no longer wrongly rejected, and bundle child lines are counted, so the check matches the real payload.

## [1.7.6] - 2026-06-25

### Fixed

- Fixed credit memo refunds failing on orders split across multiple captures (e.g. mixed physical and virtual products), where sending several `AddItemsToInvoice` additions at once caused the PSP to reject all but the first with a concurrent-reversal conflict
- Fixed captured amount being recorded for a capture even when its reversal was rejected by the PSP; refunded amounts are now stored only after the success callback
- Fixed the invoice fee being refunded too early on split-capture orders; the fee is now refunded only once the whole order is fully refunded, not when a single invoice is fully refunded while items remain
- Fixed product line VAT rate being sent as `0` to Qliro when the store tax rate could not be resolved from the default tax destination; the rate is now taken from the quote item's calculated tax percent

### Added

- Added per-capture captured-amount tracking on payment transactions, used as the basis for refund allocation
- Added sequential, callback-gated refund processing that sends one reversal at a time and waits for confirmation before sending the next
- Added refund allocation across capture transactions based on the amount left in each capture

### Changed

- Switched credit memo refunds to Qliro's `AddItemsToInvoice` endpoint (previously `returnitems`)
- Refund amounts are now spread across the correct Qliro captures when a credit memo exceeds a single capture
- Removed unused constructor dependencies in order management status handlers and the order management API client

### Removed

- Removed the legacy `returnitems`-based refund implementation, now superseded by `AddItemsToInvoice`

## [1.7.5] - 2026-05-13

### Fixed

- Fixed race conditions in Qliro callback handling for simultaneous `OnHold` and `Completed` statuses
- Prevented stale callbacks from overriding the final Magento order state
- Improved concurrent order creation handling by returning `Order creation pending` instead of failing requests
- Fixed deadlocks in `qliroone_log` table during concurrent callback processing
- Prevented HTTP 500 errors caused by logging failures during callback execution
- Improved recovery flow for outdated or invalid Qliro order links
- Enhanced Qliro order state synchronization and hash resolution logic
- Improved uniqueness handling for generated merchant reference hashes

### Added

- Added support for using Magento Increment ID as Qliro merchant reference
- Added refund handler for Qliro order management status updates
- Added modular hash resolvers for merchant reference generation

### Changed

- Refactored Qliro order management and hash resolution architecture
- Simplified link creation and state reload handling
- Improved code quality and reduced internal redundancy

## [1.7.4] - 2026-04-01

### Fixed
- Fixed incorrect version in `composer.json` from previous release
- Ensured proper versioning for Composer distribution

## [1.7.3] - 2026-03-31

### Fixed
- Missing shipping address/country id
- Credit memo error during order cancellation
- Missing SKU values in order items
- Module admin configs error during download

### Added
- Language support according to official documentation
- X-platform header in all qliro requests

## [1.7.2] - 2026-03-18

### Fixed
- Fixed the issue with the missing SKU values in order items

## [1.7.1] - 2026-03-03

### Fixed

- TypeError in validate callback when item metadata is null (`Item::setMetadata` expects array)

## [1.7.0] - 2026-02-06

### Fixed

- Fixed the issue with combining virtual products with non-virtual products in the same order
- Changed MerchantReference format sent to Qliro
- Capture full or partial shipments and/or invoices where order items are provided in the wrong sequence

### Added

- Support for PHP 8.4
- Limitation of items in the order to be not more than 200

## [1.6.9] - 2026-01-26

### Fixed

- Resolved an issue with order refunds caused by empty discount and fee items in the refund request
- Fixed an issue where duplicate orders could be created during checkout in multi-node Magento application setups
- Prevented order items from being modified after payment initiation
- Fixed the `400 ORDER_EXPIRED: Unable to update as too much time has passed after order creation time` error
- Resolved the `Not enough items for sale` error for quote items with a quantity of 1 in stock
- Fixed price calculation issues for Table Rates, Ingrid, and nShift shipping methods

### Removed

- Removed quote total recollection (`recalculateAndSaveQuote`) during validation requests to prevent deadlocks

### Added

- Improved logging

## [1.6.8] - 2026-01-05

### Fixed
- Issue with checkout not being loaded

## [1.6.7] - 2025-12-24

### Fixed
- Improved logging during comparing items

### Added
- VAT Rate to Qliro Order API
- Improved logging, ability to download logs from an admin panel

## [1.6.6] - 2025-10-31

### Fixed
- Prevented orders from being created with an empty payment method by improving handling of refused Qliro orders

## [1.6.5] - 2025-10-24

### Added
- Enhanced virtual product handling: improved configuration and logic so that checkouts containing only virtual products no longer require shipping, ensuring a smoother checkout experience and accurate payment method visibility.

### Fixed
- Improved order creation reliability: resolved an issue where some checkouts failed to create orders, ensuring consistent order generation and proper callback handling.
- Addressed Magento 2.4.8 compatibility issue: fixed a **City** field validation error introduced in the new version.
- Prevented unintended order cancellation when a user navigates back to the cart page during checkout, ensuring order status remains stable throughout the session.

### Security
- Updated dependencies and resolved security alerts flagged by Dependabot to maintain module integrity and compliance.


## [1.6.4] - 2025-08-29

### Added

- Added the possibility to combine native magento checkout with QliroOne as a payment option in it. New configuration "Show as payment method" introduced with related functionality.
- Added extra order validation checks to the Order Validation Callback. Introduced `SubmitQuoteValidator` to ensure more reliable quote handling during validation.
- Added logging for skipped shipping method ajax operations, providing detailed reasons for the skips.
- Wiki documentation added https://github.com/Qliro/Magento-2/wiki
- Added status history comments for refused orders to improve visibility.
- Added clearer explanations for Ingrid and nShift admin configuration to improve usability.

### Fixed

- Adjusted price calculations based on tax configuration. Updated `OrderSourceProvider` and `QuoteSourceProvider` to factor in store-specific tax configurations when calculating prices.
- Fixed address and email locking for logged-in users. Disable address locking for the logged-in users with preset address. Enable email locking for the logged-in users
- Fixed native magento `flatrate` shipping method price calculation with `per item` price type
- Fixed the authorization token expiration error
- Fixed the delayed (1h) order creation issue 

### Changed

- Simplify README by replacing detailed content with links to the Wiki. Streamlined documentation and added direct references for setup, configuration, customization, and troubleshooting, etc.
- Updated `QLIRO_POLL_VS_CHECKOUT_STATUS_TIMEOUT_FINAL` constant value from 3600 seconds to 180 seconds to modify final checkout status timeout duration which prevent delayed order creation in magento.
- Refactor security token classes and update type hints
- Increased callback authorization token expiration time from 4 to 3 years, according to EU law.
- Refined order cancellation flow for refused checkouts

## [1.6.3] - 2025-06-09

### Added

- Added 2.4.8 magneto version support

### Removed

- Remove dynamic log level configuration support which breaks `monolog/monolog` api 3 compatibility

## [1.6.2] - 2025-05-15

### Fixed

- Removed redundant `setFrequencyOption` methods and updated `setNextOrderDate` type hints.
- Corrected a typo in `post` method argument in `ApiServiceInterface`.
- Replaced `CommandList` with `CommandListInterface` in the DI configuration to align with Magento framework standards. This change ensures better compatibility and adherence to interface-driven programming practices
- Fixed recursion in `\Qliro\QliroOne\Model\Product\Type\OrderSourceProvider::getStoreId` and `\Qliro\QliroOne\Model\Product\Type\QuoteSourceProvider::getStoreId` methods

### Added

- Enforce length limits on shipping method attributes. Added logic to shorten display name, descriptions, and brand if they exceed predefined length limits. Introduced constants for maximum lengths and a function `shortenIfTooLong` to handle string truncation with a suffix. Updated relevant method signatures for clarity and consistency. 

## [1.6.1] - 2025-05-07

### Fixed

- Fix db_schema.xml file. Remove duplicated index definition and unnecessary 'length' attributes from specific columns

## [1.6.0] - 2025-05-07

### Added
- Added invoice refund functionality
- Start CNANGELOG

### Changed

- Changed texts for several warnings, notices, and exceptions to avoid misunderstanding during observing logs
- Added exception logging on empty checkout
- Increased Ajax token expiration time
- Added extra logging for expired callback tokens

### Fixed

- Fix the setup schema scripts, which were not fully initiated during the first module install, which led to incomplete module setup and broken checkout
- Fix shipping price collection for weight-based shipping methods (table rate)
- Fix nShift and ingrid tax issue for Magento Commerce versions on saving shipping price and shipping methods (`AJAX:UPDATE_SHIPPING_METHOD` && `AJAX:UPDATE_SHIPPING_PRICE` requests)
- Fix `qliroone:api:updateorder` CLI command compatibility with the latest magento versions
- Remove hardcoded values from `qliroone:api:test` CLI command
- Fix the order cancellation bug during unpredictable  system failures
