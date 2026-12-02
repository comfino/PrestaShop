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
 * The ComfinoPay checkout and widget scripts, their stylesheet and the payment window come from the ComfinoPay CDN. When
 * the CDN cannot be reached by the shopper's browser (expired certificate, DNS, outage), this local script keeps
 * ComfinoPay selectable as a plain payment method: the tile is shown without the payment window, a short note says that
 * the offer is chosen on the ComfinoPay pages, and the order is sent with a flag that makes the shop use the default
 * financing offer. It also tells the shop, once per browser session, that the CDN failed, so ComfinoPay can be notified.
 *
 * It never throws into the page: every handler is wrapped, so a failure here cannot stop other payment methods.
 *
 * Settings come from <script type="application/json" id="comfino-emergency-config">:
 *   statusUrl      - shop endpoint receiving the failed/recovered reports
 *   sdkUnavailable - the shop already knows the CDN is failing: start in emergency mode, send no failure report
 *   logoUrl        - local copy of the ComfinoPay logo (checkout only)
 *   checkout       - true on the checkout page, false on the product page
 */
(function () {
    'use strict';

    const ASSET_CHECKOUT_SCRIPT = 1;
    const ASSET_WIDGET_SCRIPT = 2;
    const ASSET_SDK_CORE = 3;
    const ASSET_STYLESHEET = 4;

    const READY_CLASS = 'comfino-payment-method-item--ready';
    const FAILED_CLASS = 'comfino-payment-method-item--failed';
    const EMERGENCY_CLASS = 'comfino-sdk-emergency';
    const OPTION_CLASS = 'comfino-emergency-option';
    const STALL_TIMEOUT_MS = 10000;

    let config = null;
    let emergency = false;
    let ready = false;
    let observer = null;
    let buttonEnabledByUs = false;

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

    function sessionFlag(name, set)
    {
        try {
            if (set) {
                window.sessionStorage.setItem(name, '1');

                return true;
            }

            return window.sessionStorage.getItem(name) === '1';
        } catch (error) {
            return false;
        }
    }

    function sendStatus(state, asset)
    {
        const settings = getConfig();

        if (typeof settings.statusUrl !== 'string' || settings.statusUrl === '') {
            return;
        }

        const flag = 'comfino_sdk_status_' + state + (state === 'failed' ? '_' + asset : '');

        if (sessionFlag(flag, false)) {
            return;
        }

        sessionFlag(flag, true);

        const body = JSON.stringify({
            v: 1,
            state: state,
            asset: asset,
            online: typeof navigator.onLine === 'boolean' ? navigator.onLine : null,
            emergency: emergency
        });

        if (typeof window.fetch === 'function') {
            window.fetch(settings.statusUrl, {
                method: 'POST',
                credentials: 'same-origin',
                keepalive: true,
                headers: { 'Content-Type': 'application/json' },
                body: body
            }).catch(function () {});
        } else {
            const request = new XMLHttpRequest();

            request.open('POST', settings.statusUrl, true);
            request.setRequestHeader('Content-Type', 'application/json');
            request.send(body);
        }
    }

    function reportFailure(asset)
    {
        // The shop already knows: later sessions stay quiet until the flag expires or the CDN works again.
        if (getConfig().sdkUnavailable === true) {
            return;
        }

        sendStatus('failed', asset);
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

        // A selection the shopper cannot see is not sent.
        setInputs('comfino_loan_type', '');
        setInputs('comfino_loan_term', '');
        setInputs('comfino_sdk_unavailable', '1');
        swapLogos(true);

        const button = document.getElementById('comfino-go-to-payment');

        if (button && button.disabled) {
            button.disabled = false;
            buttonEnabledByUs = true;
        }
    }

    function enterEmergency(asset)
    {
        if (ready || !isCheckout()) {
            if (asset !== undefined) {
                reportFailure(asset);
            }

            return;
        }

        if (!emergency) {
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

        if (asset !== undefined) {
            reportFailure(asset);
        }
    }

    function leaveEmergency()
    {
        if (ready) {
            return;
        }

        ready = true;

        const wasKnownUnavailable = getConfig().sdkUnavailable === true;

        if (emergency) {
            emergency = false;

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
            swapLogos(false);

            const button = document.getElementById('comfino-go-to-payment');

            if (button && buttonEnabledByUs) {
                button.disabled = true;
                buttonEnabledByUs = false;
            }
        }

        if (wasKnownUnavailable) {
            sendStatus('recovered', ASSET_SDK_CORE);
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

    // Load failures of the CDN files: error events of script and link elements do not bubble, but reach a capture listener.
    document.addEventListener('error', safe(function (event) {
        const target = event.target;

        if (!target || !target.tagName) {
            return;
        }

        const tag = target.tagName.toLowerCase();

        if (tag === 'script') {
            if (target.hasAttribute('data-comfino-checkout')) {
                enterEmergency(ASSET_CHECKOUT_SCRIPT);
            } else if (
                target.hasAttribute('data-comfino-widget') ||
                /\/product\/v1\/comfino-prestashop-widget(\.min)?\.js/.test(target.getAttribute('src') || '')
            ) {
                reportFailure(ASSET_WIDGET_SCRIPT);
            }
        } else if (tag === 'link' && /comfino-item-gate/.test(target.getAttribute('href') || '')) {
            reportFailure(ASSET_STYLESHEET);
        }
    }), true);

    document.addEventListener('comfino:sdk-failed', safe(function () {
        enterEmergency(ASSET_SDK_CORE);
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
                    enterEmergency(checkoutScriptRan() ? ASSET_SDK_CORE : ASSET_CHECKOUT_SCRIPT);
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

        if (getConfig().sdkUnavailable === true) {
            enterEmergency();
        }

        watchTileClasses();

        // The CDN file hangs, or the payment window never became ready.
        window.setTimeout(safe(function () {
            if (!ready && tileExists() && !document.querySelector('.' + READY_CLASS)) {
                enterEmergency(checkoutScriptRan() ? ASSET_SDK_CORE : ASSET_CHECKOUT_SCRIPT);
            }
        }), STALL_TIMEOUT_MS);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', safe(start));
    } else {
        safe(start)();
    }
}());
