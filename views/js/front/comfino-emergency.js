/*!
 * Copyright since 2007 PrestaShop SA and Contributors
 * PrestaShop is an International Registered Trademark & Property of PrestaShop SA
 *
 * @author    PrestaShop SA and Contributors <contact@prestashop.com>
 * @copyright Since 2007 PrestaShop SA and Contributors
 * @license   https://opensource.org/licenses/OSL-3.0 Open Software License (OSL 3.0)
 */

/*
 * ComfinoPay emergency mode.
 *
 * The ComfinoPay checkout script, its stylesheet and the payment window come from the ComfinoPay CDN. When the CDN cannot
 * be reached by the customer's browser (expired certificate, DNS, ad blocker, outage) or the payment window fails to
 * start, this local script keeps ComfinoPay selectable as a plain payment method: the tile is shown without the payment
 * window, a short note says that the offer is chosen on the ComfinoPay pages, and the order is sent with a flag that
 * makes the shop use the default financing offer. The failure reason goes with the order as well.
 *
 * It never throws into the page: every handler is wrapped, so a failure here cannot stop other payment methods.
 */
(function () {
    'use strict';

    const READY_CLASS = 'comfino-payment-method-item--ready';
    const FAILED_CLASS = 'comfino-payment-method-item--failed';
    const EMERGENCY_CLASS = 'comfino-sdk-emergency';
    const OPTION_CLASS = 'comfino-emergency-option';
    const STALL_TIMEOUT_MS = 10000;
    const FAILURE_REASONS = ['load', 'stall', 'init', 'config'];

    let config = null;
    let emergency = false;
    let ready = false;
    let observer = null;
    let buttonEnabledByUs = false;
    let failureReason = '';

    function safe(callback)
    {
        return function () {
            try {
                return callback.apply(this, arguments);
            } catch (error) {
                return undefined;
            }
        };
    }

    function getConfig()
    {
        if (config !== null) {
            return config;
        }

        const element = document.getElementById('comfino-emergency-config');

        if (!element) {
            return {};
        }

        try {
            const parsed = JSON.parse(element.textContent || '{}');

            config = parsed && typeof parsed === 'object' ? parsed : {};
        } catch (error) {
            config = {};
        }

        return config;
    }

    function isCheckout()
    {
        return getConfig().checkout === true || document.querySelector('script[data-comfino-checkout]') !== null;
    }

    function setInputs(name, value)
    {
        const inputs = document.querySelectorAll('input[name="' + name + '"]');

        for (let i = 0; i < inputs.length; i++) {
            inputs[i].value = value;
        }
    }

    function getComfinoOptions()
    {
        const options = [];
        const radios = document.querySelectorAll('input[data-module-name="comfino"]');

        for (let i = 0; i < radios.length; i++) {
            const option = radios[i].closest ? radios[i].closest('.payment-option') : null;

            if (option) {
                options.push(option);
            }
        }

        return options;
    }

    function swapLogos(toLocal)
    {
        const logoUrl = getConfig().logoUrl;

        if (typeof logoUrl !== 'string' || logoUrl === '') {
            return;
        }

        const images = [];
        const tagged = document.querySelectorAll('img[data-comfino-logo]');
        const options = getComfinoOptions();

        for (let i = 0; i < tagged.length; i++) {
            images.push(tagged[i]);
        }

        for (let j = 0; j < options.length; j++) {
            const optionImages = options[j].querySelectorAll('label img');

            for (let k = 0; k < optionImages.length; k++) {
                images.push(optionImages[k]);
            }
        }

        for (let n = 0; n < images.length; n++) {
            const image = images[n];

            if (toLocal) {
                /* Marks the image as the placeholder logo: with the local src it no longer matches the SDK's other
                   placeholder selectors, so an SDK that loads late would add a second logo instead of adopting it. */
                if (!image.hasAttribute('data-comfino-logo')) {
                    image.setAttribute('data-comfino-logo', '');
                }

                if (image.getAttribute('src') !== logoUrl) {
                    image.setAttribute('data-comfino-original-src', image.getAttribute('src') || '');
                    image.setAttribute('src', logoUrl);
                }
            } else if (image.getAttribute('src') === logoUrl && image.hasAttribute('data-comfino-original-src')) {
                image.setAttribute('src', image.getAttribute('data-comfino-original-src'));
                image.removeAttribute('data-comfino-original-src');
            }
        }
    }

    /* Applied on entry and again after a one-page checkout module re-renders the payment block. */
    function applyEmergency()
    {
        if (!emergency) {
            return;
        }

        if (document.body && !document.body.classList.contains(EMERGENCY_CLASS)) {
            document.body.classList.add(EMERGENCY_CLASS);
        }

        const options = getComfinoOptions();

        for (let i = 0; i < options.length; i++) {
            options[i].classList.add(OPTION_CLASS);
        }

        // A selection the customer cannot see is not sent.
        setInputs('comfino_loan_type', '');
        setInputs('comfino_loan_term', '');
        setInputs('comfino_sdk_unavailable', '1');
        setInputs('comfino_sdk_failure_reason', failureReason);
        swapLogos(true);

        const button = document.getElementById('comfino-go-to-payment');

        if (button && button.disabled) {
            button.disabled = false;
            buttonEnabledByUs = true;
        }
    }

    /* A reason sent by the payment window loader wins over the one this script guessed from what it saw. */
    function enterEmergency(reason, fromLoader)
    {
        if (ready || !isCheckout()) {
            return;
        }

        if (FAILURE_REASONS.indexOf(reason) !== -1 && (failureReason === '' || fromLoader)) {
            failureReason = reason;
        }

        if (emergency) {
            setInputs('comfino_sdk_failure_reason', failureReason);

            return;
        }

        emergency = true;

        applyEmergency();

        if (typeof MutationObserver === 'function' && document.body) {
            let scheduled = false;

            observer = new MutationObserver(safe(function () {
                if (scheduled) {
                    return;
                }

                scheduled = true;

                window.setTimeout(safe(function () {
                    scheduled = false;
                    applyEmergency();
                }), 50);
            }));

            observer.observe(document.body, { childList: true, subtree: true });
        }
    }

    function leaveEmergency()
    {
        if (ready) {
            return;
        }

        ready = true;

        if (!emergency) {
            return;
        }

        emergency = false;
        failureReason = '';

        if (observer) {
            observer.disconnect();
            observer = null;
        }

        if (document.body) {
            document.body.classList.remove(EMERGENCY_CLASS);
        }

        const options = document.querySelectorAll('.' + OPTION_CLASS);

        for (let i = 0; i < options.length; i++) {
            options[i].classList.remove(OPTION_CLASS);
        }

        setInputs('comfino_sdk_unavailable', '');
        setInputs('comfino_sdk_failure_reason', '');
        swapLogos(false);

        const button = document.getElementById('comfino-go-to-payment');

        if (button && buttonEnabledByUs) {
            button.disabled = true;
            buttonEnabledByUs = false;
        }
    }

    /* True once the CDN checkout script has run (newer bundles set the marker, older ones leave the SDK promise slot). */
    function checkoutScriptRan()
    {
        return window.__comfinoRegistrarLoaded === true ||
            Object.prototype.hasOwnProperty.call(window, '__comfinoSdkPromise') ||
            window.__comfinoPaywallBootstrapped === true;
    }

    function tileExists()
    {
        return document.querySelector('input[data-module-name="comfino"], .payment_module.comfino') !== null;
    }

    // Load failure of the CDN checkout script: error events of script elements do not bubble, but reach a capture listener.
    document.addEventListener('error', safe(function (event) {
        const target = event.target;

        if (target && target.tagName && target.tagName.toLowerCase() === 'script' &&
            target.hasAttribute('data-comfino-checkout')
        ) {
            enterEmergency('load', false);
        }
    }), true);

    document.addEventListener('comfino:sdk-failed', safe(function (event) {
        const reason = event && event.detail && typeof event.detail.reason === 'string' ? event.detail.reason : '';

        if (FAILURE_REASONS.indexOf(reason) !== -1) {
            enterEmergency(reason, true);
        } else {
            enterEmergency('load', false);
        }
    }));

    document.addEventListener('comfino:sdk-ready', safe(function () {
        leaveEmergency();
    }));

    function watchTileClasses()
    {
        if (typeof MutationObserver !== 'function' || !document.body) {
            return;
        }

        const classObserver = new MutationObserver(safe(function (mutations) {
            for (let i = 0; i < mutations.length; i++) {
                const element = mutations[i].target;

                if (!element.classList) {
                    continue;
                }

                if (element.classList.contains(READY_CLASS)) {
                    leaveEmergency();
                    classObserver.disconnect();

                    return;
                }

                if (element.classList.contains(FAILED_CLASS)) {
                    enterEmergency(checkoutScriptRan() ? 'init' : 'load', false);
                }
            }
        }));

        classObserver.observe(document.body, { attributes: true, attributeFilter: ['class'], subtree: true });
    }

    function start()
    {
        if (!isCheckout()) {
            return;
        }

        if (document.querySelector('.' + READY_CLASS)) {
            ready = true;

            return;
        }

        watchTileClasses();

        // The CDN file hangs or never ran, or the payment window never became ready.
        window.setTimeout(safe(function () {
            if (!ready && tileExists() && !document.querySelector('.' + READY_CLASS)) {
                enterEmergency(checkoutScriptRan() ? 'stall' : 'load', false);
            }
        }), STALL_TIMEOUT_MS);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', safe(start));
    } else {
        safe(start)();
    }
}());
