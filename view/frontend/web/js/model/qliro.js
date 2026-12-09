/**
 * Copyright © Qliro AB. All rights reserved.
 * See LICENSE.txt for license details.
 */

// @codingStandardsIgnoreFile
// phpcs:ignoreFile

define([
    'jquery',
    'Qliro_QliroOne/js/model/config',
    'Magento_Checkout/js/model/quote',
    'Magento_Customer/js/customer-data',
    'mage/translate',
    'Magento_Checkout/js/checkout-data',
    'Magento_Checkout/js/model/address-converter',
    'Magento_Checkout/js/action/select-shipping-address',
    'Magento_Checkout/js/action/get-payment-information',
    'Magento_Checkout/js/model/shipping-service',
    'Magento_Checkout/js/action/select-shipping-method'
], function(
    $,
    config,
    quote,
    customerData,
    __,
    checkoutData,
    addressConverter,
    selectShippingAddress,
    getPaymentInformationAction,
    shippingService,
    selectShippingMethodAction
) {
    function sendUpdateQuote() {
        return (
            $.ajax({
                url: config.updateQuoteUrl + '?quote_id=' + quote.getQuoteId() + '&token=' + config.securityToken,
                method: 'POST'
            })
        )
    }

    function sendAjaxAsJson(url, data) {
        qliroDebug('Calling sendAjaxAsJson', data);
        return $.ajax({
            url: url + '?token=' + config.securityToken,
            method: 'POST',
            data: JSON.stringify(data),
            processData: false,
            contentType: 'application/json'
        });
    }

    // No timeout: the store keeps running a request the browser gave up on, and the next one would race it
    var quoteUpdates = $.when();

    // One at a time, so the store saves the buyer's choices in the order they were made (PLIN-461)
    function enqueue(send) {
        var sent = quoteUpdates.then(function() {
            return send();
        });

        // A failed update must not hold back the ones behind it
        quoteUpdates = sent.then(null, function() {
            return $.when();
        });

        return sent;
    }

    function sendQueuedUpdate(url, data) {
        // Copied now, so a payload the widget changes later is still sent as it was at the event
        var payload = data === undefined ? data : JSON.parse(JSON.stringify(data));

        return enqueue(function() {
            return sendAjaxAsJson(url, payload);
        });
    }

    function showErrorMessage(message) {
        qliroDebug('Calling showErrorMessage', message);
        customerData.set('messages', {
            messages: [{
                type: 'error',
                text: message
            }]
        });
    }

    function isIframeMode() {
        return config.paymentMethodRenderMode === 'iframe';
    }

    function qliroDebug(caption, data) {
        if (config.isDebug) {
            console.log(caption, data);
        }
    }

    function qliroSuccessDebug(caption, data) {
        qliroDebug('Success: ' + caption, data);
    }

    function updateTotals() {
        getPaymentInformationAction();
    }

    function rateCode(rate) {
        return rate.carrier_code + '_' + rate.method_code;
    }

    // The method the store last answered the quote is on, undefined until it has answered
    var quoteShippingMethod;

    /**
     * Select the rate the quote is on, so the summary names the delivery the buyer chose in Qliro
     * and not the one rated first
     *
     * Applied again whenever the rates change: the answer can arrive before the rates for the
     * buyer's address do, and the core resolver then falls back to the method the page was
     * rendered with. A quote on no method, or on one the rates do not offer, clears the selection,
     * so the summary does not name a delivery the quote no longer has.
     */
    function applyQuoteShippingMethod() {
        if (quoteShippingMethod === undefined || isIframeMode()) {
            return;
        }

        var current = quote.shippingMethod();

        if (current && rateCode(current) === quoteShippingMethod) {
            return;
        }

        var rate = shippingService.getShippingRates()().find(function(candidate) {
            return rateCode(candidate) === quoteShippingMethod;
        });

        if (rate || current) {
            selectShippingMethodAction(rate || null);
        }
    }

    function syncShippingMethod(code) {
        quoteShippingMethod = code || '';
        applyQuoteShippingMethod();
    }

    // Before the core resolver, which keeps a selected method the new rates still offer
    shippingService.getShippingRates().subscribe(applyQuoteShippingMethod);

    function joinStreet(street) {
        return Array.isArray(street) ? street.join(', ') : (street || '');
    }

    function isSameAsQuoteAddress(addressData) {
        var current = quote.shippingAddress();

        return !!current &&
            current.postcode === addressData.postcode &&
            current.city === addressData.city &&
            current.countryId === addressData.country_id &&
            joinStreet(current.street) === joinStreet(addressData.street);
    }

    /**
     * Put the address Magento stored for the quote into the client side quote.
     *
     * This checkout has no address form, so nothing else ever fills the client side
     * address. Without this the shipping rate estimation runs on an empty address and
     * returns no shipping methods on the first attempt.
     */
    /**
     * Whether Magento has actually produced shipping rates for the current address.
     *
     * An address equal to the quote's does NOT mean the rates behind it were ever calculated:
     * the quote can already carry the full address, written when the Qliro order was created,
     * while shippingRates() is still empty and no rate request has been made. Selecting the
     * address is what triggers that request, so equality alone is not enough to skip it.
     */
    function hasShippingRates() {
        var rates = shippingService.getShippingRates();

        return !!rates && rates().length > 0;
    }

    /**
     * Give the native checkout the buyer's email, which only its own email form would fill
     *
     * `quote.guestEmail` is seeded once, at page render, from the quote's `customer_email`, and a
     * Qliro checkout learns the email long after that and only on the server. Left empty, every
     * core call that carries it goes out with `email: null`: `set-payment-information`, which the
     * automatic selection of a single payment method triggers on each totals refresh, and
     * `place-order`. Magento answers both with `"email" is required` and the buyer sees a failed
     * checkout over a field they filled in minutes ago.
     */
    function syncGuestEmail(email) {
        // The native checkout owns it in the iframe mode, and the quote can still hold the one the
        // guest has since corrected, so it only fills a field that is still empty
        if (!email || quote.guestEmail === email || (isIframeMode() && quote.guestEmail)) {
            return;
        }

        quote.guestEmail = email;
        checkoutData.setValidatedEmailValue(email);
        qliroDebug('Guest email applied to the quote model');
    }

    function syncShippingAddress(addressData) {
        if (!addressData || !addressData.postcode) {
            qliroDebug('No address stored for the quote yet', addressData);

            return false;
        }

        // Skip only when the address matches AND the rates behind it exist. Skipping on equality
        // alone left a store whose quote was already complete with no rate request at all, so no
        // delivery methods appeared until the customer edited the address or reloaded the page.
        if (isSameAsQuoteAddress(addressData) && hasShippingRates()) {
            qliroDebug('Shipping address already in sync and rates are loaded', addressData);

            return true;
        }

        if (isSameAsQuoteAddress(addressData)) {
            qliroDebug('Address matches the quote but no rates yet, selecting it to trigger them', addressData);
        }

        checkoutData.setShippingAddressFromData(addressData);
        selectShippingAddress(addressConverter.formAddressDataToQuoteAddress(addressData));

        return true;
    }

    // The iframe is locked while the store updates the quote and released when Qliro reports an
    // order whose total matches ours. Both sides of that live at module scope on purpose:
    //
    // - The unlock CANNOT depend only on an order update arriving. refreshCart() is also called
    //   when the store had nothing to apply, so there may be no quote change for Qliro to report
    //   and no onOrderUpdated to release the lock. Without the watchdog below the customer is
    //   left with a permanently frozen checkout, and since eager_checkout_refresh defaults to
    //   off, locking is the default path rather than an edge case.
    // - There is ONE handler and it compares against the CURRENT expected total. Keeping the
    //   counter and the total inside the callback gave every refresh its own copy of both, so a
    //   second refresh compared Qliro's order against a total captured earlier and counted
    //   mismatches on a counter nobody else could reset.
    var unlockWatchdog = null;
    var expectedTotalPrice = null;
    // The total the last quote update answered with, undefined so the first one reloads the summary
    var answeredTotalPrice;
    var unmatchCount = 0;
    var watchPending = false;
    var lockDeferred = false;
    var sawMismatch = false;
    var refreshInFlight = false;
    var refreshQueued = false;
    // Bumped when a widget is taken off the page, so an answer meant for it is not applied to the next
    var checkoutGeneration = 0;

    // Between the widget's payment start and end, the order it pays must stay on the page
    var paymentInProgress = false;

    /**
     * window.q1 is created by Qliro's own script, loaded by the snippet on this page, and nothing
     * sequences that against our handlers: updateCart can run during page initialisation, before
     * it exists. Calling into it then threw "Cannot read properties of undefined (reading 'lock')",
     * and because that happened inside a promise callback it abandoned everything after it in the
     * same callback, including the address sync. So every use goes through here (PLIN-376).
     */
    function qliroCheckout() {
        return window.q1 && typeof window.q1.lock === 'function' ? window.q1 : null;
    }

    // Long enough that a normal order update wins the race, short enough that a customer does
    // not sit in front of a frozen checkout wondering.
    var UNLOCK_WATCHDOG_MS = 10000;

    function lockCheckout() {
        if (config.isEagerCheckoutRefresh) {
            qliroDebug('Skipping checkout lock.');

            return;
        }

        var checkout = qliroCheckout();

        if (!checkout) {
            // Nothing to lock yet, the iframe is not on the page, so there is no way for the
            // customer to pay against a stale total. Remembered rather than dropped, so the lock
            // is applied when the checkout announces itself instead of being lost silently.
            lockDeferred = true;
            qliroDebug('Qliro checkout not initialised yet, lock deferred');

            return;
        }

        lockDeferred = false;
        checkout.lock();
    }

    function unlockCheckout(reason) {
        clearTimeout(unlockWatchdog);
        unlockWatchdog = null;
        lockDeferred = false;

        if (config.isEagerCheckoutRefresh) {
            qliroDebug('Skipping checkout unlock.', reason);

            return;
        }

        var checkout = qliroCheckout();

        if (!checkout) {
            qliroDebug('Qliro checkout not initialised, nothing to unlock', reason);

            return;
        }

        qliroDebug('Unlocking checkout', reason);
        checkout.unlock();
    }

    function armUnlockWatchdog() {
        if (config.isEagerCheckoutRefresh) {
            return;
        }

        sawMismatch = false;
        clearTimeout(unlockWatchdog);
        unlockWatchdog = setTimeout(function() {
            unlockWatchdog = null;

            // The dangling lock this watchdog exists for is the refresh that produces no order
            // update at all. An order that did arrive and disagreed with the store is the opposite
            // case: unlocking on it would let the customer pay a total we already know is wrong,
            // and silently, since the message only shows on the fourth mismatch. So the iframe
            // stays locked and says why.
            if (sawMismatch) {
                giveUpOnMismatch();

                return;
            }

            unlockCheckout('no order update within ' + UNLOCK_WATCHDOG_MS + 'ms');
        }, UNLOCK_WATCHDOG_MS);
    }

    function handleOrderUpdate(order) {
        if (expectedTotalPrice === null) {
            return;
        }

        if (Math.abs(order.totalPrice - expectedTotalPrice) < 0.005) {
            unmatchCount = 0;
            sawMismatch = false;
            unlockCheckout('totals match');
        } else {
            sawMismatch = true;
            unmatchCount++;

            if (unmatchCount > 3) {
                unmatchCount = 0;
                showErrorMessage(__('Store and Qliro One totals don\'t match. Refresh the page.'));
            }
        }
    }

    // Only unlock() stops Qliro polling, so release and lock again: still frozen, no longer polling.
    // The next quote update subscribes afresh
    function giveUpOnMismatch() {
        clearTimeout(unlockWatchdog);
        unlockWatchdog = null;
        unmatchCount = 0;
        sawMismatch = false;
        expectedTotalPrice = null;
        qliroDebug('Order updates arrived and none matched, keeping the checkout locked');

        var checkout = qliroCheckout();

        if (checkout) {
            checkout.unlock();
            checkout.lock();
        }

        showErrorMessage(__('Store and Qliro One totals don\'t match. Refresh the page.'));
    }

    // Subscribing is what starts Qliro polling the order (lock() does not, unlock() stops it), so
    // this runs once per quote update and never on load with nothing pending
    function watchOrderUpdates() {
        var checkout = qliroCheckout();

        if (!checkout) {
            // Done from onCheckoutLoaded instead, which cannot run before the script exists.
            watchPending = true;
            qliroDebug('Qliro checkout not initialised yet, order updates not watched');

            return;
        }

        watchPending = false;

        if (config.isEagerCheckoutRefresh) {
            // This mode never unlocks, so Qliro releases the widget itself on the first order
            checkout.getOrderUpdates(function() {
                return true;
            });

            return;
        }

        checkout.onOrderUpdated(handleOrderUpdate);
    }

    /**
     * Run at most one quote update at a time, and one more after it if anything asked while it was
     * in flight.
     *
     * onCustomerInfoChanged fires per masked-address payload, and nothing here knows whether Qliro
     * debounces it. Without this guard every keystroke that reaches it would take its own lock, its
     * own round trip and its own watchdog, and they would interleave: an early response setting
     * expectedTotalPrice after a later one, a watchdog armed for an update that has already been
     * superseded. The trailing run is what keeps the last state from being dropped.
     */
    function refreshCart() {
        if (refreshInFlight) {
            refreshQueued = true;
            qliroDebug('Quote update already in flight, queued one to follow it');

            return;
        }

        var generation = checkoutGeneration;

        refreshInFlight = true;
        // Locked while it waits too, so the buyer cannot pay the total it is about to change. What the
        // previous refresh left behind could unlock it before this one is sent
        clearTimeout(unlockWatchdog);
        unlockWatchdog = null;
        expectedTotalPrice = null;
        lockCheckout();

        enqueue(sendUpdateQuote)
            .then(
                function(data) {
                    if (generation !== checkoutGeneration) {
                        settleRefresh();

                        return;
                    }

                    expectedTotalPrice = data && data.order ? data.order.totalPrice : null;
                    syncGuestEmail(data && data.email);

                    // The update can change the quote itself, from what Qliro reports, and the summary shows its totals
                    if (expectedTotalPrice !== answeredTotalPrice) {
                        answeredTotalPrice = expectedTotalPrice;
                        updateTotals();
                    }

                    watchOrderUpdates();
                    armUnlockWatchdog();
                    settleRefresh();
                },
                function(response, state, reason) {
                    var data = response.responseJSON || {};

                    if (generation !== checkoutGeneration) {
                        settleRefresh();

                        return;
                    }

                    // Nothing left to pay for, the cart shows the message
                    if (data.redirect) {
                        window.location = data.redirect;

                        return;
                    }

                    unlockCheckout('quote update failed');
                    showErrorMessage(data.error || reason);
                    settleRefresh();
                }
            );
    }

    function settleRefresh() {
        refreshInFlight = false;

        if (refreshQueued) {
            refreshQueued = false;
            refreshCart();
        }
    }

    var qliroModel = {
        updateCart: refreshCart,

        debug: qliroDebug,

        isIframeMode: isIframeMode,

        isPaymentInProgress: function() {
            return paymentInProgress;
        },

        onCheckoutLoaded: function() {
            qliroSuccessDebug('onCheckoutLoaded', window.q1);

            // Apply what had to wait for the script, re-arming the watchdog so it cannot dangle
            var deferred = lockDeferred || watchPending;

            if (lockDeferred) {
                lockCheckout();
            }

            if (watchPending) {
                watchOrderUpdates();
            }

            // An update still in flight arms it with its answer, so a slow one is not cut short
            if (deferred && !refreshInFlight) {
                armUnlockWatchdog();
            }
        },

        onCustomerInfoChanged: function(customer) {
            syncGuestEmail(customer && customer.email);

            sendQueuedUpdate(config.updateCustomerUrl, customer).then(
                function(data) {
                    qliroSuccessDebug('onCustomerInfoChanged', data);

                    // The native checkout owns the address in the iframe mode: it collected it,
                    // the carriers rated it and Qliro was handed it locked, so an address coming
                    // back from Qliro must not replace it.
                    if (!isIframeMode() && syncShippingAddress(data && data.address)) {
                        return;
                    }

                    // Qliro masks the address in this payload, so the store can only learn it
                    // by fetching the order, and selecting an address is what normally triggers
                    // that. With nothing to select the refresh has to be asked for directly.
                    refreshCart();
                },
                function(response) {
                    var data = response.responseJSON || {};
                    var error = data.error || __('Something went wrong while updating customer.');
                    showErrorMessage(error);
                }
            );
        },

        onPaymentDeclined: function(declineReason) {
            paymentInProgress = false;
            // The buyer pays again, so an email corrected during the attempt is applied now. The
            // fetch keeps the old order until the quote is unlocked, so it waits for the unlock.
            sendQueuedUpdate(config.unlockQuoteUrl, {quoteId: quote.getQuoteId()}).always(function() {
                $(document).trigger('qliro:paymentDeclined');
            });
            $(".opc-block-summary").show();
            $(".discount-code").show();
            qliroSuccessDebug('onPaymentDeclined', declineReason);
        },

        onPaymentMethodChanged: function(paymentMethod) {
            sendQueuedUpdate(config.updatePaymentMethodUrl, paymentMethod).then(
                function(data) {
                    qliroSuccessDebug('onPaymentMethodChanged', data);
                    updateTotals();
                },
                function(response) {
                    var data = response.responseJSON || {};
                    var error = data.error || __('Something went wrong while updating payment method.');
                    showErrorMessage(error);
                }
            );
        },

        onPaymentProcessStart: function() {
            paymentInProgress = true;
            $(".opc-block-summary").hide();
            $(".discount-code").hide();
            sendQueuedUpdate(config.lockQuoteUrl, {quoteId: quote.getQuoteId()}).then(
                function(data) {
                    qliroSuccessDebug('Quote is locked', data);
                },
                function(response) {
                    qliroDebug('Failed to lock quote', response);
                }
            );
            qliroSuccessDebug('onPaymentProcessStart', q1);
        },

        onPaymentProcessEnd: function() {
            paymentInProgress = false;
            $(".opc-block-summary").show();
            $(".discount-code").show();
            sendQueuedUpdate(config.unlockQuoteUrl, {quoteId: quote.getQuoteId()}).then(
                function(data) {
                    qliroSuccessDebug('Quote is unlocked', data);
                },
                function(response) {
                    qliroDebug('Failed to unlock quote', response);
                }
            );
            qliroSuccessDebug('onPaymentProcessEnd', q1);
        },

        onSessionExpired: function() {
            qliroSuccessDebug('onSessionExpired', q1);
            window.location.reload();
        },

        onShippingMethodChanged: function(shipping) {
            sendQueuedUpdate(config.updateShippingMethodUrl, shipping).then(
                function(data) {
                    qliroSuccessDebug('onShippingMethodChanged', data);
                    syncShippingMethod(data && data.shippingMethod);
                    updateTotals();
                },
                function(response) {
                    var data = response.responseJSON || {};
                    var error = data.error || __('Something went wrong while updating shipping method.');
                    showErrorMessage(error);
                }
            );
        },

        onShippingPriceChanged: function(newShippingPrice) {
            sendQueuedUpdate(config.updateShippingPriceUrl, {newShippingPrice: newShippingPrice}).then(
                function(data) {
                    qliroSuccessDebug('onShippingPriceChanged', data);

                    // Skipped means nothing was written, so the totals have not moved
                    if (!data || data.status !== 'SKIPPED') {
                        updateTotals();
                    }
                },
                function(response) {
                    var data = response.responseJSON || {};
                    var error = data.error || __('Something went wrong while updating shipping method options.');
                    showErrorMessage(error);
                }
            );
        }
    };

    /**
     * Hand the Qliro widget its handlers. The standalone checkout page and the iframe in the
     * native payment step register the same set, so it is registered in one place.
     */
    qliroModel.registerCallbacks = function() {
        window.q1Ready = function(q1) {
            q1.onCheckoutLoaded(qliroModel.onCheckoutLoaded);
            q1.onCustomerInfoChanged(qliroModel.onCustomerInfoChanged);
            q1.onPaymentDeclined(qliroModel.onPaymentDeclined);
            q1.onPaymentMethodChanged(qliroModel.onPaymentMethodChanged);
            q1.onPaymentProcess(qliroModel.onPaymentProcessStart, qliroModel.onPaymentProcessEnd);
            q1.onSessionExpired(qliroModel.onSessionExpired);
            q1.onShippingMethodChanged(qliroModel.onShippingMethodChanged);
            q1.onShippingPriceChanged(qliroModel.onShippingPriceChanged);
        };
    };

    /**
     * Forget the widget that has just been taken off the page. Its lock, its watch, the total it
     * was compared against and any quote update still answering for it belong to that instance.
     *
     * A quote update already in flight is left to settle on its own, only the one queued behind it
     * is dropped, because it was asked for by a widget that is no longer on the page.
     */
    qliroModel.forgetCheckout = function() {
        checkoutGeneration++;
        paymentInProgress = false;
        clearTimeout(unlockWatchdog);
        unlockWatchdog = null;
        watchPending = false;
        lockDeferred = false;
        expectedTotalPrice = null;
        unmatchCount = 0;
        sawMismatch = false;
        refreshQueued = false;
    };

    return qliroModel;
});

