/**
 * Copyright © OXID eSales AG. All rights reserved.
 * See LICENSE file for license details.
 *
 * Consent management for Amazon Pay.
 *
 * oscAmazonPayWhenReady(fn): every Amazon Pay snippet of the module runs through this queue. fn runs as soon as
 * checkout.js is loaded (window.amazon.Pay exists) - immediately if it already is, or later, e.g. when the customer
 * consents on the same page. Each call runs in its own try/catch, so an error does not stop the other scripts of
 * the page.
 *
 * oscAmazonPayLoad(): loads checkout.js. Called by the loader script the module prints with the attributes of the
 * module setting amazonPayCmpScriptAttributes, once the consent management platform releases it. Can also be
 * called from a CMP callback or a tag manager.
 */
(function (window, document) {
    'use strict';

    if (window.oscAmazonPayWhenReady) {
        return;
    }

    var checkoutJsUrl = 'https://static-eu.payments-amazon.com/checkout.js';
    var queue = [];
    var timer = null;
    var loading = false;

    function isReady() {
        return !!(window.amazon && window.amazon.Pay);
    }

    function run(fn) {
        try {
            fn();
        } catch (e) {
            if (window.console && window.console.error) {
                window.console.error('Amazon Pay:', e);
            }
        }
    }

    function flush() {
        if (!isReady()) {
            return;
        }
        if (timer) {
            window.clearInterval(timer);
            timer = null;
        }
        var pending = queue;
        queue = [];
        for (var i = 0; i < pending.length; i++) {
            run(pending[i]);
        }
    }

    window.oscAmazonPayWhenReady = function (fn) {
        if (isReady()) {
            run(fn);
            return;
        }
        queue.push(fn);
        // checkout.js may be blocked by a consent management platform and be released later, by our loader or
        // by the platform itself (automatic blocking), so do not rely on a load event only
        if (!timer) {
            timer = window.setInterval(flush, 250);
        }
    };

    window.oscAmazonPayLoad = function () {
        if (isReady()) {
            flush();
            return;
        }
        if (loading) {
            return;
        }
        loading = true;
        var script = document.createElement('script');
        script.src = checkoutJsUrl;
        script.async = true;
        script.onload = flush;
        script.onerror = function () {
            loading = false;
        };
        (document.head || document.body || document.documentElement).appendChild(script);
    };
})(window, document);
