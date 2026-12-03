/**
 * Checkout appearance panel on Sales > TLY Pay > Settings.
 *
 * Every control is a real form field that saves without this script. The script keeps the panel live
 * before anything is saved: the preview, the note about selected coins the store does not accept, the
 * summary and helper lines of the text settings, and the Save button, which is enabled only while the
 * controls differ from the saved state.
 *
 * The frame shows the admin-only preview page of this site (the payment method card in the shop
 * theme): the script posts the checked marks and the coin names switch into it with the CSRF token of
 * the preview form, debounced. Until the frame shows that page, or when it cannot, the plain fallback
 * (title, icons and coin names) stays visible instead of an empty frame.
 *
 * Bagisto re-renders the admin content when its Vue app mounts, so nothing is kept from the first
 * lookup: every element is found again when it is needed and every listener is delegated from the
 * document.
 */
(function () {
    'use strict';

    var DEBOUNCE_MS = 300;
    var TIMEOUT_MS = 10000;
    var MAX_HEIGHT = 480;
    var PREFIX = 'tlypay-bg-appearance-';

    var element = document.getElementById('tlypay-bg-appearance-config');
    if (!element) {
        return;
    }
    var text = JSON.parse(element.textContent).text || {};
    var debounce;
    var deadline;

    function byId(name) {
        return document.getElementById(PREFIX + name);
    }

    function panel() {
        var form = document.getElementById('tlypay-bg-appearance-form');
        var frame = document.getElementById('tlypay-bg-preview-frame');
        var fallback = document.getElementById('tlypay-bg-preview-fallback');
        return form && frame && fallback ? { form: form, frame: frame, fallback: fallback } : null;
    }

    // The tiles are grouped by store acceptance; data-order is the order checkout shows the icons in.
    function boxes(form) {
        return Array.prototype.slice.call(form.querySelectorAll('input[name="checkout_icons[]"]')).sort(function (a, b) {
            return Number(a.getAttribute('data-order')) - Number(b.getAttribute('data-order'));
        });
    }

    function checked(form) {
        return boxes(form).filter(function (box) { return box.checked; });
    }

    function labels(items) {
        return items.map(function (box) { return box.getAttribute('data-label'); });
    }

    function set(target, value) {
        if (target) {
            target.textContent = value;
        }
    }

    function show(target, visible) {
        if (target) {
            target.hidden = !visible;
        }
    }

    // Joins a list the way the server does, with the joiners of this language.
    function list(items) {
        if (items.length < 3) {
            return items.join(text.betweenOnlyTwo);
        }
        return items.slice(0, -1).join(text.between) + text.betweenLastTwo + items[items.length - 1];
    }

    // The sentence under the title: the icons shown, or the coins the store accepts without any.
    function coinNames(form) {
        var shown = checked(form);
        var named = shown.length ? shown : boxes(form).filter(function (box) { return box.getAttribute('data-accepted') === '1'; });
        return String(text.coinNames).replace(':coins', function () { return list(labels(named)); });
    }

    function showFallback() {
        var current = panel();
        if (current) {
            current.frame.hidden = true;
            current.fallback.hidden = false;
        }
    }

    function renderFallback(current) {
        var names = byId('names');
        var icons = current.fallback.querySelector('.tlypay-bg-preview__icons');
        var sentence = current.fallback.querySelector('.tlypay-bg-preview__names');
        if (icons) {
            while (icons.firstChild) {
                icons.removeChild(icons.firstChild);
            }
            checked(current.form).forEach(function (box) {
                var tile = box.parentNode ? box.parentNode.querySelector('.tlypay-bg-coin__icon') : null;
                var image = document.createElement('img');
                image.src = tile ? tile.getAttribute('src') : '';
                image.alt = box.getAttribute('data-label');
                image.width = 24;
                image.height = 24;
                icons.appendChild(image);
            });
        }
        set(sentence, coinNames(current.form));
        show(sentence, !!names && names.checked);
    }

    // One note at most: selected coins the store does not accept, or no icon at all.
    function renderNotes(current) {
        var shown = checked(current.form);
        var off = labels(shown.filter(function (box) { return box.getAttribute('data-accepted') !== '1'; }));
        var warnText = byId('warn-text');
        if (warnText && off.length) {
            var parts = String(off.length === 1 ? text.noteOne : text.noteMany).split(':coins');
            var coins = document.createElement('b');
            coins.textContent = list(off);
            while (warnText.firstChild) {
                warnText.removeChild(warnText.firstChild);
            }
            warnText.appendChild(document.createTextNode(parts[0]));
            warnText.appendChild(coins);
            warnText.appendChild(document.createTextNode(parts.slice(1).join(':coins')));
        }
        show(byId('warn'), off.length > 0);
        show(byId('none'), shown.length === 0);
    }

    // The summary of the collapsed text settings and the switch helper line.
    function renderText(current) {
        var names = byId('names');
        if (names) {
            set(byId('values-names'), names.checked ? text.namesShown : text.namesHidden);
        }
        set(byId('names-example'), String(text.adds).replace(':text', function () { return coinNames(current.form); }));
    }

    // Save is offered only while the controls differ from the saved state the page was rendered with.
    // That state is read from data-saved: Bagisto's Vue app sets `checked` as a property when it
    // renders the content again, which leaves no default state to compare with.
    function unsaved(box) {
        return box.checked !== (box.getAttribute('data-saved') === '1');
    }

    function renderDirty(current) {
        var names = byId('names');
        var save = byId('save');
        var dirty = boxes(current.form).some(unsaved) || (!!names && unsaved(names));
        if (save) {
            save.disabled = !dirty;
        }
        set(byId('status'), dirty ? text.unsaved : '');
    }

    function render() {
        var current = panel();
        if (!current) {
            return;
        }
        renderFallback(current);
        renderNotes(current);
        renderText(current);
        renderDirty(current);
    }

    // The preview page carries #tlypay-bg-preview; a refusal, a sign-in page, a blocked frame or
    // another origin does not, or cannot be read, and keeps the fallback.
    function loaded(frame) {
        var current = panel();
        if (!current || current.frame !== frame) {
            return;
        }
        var marker = null;
        try {
            marker = frame.contentDocument ? frame.contentDocument.getElementById('tlypay-bg-preview') : null;
        } catch (error) {
            marker = null;
        }
        if (!marker) {
            // The empty document of a frame that was not asked for anything yet says nothing.
            if (frame.getAttribute('data-requested') !== null) {
                window.clearTimeout(deadline);
                showFallback();
            }
            return;
        }
        window.clearTimeout(deadline);
        // Show the frame before measuring: a hidden frame has no layout, so its card measures 0.
        frame.hidden = false;
        current.fallback.hidden = true;
        // The style height includes the frame's own border, which the card must not lose to a scrollbar.
        var border = Math.max(0, (frame.offsetHeight || 0) - (frame.clientHeight || 0));
        frame.style.height = Math.min(Math.ceil(marker.getBoundingClientRect().bottom) + border, MAX_HEIGHT) + 'px';
    }

    function load() {
        var current = panel();
        var post = document.getElementById('tlypay-bg-preview-form');
        if (!current || !post) {
            return;
        }
        var names = byId('names');
        var marks = checked(current.form).map(function (box) { return box.value; }).join(',');
        var shown = names && names.checked ? '1' : '0';
        var request = marks + '|' + shown;
        // A change that was undone needs no reload; a frame Bagisto rendered again has no request yet.
        if (current.frame.getAttribute('data-requested') === request) {
            return;
        }
        current.frame.setAttribute('data-requested', request);
        post.querySelector('input[name="marks"]').value = marks;
        post.querySelector('input[name="names"]').value = shown;
        window.clearTimeout(deadline);
        deadline = window.setTimeout(showFallback, TIMEOUT_MS);
        post.submit();
    }

    function refresh() {
        render();
        load();
    }

    // Checking a tile and the switch update the panel at once and reload the frame after a pause.
    function changed(event) {
        var current = panel();
        var target = event.target;
        if (!current || !target || target.form !== current.form || (target.name !== 'checkout_icons[]' && target.name !== 'checkout_coin_names')) {
            return;
        }
        render();
        window.clearTimeout(debounce);
        debounce = window.setTimeout(load, DEBOUNCE_MS);
    }

    // Sync submits its own form and reloads the page; until then the button shows it is working.
    function busy(on) {
        var sync = byId('sync');
        var label = sync ? sync.querySelector('.tlypay-bg-appearance__sync-label') : null;
        if (!sync || !label) {
            return;
        }
        if (on && !sync.hasAttribute('data-idle')) {
            sync.setAttribute('data-idle', label.textContent);
        }
        if (on) {
            sync.classList.add('is-busy');
            label.textContent = text.syncing;
        } else if (sync.hasAttribute('data-idle')) {
            sync.classList.remove('is-busy');
            label.textContent = sync.getAttribute('data-idle');
        }
        sync.disabled = on;
    }

    document.addEventListener('change', changed);
    document.addEventListener('input', changed);
    // The load event of a frame does not bubble; it is seen while it is captured.
    document.addEventListener('load', function (event) {
        if (event.target && event.target.id === 'tlypay-bg-preview-frame') {
            loaded(event.target);
        }
    }, true);
    document.addEventListener('submit', function (event) {
        if (event.target && event.target.id === 'tlypay-bg-appearance-sync-form') {
            // The button is disabled after the form data was collected, so the submission still goes out.
            window.setTimeout(function () { busy(true); }, 0);
        }
    });
    // A page restored from the back/forward cache is no longer submitting.
    window.addEventListener('pageshow', function (event) {
        if (event.persisted) {
            busy(false);
        }
    });

    // The panel is brought up to date now. The frame is asked for the preview once the page has
    // loaded: Bagisto mounts its Vue app in a handler of that event and renders the content again,
    // so the request waits until the handlers of the event have run.
    function later() {
        window.setTimeout(refresh, 0);
    }
    render();
    if (document.readyState === 'complete') {
        later();
    } else {
        window.addEventListener('load', later);
    }
}());
