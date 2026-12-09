/**
 * Copyright © Qliro AB. All rights reserved.
 * See LICENSE.txt for license details.
 */

define([
        'jquery',
        'ko',
        'underscore',
        'Magento_Checkout/js/view/payment/default',
        'Magento_Checkout/js/model/quote',
        'Magento_Checkout/js/model/step-navigator',
        'Magento_Customer/js/customer-data',
        'Qliro_QliroOne/js/model/config',
        'Qliro_QliroOne/js/model/qliro',
        'mage/translate'
    ],
    function ($, ko, _, Component, quote, stepNavigator, customerData, config, qliro, $t) {
        'use strict';

        // Never equal to an email, so a widget whose order kept the old one counts as changed
        var EMAIL_NOT_APPLIED = '\u0000not applied';

        return Component.extend({
            defaults: {
                template: 'Qliro_QliroOne/payment/qliroone'
            },

            /** The node the snippet is mounted into, captured by afterRender. */
            iframeContainer: null,

            /** The OrderHtmlSnippet the backend returned, waiting for a container. */
            snippetHtml: null,

            iframeLoading: false,
            iframeMounted: false,

            /** A quote change arrived while the snippet was loading, so the order it builds is stale. */
            quoteChangedWhileLoading: false,

            /** The guest email the mounted snippet was fetched with. */
            snippetEmail: null,

            /** Counts snippet fetches, so only the latest one answers for the page. */
            snippetRequest: 0,

            /** A reload for a changed email took the widget off and has not mounted a new one yet. */
            emailReloadPending: false,

            /** @inheritdoc */
            initialize: function () {
                var self = this;

                this._super();

                // Declared whatever the mode, so the template never binds against undefined
                this.isIframeBusy = ko.observable(false);

                if (!this.isIframeMode()) {
                    return this;
                }

                // Covers the ways the method becomes selected that do not go through the radio
                // button: a restored selection, and a store where Qliro is the only method and
                // Magento selects it on its own.
                this.selectedMethodSubscription = quote.paymentMethod.subscribe(function (method) {
                    if (method && method.method === self.getCode()) {
                        self.loadSnippet();
                    } else if (self.iframeMounted || self.iframeLoading) {
                        // Covers a fetch still in flight: without this its response would mount a
                        // live widget into the panel of a method the buyer has already left.
                        self.teardownIframe();
                    }
                });

                if (this.isSelected()) {
                    this.loadSnippet();
                }

                // A physical cart is only payable once a delivery method is chosen, and Qliro is
                // sent that one method. Magento restores the last used payment method from local
                // storage while the page is still loading, so without this a returning buyer would
                // have a Qliro order created from a cart that has no delivery method yet.
                this.shippingMethodSubscription = quote.shippingMethod.subscribe(function () {
                    if (!self.isSelected()) {
                        return;
                    }

                    if (self.iframeMounted || self.isSnippetPending()) {
                        self.quoteChanged();
                    } else {
                        self.loadSnippet();
                    }
                });

                // The buyer can step back and edit the address after the iframe is mounted. The
                // standalone checkout watches this for the same reason.
                this.shippingAddressSubscription = quote.shippingAddress.subscribe(function () {
                    self.quoteChanged();
                });

                // Magento rewrites this section for reasons that are not a cart change, a reload of
                // invalidated section data among them, and each one would cost a quote update. The
                // section's own revision tells a real change from a rewrite of the same cart.
                this.cartRevision = (customerData.get('cart')() || {}).data_id;

                this.cartSubscription = customerData.get('cart').subscribe(function (cart) {
                    var revision = (cart || {}).data_id;

                    if (revision === self.cartRevision) {
                        return;
                    }

                    self.cartRevision = revision;
                    self.quoteChanged();
                });

                // Core keeps the guest email in a plain property, so it is checked when the guest is done
                // with it. A physical cart has the field on the shipping step, and shows the payment step
                // once the address and delivery are saved.
                this.paymentStep = _.find(stepNavigator.steps(), function (step) {
                    return step.code === 'payment';
                }) || null;

                if (this.paymentStep) {
                    this.paymentStep.isVisible.subscribe(function (visible) {
                        if (visible) {
                            self.reloadForChangedEmail(true);
                        }
                    });
                }

                $(document).off('qliro:paymentDeclined.qliroEmail').on('qliro:paymentDeclined.qliroEmail', function () {
                    self.reloadForChangedEmail();
                });

                // A virtual cart has the field next to the widget, leaving it is the moment to act on
                $(document).off('focusout.qliroEmail').on('focusout.qliroEmail', '#customer-email', function () {
                    setTimeout(function () {
                        if ($(self.iframeContainer).is(':visible')) {
                            self.reloadForChangedEmail();
                        }
                    }, 0);
                });

                return this;
            },

            /**
             * Send a quote change to Qliro, or hold it until the widget the pending fetch builds is
             * on the page.
             */
            quoteChanged: function () {
                if (!this.isSelected()) {
                    return;
                }

                if (this.iframeMounted) {
                    qliro.updateCart();
                } else if (this.isSnippetPending()) {
                    this.quoteChangedWhileLoading = true;
                }
            },

            /**
             * Qliro locks the buyer to the email its order was created with, so an email the guest
             * corrected needs a new widget, for which the backend creates a new order. A fetch on its way is redone
             * when it answers, see loadSnippet.
             *
             * @param {Boolean} [afterStepChange] the shipping step saves the quote after this fetch
             */
            reloadForChangedEmail: function (afterStepChange) {
                // A reload that failed left no widget, so the next check fetches one
                if (!this.iframeMounted) {
                    if (this.emailReloadPending && this.isSelected() && !this.isSnippetPending() &&
                        document.body.contains(this.iframeContainer)
                    ) {
                        this.loadSnippet();
                    }

                    return;
                }

                // A renderer the payment list has replaced keeps its subscriptions, not the widget
                if (!this.isEmailChanged() || !document.body.contains(this.iframeContainer) ||
                    qliro.isPaymentInProgress() || !this.isQuotePayable()
                ) {
                    return;
                }

                this.teardownIframe();
                this.emailReloadPending = true;
                this.loadSnippet();
                this.quoteChangedWhileLoading = !!afterStepChange;
            },

            /**
             * The guest email differs from the one the snippet was fetched with. A snippet fetched
             * without one left the email to the buyer in Qliro.
             *
             * @returns {Boolean}
             */
            isEmailChanged: function () {
                var email = String(quote.guestEmail || '').trim().toLowerCase(),
                    snippetEmail = String(this.snippetEmail || '').trim().toLowerCase();

                return this.isSelected() && !!email && !!snippetEmail && email !== snippetEmail;
            },

            /**
             * Fetched or on its way, and not on the page yet.
             *
             * @returns {Boolean}
             */
            isSnippetPending: function () {
                return !this.iframeMounted && (this.iframeLoading || !!this.snippetHtml);
            },

            /**
             * The method renders as an iframe in place, rather than sending the buyer to the
             * standalone Qliro checkout page.
             *
             * @returns {Boolean}
             */
            isIframeMode: function () {
                return qliro.isIframeMode();
            },

            /**
             * Qliro is the payment method currently selected.
             *
             * @returns {Boolean}
             */
            isSelected: function () {
                var method = quote.paymentMethod();

                return !!method && method.method === this.getCode();
            },

            /**
             * Whether the cart is far enough along to create a Qliro order from. A physical cart
             * needs the delivery method Qliro is going to be sent, and locked to.
             *
             * @returns {Boolean}
             */
            isQuotePayable: function () {
                return quote.isVirtual() || !!quote.shippingMethod();
            },

            /**
             * Captures the mount point. Bound through afterRender, so it arrives once, whether or
             * not the snippet is already here.
             *
             * @param {HTMLElement} element
             */
            setIframeContainer: function (element) {
                this.iframeContainer = element;
                this.renderSnippet();
            },

            /** @inheritdoc */
            selectPaymentMethod: function () {
                this._super();

                if (this.isIframeMode()) {
                    this.loadSnippet();
                }

                return true;
            },

            /**
             * Fetch the snippet on demand. The q1Ready handlers have to be in place before the
             * bootstrap script inside the snippet runs, so they are registered first.
             */
            loadSnippet: function () {
                var self = this,
                    request;

                if (this.iframeLoading || this.iframeMounted || !this.isQuotePayable()) {
                    return;
                }

                this.iframeLoading = true;
                this.quoteChangedWhileLoading = false;
                this.isIframeBusy(true);
                this.snippetEmail = quote.guestEmail || '';
                request = ++this.snippetRequest;
                qliro.registerCallbacks();

                $.ajax({
                    url: config.getSnippetUrl + '?token=' + encodeURIComponent(config.securityToken),
                    method: 'POST',
                    // Core stores a guest's email only with set-payment-information, sent alongside
                    data: {email: this.snippetEmail}
                }).always(function () {
                    if (request === self.snippetRequest) {
                        self.iframeLoading = false;
                        self.isIframeBusy(false);
                    }
                }).then(
                    function (data) {
                        // The buyer left Qliro while this was in flight, or a later fetch answers for
                        // the page. Tearing down cannot cancel the request, so the response is dropped
                        // here instead of mounting a live widget nobody asked for.
                        if (!self.isSelected() || request !== self.snippetRequest) {
                            return;
                        }

                        // The pending page for a paid order, the cart for one with nothing to pay for
                        if (data && data.redirect) {
                            window.location = data.redirect;

                            return;
                        }

                        // The guest corrected the email meanwhile, so this order is not the one to show.
                        // Never mounted, so none of its scripts run.
                        if (self.isEmailChanged() && self.isQuotePayable()) {
                            self.emailReloadPending = true;
                            self.loadSnippet();
                            // The step change behind the edit may have saved the quote after the fetch
                            self.quoteChangedWhileLoading = true;

                            return;
                        }

                        // The order kept its old email, so the next check still sees a change
                        if (data && data.emailApplied === false && self.snippetEmail) {
                            self.snippetEmail = EMAIL_NOT_APPLIED;
                        }

                        self.snippetHtml = (data && data.snippet) || '';
                        self.renderSnippet();
                    },
                    function (response) {
                        var data = response.responseJSON || {};

                        if (request !== self.snippetRequest) {
                            return;
                        }

                        // A fetch the email changed under is tried again at the next check
                        if (self.isEmailChanged()) {
                            self.emailReloadPending = true;
                        }

                        self.messageContainer.addErrorMessage({
                            message: data.error || $t('Qliro checkout could not be loaded. Please try again.')
                        });
                    }
                );
            },

            /**
             * Move the snippet into the page. A script node built by innerHTML never executes, so
             * each one is rebuilt as a real element.
             */
            renderSnippet: function () {
                var container = this.iframeContainer,
                    fragment,
                    nonce;

                if (this.iframeMounted || !container || !this.snippetHtml) {
                    return;
                }

                fragment = document.createElement('div');
                fragment.innerHTML = this.snippetHtml;
                nonce = this.getCspNonce();

                container.innerHTML = '';

                Array.prototype.slice.call(fragment.childNodes).forEach(function (node) {
                    var script;

                    if (node.nodeName !== 'SCRIPT') {
                        container.appendChild(node);

                        return;
                    }

                    script = document.createElement('script');

                    if (node.type) {
                        script.type = node.type;
                    }

                    // Magento's CSP blocks an inline script without the page nonce. A server
                    // rendered snippet is given one, a script built here is not.
                    if (nonce) {
                        script.setAttribute('nonce', nonce);
                        script.nonce = nonce;
                    }

                    if (node.src) {
                        script.src = node.src;
                    } else {
                        script.text = node.textContent;
                    }

                    container.appendChild(script);
                });

                // Set last: a throw above leaves the flag down, so the buyer can retry by
                // choosing the method again instead of facing an empty panel for good.
                this.iframeMounted = true;
                this.emailReloadPending = false;

                if (this.quoteChangedWhileLoading) {
                    this.quoteChangedWhileLoading = false;
                    qliro.updateCart();
                }
            },

            /**
             * The nonce the page is serving its own scripts with, or an empty string when the
             * store runs no CSP. The snippet then loads only if the store allows inline scripts.
             *
             * @returns {String}
             */
            getCspNonce: function () {
                var scripts = document.querySelectorAll('script'),
                    i;

                for (i = 0; i < scripts.length; i++) {
                    if (scripts[i].nonce) {
                        return scripts[i].nonce;
                    }
                }

                qliro.debug('No CSP nonce on the page, the snippet scripts may be blocked');

                return '';
            },

            /**
             * Drop the iframe when the buyer moves to another payment method, so a stale widget
             * cannot keep talking to a checkout that is no longer on screen.
             */
            teardownIframe: function () {
                if (this.iframeContainer) {
                    this.iframeContainer.innerHTML = '';
                }

                // A no-op rather than null: the bootstrap script may still be in flight, and
                // calling null throws where calling this does nothing.
                window.q1Ready = function () {};
                window.q1 = null;
                // A fetch still on its way belongs to the widget taken off
                this.snippetRequest++;
                this.isIframeBusy(false);

                // The handlers that were bound to that widget go with it, so the next one binds
                // its own instead of being left with none.
                qliro.forgetCheckout();

                this.iframeMounted = false;
                this.iframeLoading = false;
                this.quoteChangedWhileLoading = false;
                this.snippetHtml = null;
            },

            redirectToQliroCheckout: function () {
                this.selectPaymentMethod();
                setTimeout(function () {
                    window.location = config.checkoutUrl;
                }, 1000);
            }
        });
    }
);
