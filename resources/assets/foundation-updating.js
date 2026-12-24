// While the app is being updated (a 502, 503, 504 or no answer at all), say so quietly instead of
// showing an error page or doing nothing, and take the notice away once the health check answers.
// The page is never reloaded, so what has been typed stays.
(function () {
    if (window.FoundationUpdating) return;

    var tag = document.currentScript;
    var health = (tag && tag.getAttribute('data-health')) || '/up';
    var message = (tag && tag.getAttribute('data-message')) || 'Updating, reconnecting\u2026';
    var realFetch = window.fetch;
    var notice = null;
    var down = false;
    var leaving = false;
    var delay = 1500;
    var waiting = [];

    function away(status) {
        return status === 502 || status === 503 || status === 504;
    }

    function show() {
        if (! notice || ! notice.isConnected) {
            notice = document.createElement('div');
            notice.id = 'foundation-updating';
            notice.setAttribute('role', 'status');
            notice.setAttribute('popover', 'manual');
            var spinner = document.createElement('span');
            spinner.className = 'fup-spinner';
            spinner.setAttribute('aria-hidden', 'true');
            var text = document.createElement('span');
            text.textContent = message;
            notice.append(spinner, text);
            document.body.appendChild(notice);
        }
        notice.setAttribute('data-shown', '');
        // The top layer, so an open modal dialog does not cover it.
        try { notice.showPopover(); } catch (e) {}
    }

    function hide() {
        if (! notice) return;
        notice.removeAttribute('data-shown');
        try { notice.hidePopover(); } catch (e) {}
    }

    function lost() {
        if (leaving) return;
        show();
        if (down) return;
        down = true;
        delay = 1500;
        setTimeout(check, delay);
    }

    function back() {
        down = false;
        hide();
        waiting.splice(0).forEach(function (resume) { resume(); });
    }

    function check() {
        var again = function () {
            delay = Math.min(delay + 500, 5000);
            setTimeout(check, delay);
        };
        realFetch.call(window, health, { cache: 'no-store', credentials: 'same-origin' })
            .then(function (response) { response.ok ? back() : again(); }, again);
    }

    function sameOrigin(input) {
        try {
            return new URL(input instanceof Request ? input.url : String(input), location.href).origin === location.origin;
        } catch (e) {
            return false;
        }
    }

    function header(options, name) {
        try {
            return !! options && new Headers(options.headers || {}).has(name);
        } catch (e) {
            return false;
        }
    }

    // wire:navigate would swap a proxy's error page in over this one. Hold the visit instead and
    // make it once the app is back. Only for this: it is a GET, so asking twice changes nothing.
    function later(input, options) {
        return new Promise(function (resolve, reject) {
            waiting.push(function () {
                realFetch.call(window, input, options).then(resolve, reject);
            });
        });
    }

    window.fetch = function (input, options) {
        var request = realFetch.apply(window, arguments);
        if (! sameOrigin(input)) return request;

        var navigating = header(options, 'X-Livewire-Navigate');
        var signal = (options && options.signal) || (input instanceof Request ? input.signal : null);

        return request.then(function (response) {
            if (! away(response.status)) return response;
            lost();

            return navigating ? later(input, options) : response;
        }, function (error) {
            // Cancelled on purpose (or by leaving the page): not the server's doing.
            if (leaving || (signal && signal.aborted) || (error && error.name === 'AbortError')) throw error;
            lost();
            if (navigating) return later(input, options);
            throw error;
        });
    };

    // Livewire shows the response of a failed update in a modal: not for a server that is away.
    // This hook is the same in Livewire 3 and 4.
    function hook() {
        window.Livewire.hook('request', function (request) {
            request.fail(function (failure) {
                if (away(failure.status)) failure.preventDefault();
            });
        });
    }

    if (window.Livewire) hook();
    else document.addEventListener('livewire:init', hook, { once: true });

    window.addEventListener('beforeunload', function () {
        leaving = true;
        // A download, or a "stay on this page" answer, leaves us here.
        setTimeout(function () { leaving = false; }, 3000);
    });
    window.addEventListener('pagehide', function () { leaving = true; });
    window.addEventListener('pageshow', function () { leaving = false; });
    // wire:navigate replaces <body>, taking the notice with it.
    document.addEventListener('livewire:navigated', function () { if (down) show(); });

    window.FoundationUpdating = true;
})();
