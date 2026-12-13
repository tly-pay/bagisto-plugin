/**
 * Embedded TLY Pay checkout on the Bagisto onepage checkout.
 *
 * The Widget script is preloaded when the page opens. Bagisto's Place Order answers with the payment
 * method's redirect URL (the package start route); this script intercepts that answer on the shared
 * axios instance, starts the Payment with the same route as JSON and opens the Widget on the page.
 * A paid close goes to the order confirmation, another close keeps the same Payment behind
 * "Continue payment", and a Widget that cannot load or open in time hands over to Hosted Checkout.
 */
(function (root) {
    'use strict';

    function create(window, document, config) {
        var timeoutMs = Number(config.timeoutMs);
        var paidStatuses = Array.isArray(config.paidStatuses) ? config.paidStatuses : [];
        var text = config.text || {};
        var widget = null;
        var pending = null;
        var openSeq = 0;

        function valid(candidate) {
            return !!candidate && candidate.contractVersion === 1
                && typeof candidate.open === 'function' && typeof candidate.close === 'function';
        }

        /** Loads the Widget once; a failed or timed-out attempt can be repeated. */
        function load() {
            if (widget) {
                return Promise.resolve(widget);
            }
            if (pending) {
                return pending.promise;
            }
            if (window.CryptoPay !== undefined) {
                return Promise.reject(new Error('Widget namespace is in use'));
            }
            var script = document.createElement('script');
            var attempt = { promise: null };
            attempt.promise = new Promise(function (resolve, reject) {
                var timer = window.setTimeout(function () {
                    if (pending === attempt) {
                        fail(new Error('Widget timeout'));
                    }
                }, timeoutMs);
                function fail(error) {
                    window.clearTimeout(timer);
                    script.remove();
                    pending = null;
                    delete window.CryptoPay;
                    reject(error);
                }
                script.src = config.widgetScript;
                script.async = true;
                script.referrerPolicy = 'no-referrer';
                script.onload = function () {
                    if (pending !== attempt) {
                        // A late execution after the deadline is never adopted.
                        if (!widget) {
                            delete window.CryptoPay;
                        }
                        return;
                    }
                    window.clearTimeout(timer);
                    if (!valid(window.CryptoPay)) {
                        fail(new Error('Widget contract is unavailable'));
                        return;
                    }
                    widget = window.CryptoPay;
                    pending = null;
                    resolve(widget);
                };
                script.onerror = function () {
                    if (pending === attempt) {
                        fail(new Error('Widget load failed'));
                    }
                };
            });
            pending = attempt;
            document.head.appendChild(script);
            return attempt.promise;
        }

        /** Opens one Payment and resolves with `{ paymentStatus }` on close; rejects when it cannot open in time. */
        function openWidget(paymentId, onMounted) {
            var seq = ++openSeq;
            return new Promise(function (resolve, reject) {
                var expired = false;
                var closed = false;
                var timer = window.setTimeout(function () {
                    expired = true;
                    if (seq === openSeq && widget) {
                        widget.close();
                    }
                    reject(new Error('Widget open timeout'));
                }, timeoutMs);
                function onClose(outcome) {
                    if (closed || expired) {
                        return;
                    }
                    closed = true;
                    window.clearTimeout(timer);
                    resolve({ paymentStatus: outcome && typeof outcome.paymentStatus === 'string' ? outcome.paymentStatus : null });
                }
                load().then(function (api) {
                    return api.open({ paymentId: paymentId, onClose: onClose });
                }).then(function () {
                    if (expired) {
                        if (seq === openSeq && widget) {
                            widget.close();
                        }
                        return;
                    }
                    window.clearTimeout(timer);
                    if (onMounted) {
                        onMounted();
                    }
                }, function (error) {
                    window.clearTimeout(timer);
                    if (!expired) {
                        reject(error);
                    }
                });
            });
        }

        function paid(paymentStatus) {
            return paidStatuses.indexOf(paymentStatus) !== -1;
        }

        function sameUrl(a, b) {
            try {
                var left = new URL(a, window.location.href);
                var right = new URL(b, window.location.href);
                return left.origin === right.origin && left.pathname.replace(/\/$/, '') === right.pathname.replace(/\/$/, '');
            } catch (error) {
                return false;
            }
        }

        var placed = null;

        function removePanel() {
            var panel = document.getElementById('tlypay-bg-checkout-panel');
            if (panel) {
                panel.remove();
            }
        }

        /** The notice after a non-paid close: the order is placed and the same Payment continues. */
        function showClosed(payment) {
            removePanel();
            var panel = document.createElement('div');
            panel.id = 'tlypay-bg-checkout-panel';
            panel.className = 'tlypay-bg-checkout-panel';
            panel.setAttribute('role', 'status');
            var message = document.createElement('p');
            message.textContent = text.closed || '';
            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'primary-button';
            button.textContent = text.continue || '';
            button.addEventListener('click', function () {
                removePanel();
                pay(payment);
            });
            var link = document.createElement('a');
            link.href = payment.hosted_url;
            link.textContent = text.hosted || '';
            panel.appendChild(message);
            panel.appendChild(button);
            panel.appendChild(link);
            document.body.appendChild(panel);
        }

        function present(payment, onMounted) {
            if (!payment.embedded) {
                window.location.assign(payment.hosted_url);
                return Promise.resolve();
            }
            return openWidget(payment.payment_id, onMounted).then(function (outcome) {
                if (paid(outcome.paymentStatus)) {
                    window.location.assign(payment.return_url);
                    return;
                }
                showClosed(payment);
            }, function () {
                window.location.assign(payment.hosted_url);
            });
        }

        /**
         * Starts the Payment of the placed order; a failure continues as a page navigation of the start route.
         * `url` is the start route as Bagisto returned it: Bagisto 2.5 adds the `buy_now` query of a Buy Now cart.
         */
        function begin(axios, url, onMounted) {
            var startUrl = typeof url === 'string' ? url : config.startUrl;
            return axios.post(startUrl, {}, { headers: { Accept: 'application/json' } }).then(function (response) {
                var payment = response && response.data;
                if (!payment || typeof payment.payment_id !== 'string' || typeof payment.hosted_url !== 'string'
                    || typeof payment.return_url !== 'string') {
                    throw new Error('Invalid start response');
                }
                placed = payment;
                return present(payment, onMounted);
            }).catch(function () {
                window.location.assign(startUrl);
            });
        }

        function open(paymentId) {
            return openWidget(paymentId);
        }

        function pay(payment) {
            return present(payment);
        }

        function start(axios, url) {
            return begin(axios, url);
        }

        // Bagisto owns the Place Order button. Cancel its navigation once the Widget mounts,
        // or when checkout leaves for the payment page. Its success handler can redirect to
        // order confirmation even without a payment method redirect.
        function interceptCheckout(axios, response, url) {
            return new Promise(function (resolve, reject) {
                begin(axios, url, resolve).then(resolve, reject);
            }).then(function () {
                var Cancellation = axios.CanceledError || Error;
                var cancelled = new Cancellation('Payment handled by checkout', response.config);
                cancelled.response = { data: {} };
                throw cancelled;
            });
        }

        function intercept(axios) {
            // The cart became an order: Place Order would submit an empty cart, so it reopens the same Payment.
            axios.interceptors.request.use(function (request) {
                if (placed && request && sameUrl(request.url, config.placeOrderUrl)) {
                    removePanel();
                    pay(placed);
                    var Cancellation = axios.CanceledError || Error;
                    var cancelled = new Cancellation('Payment handled by checkout', request);
                    cancelled.response = { data: {} };
                    throw cancelled;
                }
                return request;
            });
            axios.interceptors.response.use(function (response) {
                var data = response && response.data && response.data.data;
                if (response && response.config && sameUrl(response.config.url, config.placeOrderUrl)
                    && data && data.redirect && typeof data.redirect_url === 'string' && sameUrl(data.redirect_url, config.startUrl)) {
                    return interceptCheckout(axios, response, data.redirect_url);
                }
                return response;
            });
        }

        return { load: load, open: open, paid: paid, pay: pay, start: start, intercept: intercept, sameUrl: sameUrl };
    }

    root.TlyPayBagistoCheckout = create;

    var document = root.document;
    var element = document && document.getElementById('tlypay-bg-checkout-config');
    if (!element) {
        return;
    }
    var checkout = create(root, document, JSON.parse(element.textContent));
    checkout.load().catch(function () {
        // Preload only; placing the order retries and falls back to Hosted Checkout.
    });
    // Bagisto's app bundle is a module script, so window.axios exists once the document is parsed.
    function install() {
        if (root.axios && root.axios.interceptors) {
            checkout.intercept(root.axios);
        }
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', install);
    } else {
        install();
    }
}(typeof window === 'undefined' ? this : window));
