/**
 * Opens the TLY Pay consent page in a popup and returns the result to this tab.
 *
 * The Connect forms (the Settings tab and, until the Channel is connected, the page header) post into
 * a named window; when the browser blocks it, the form submits in this
 * tab (full-page fallback). The TLY Pay window is cross-origin and severs its opener, so the result
 * page of the admin (same origin as this tab) relays the result through BroadcastChannel and
 * localStorage, also for a return the admin no longer expects (an expired request). The same
 * Cross-Origin-Opener-Policy clears the window name on the way back and hides the popup state
 * (`popup.closed` turns true while it is still open), so this tab relies on neither and only waits
 * for the relayed result. Bagisto re-renders the admin content when its Vue app mounts, so every
 * listener is delegated from the document.
 */
(function () {
    'use strict';

    var element = document.getElementById('tlypay-bg-admin-config');
    if (!element) {
        return;
    }
    var config = JSON.parse(element.textContent);

    function sameOrigin(url) {
        try {
            return new URL(url, window.location.href).origin === window.location.origin;
        } catch (error) {
            return false;
        }
    }

    function handle(message) {
        if (!message || message.type !== config.messageType || typeof message.url !== 'string' || !sameOrigin(message.url)) {
            return;
        }
        window.location.assign(message.url);
    }

    if ('BroadcastChannel' in window) {
        new window.BroadcastChannel(config.channel).onmessage = function (event) { handle(event.data); };
    }
    window.addEventListener('storage', function (event) {
        if (event.key !== config.storageKey || !event.newValue) {
            return;
        }
        try {
            handle(JSON.parse(event.newValue));
        } catch (error) {
            // Ignore foreign storage values.
        }
    });

    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!form || (form.id !== 'tlypay-bg-connect-form' && form.id !== 'tlypay-bg-header-connect')) {
            return;
        }
        var popup = window.open('about:blank', config.windowName, config.features);
        if (!popup) {
            return;
        }
        form.target = config.windowName;
        form.querySelector('input[name="popup"]').value = '1';
        var status = document.getElementById('tlypay-bg-connect-status');
        if (status) {
            status.hidden = false;
        }
        popup.focus();
    });

    document.addEventListener('change', function (event) {
        var select = event.target;
        if (select && select.id === 'tlypay-bg-channel-select' && select.form) {
            select.form.submit();
        }
    });
}());
