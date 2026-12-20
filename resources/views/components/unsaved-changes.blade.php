@props(['nonce' => \Illuminate\Support\Facades\Vite::cspNonce()])
{{--
    Unsaved-changes guard. Put this once in the layout, near the end of <body> (package pages with
    forms also include it; it renders only once a page). Then add `x-unsaved` to each form or
    editor that can lose input:

        <form method="POST" action="..." x-data x-unsaved> ... </form>
        <form wire:submit="save" x-data x-unsaved> ... </form>   + $this->markSaved() after saving

    When something in a guarded form changed and was not saved, leaving asks first: the browser's
    own prompt for closing the tab or reloading, and this dialog for links, wire:navigate, the back
    button during wire:navigate, and buttons marked data-unsaved-confirm (tabs, closing a modal).
    Fields inside [data-unsaved-ignore] do not count. Buttons and links marked data-unsaved-discard
    throw the changes away on purpose, without asking. A normal form submit is never stopped by
    its own guard. After a failed validation (the page comes back with errors) plain forms start
    out unsaved, so leaving still asks.

    It never touches the page's DOM or Livewire state, so polling and background refreshes are
    left alone: a field counts only once the person has changed it.

    Alpine is optional: [x-unsaved] elements are attached without it too. The dialog carries its
    own styles (no Tailwind needed); restyle it through the hooks listed in the README ("Unsaved
    changes"). Its style and script carry Vite::cspNonce() when the app sets one; nonce="..." passes
    another. With a strict CSP call Vite::useCspNonce(), so that package pages, which include this
    themselves (and so render it first), get it too.
--}}
@php($wording = \Sunlit\Foundation\Support\UnsavedChanges::wording())
@once
<style @if ($nonce) nonce="{{ $nonce }}" @endif>
.fu-dialog{box-sizing:border-box;margin:auto;width:calc(100% - 2rem);max-width:24rem;padding:0;border:0;border-radius:1rem;background:#fff;color:#111827;text-align:start;box-shadow:0 25px 50px -12px rgb(0 0 0/.25)}
.fu-dialog::backdrop{background:rgb(0 0 0/.5)}
.fu-dialog .fu-body{margin:0;padding:1.25rem}
.fu-dialog .fu-title{margin:0;font-size:1rem;line-height:1.5rem;font-weight:600;color:inherit}
.fu-dialog .fu-message{margin:1rem 0 0;font-size:.875rem;line-height:1.25rem;color:#374151}
.fu-dialog .fu-actions{display:flex;flex-direction:column-reverse;gap:.5rem;margin-top:1rem}
.fu-dialog .fu-button{box-sizing:border-box;display:inline-flex;align-items:center;justify-content:center;min-height:2.75rem;margin:0;padding:0 1rem;border:1px solid transparent;border-radius:.375rem;font:inherit;font-size:.875rem;cursor:pointer}
.fu-dialog .fu-leave{border-color:#fca5a5;background:#fff;color:#b91c1c;font-weight:500}
.fu-dialog .fu-leave:hover{background:#fef2f2}
.fu-dialog .fu-stay{background:#111827;color:#fff;font-weight:600}
.fu-dialog .fu-stay:hover{background:#374151}
.fu-dialog .fu-button:focus-visible{outline:2px solid #111827;outline-offset:2px}
.fu-dialog .fu-leave:focus-visible{outline-color:#ef4444}
@media (min-width:640px){.fu-dialog .fu-actions{flex-direction:row;justify-content:flex-end}}
</style>
<dialog id="foundation-unsaved-dialog" wire:ignore role="alertdialog" aria-modal="true"
        aria-labelledby="foundation-unsaved-title" aria-describedby="foundation-unsaved-message"
        data-event="{{ \Sunlit\Foundation\Support\UnsavedChanges::EVENT }}"
        data-message="{{ $wording['message'] }}"
        data-errors="{{ isset($errors) && $errors->any() ? '1' : '' }}"
        class="fu-dialog">
    <form method="dialog" class="fu-body">
        <h2 id="foundation-unsaved-title" class="fu-title">{{ $wording['title'] }}</h2>
        <p id="foundation-unsaved-message" class="fu-message">{{ $wording['message'] }}</p>
        <div data-unsaved-actions class="fu-actions">
            <button type="submit" value="leave" data-unsaved-leave class="fu-button fu-leave">{{ $wording['leave'] }}</button>
            <button type="submit" value="stay" autofocus data-unsaved-stay class="fu-button fu-stay">{{ $wording['stay'] }}</button>
        </div>
    </form>
</dialog>
<script data-navigate-once @if ($nonce) nonce="{{ $nonce }}" @endif>
@verbatim
(function () {
    if (window.FoundationUnsaved) return;

    var guards = new Set();
    var byElement = new WeakMap();
    var leaving = false, leavingTimer = null, bypassClick = false, bypassSubmit = false;
    var pending = null;
    var currentUrl = location.href, currentState = history.state;

    function dialog() { return document.getElementById('foundation-unsaved-dialog'); }
    function setting(name, fallback) { var d = dialog(); return (d && d.getAttribute('data-' + name)) || fallback; }
    function eventName() { return setting('event', 'foundation-unsaved-saved'); }

    // Fields --------------------------------------------------------------------------------
    function isField(el) {
        return !!el && el.nodeType === 1 && (el.matches('input, select, textarea') || el.isContentEditable);
    }
    function ignored(el) {
        if (el.matches && el.matches('input[type=button], input[type=submit], input[type=reset], input[type=image], input[type=hidden]')) return true;
        return !!(el.closest && el.closest('[data-unsaved-ignore]'));
    }
    function valueOf(el) {
        if (el.isContentEditable && ! el.matches('input, select, textarea')) return el.innerHTML;
        if (el.type === 'checkbox' || el.type === 'radio') return el.checked;
        if (el.tagName === 'SELECT' && el.multiple) return Array.prototype.filter.call(el.options, function (o) { return o.selected; }).map(function (o) { return o.value; }).join('\u0000');
        return el.value;
    }
    function fieldsIn(root) {
        var list = Array.prototype.slice.call(root.querySelectorAll('input, select, textarea, [contenteditable]'));
        if (isField(root)) list.unshift(root);
        return list.filter(function (el) { return isField(el); });
    }

    // One guard per form or editor ----------------------------------------------------------
    function Guard(el, name) {
        var self = this;
        this.el = el;
        this.name = name || '';
        this.base = new WeakMap();
        this.touched = new Set();
        this.forced = el.hasAttribute('data-unsaved-dirty') && el.getAttribute('data-unsaved-dirty') !== 'false'
            || (setting('errors', '') === '1' && ! el.closest('[wire\\:id]'));

        this.onFocus = function (e) { self.remember(e.target); };
        this.onChange = function (e) { self.touch(e.target); };
        el.addEventListener('focusin', this.onFocus);
        el.addEventListener('beforeinput', this.onFocus);
        el.addEventListener('input', this.onChange);
        el.addEventListener('change', this.onChange);

        // Wait for wire:model and x-model to fill the fields in before taking the snapshot.
        setTimeout(function () { self.snapshot(); }, 0);
    }
    Guard.prototype.snapshot = function () {
        var self = this;
        fieldsIn(this.el).forEach(function (f) { if (! self.touched.has(f)) self.base.set(f, valueOf(f)); });
    };
    Guard.prototype.remember = function (f) {
        if (isField(f) && ! this.base.has(f)) this.base.set(f, valueOf(f));
    };
    Guard.prototype.touch = function (f) {
        if (! isField(f) || ignored(f)) return;
        if (! this.base.has(f)) this.base.set(f, (f.type === 'checkbox' || f.type === 'radio') ? ! f.checked : '');
        this.touched.add(f);
        if (f.type === 'radio' && f.name) {
            var self = this;
            Array.prototype.forEach.call(this.el.querySelectorAll('input[type=radio]'), function (r) {
                if (r.name === f.name && r.form === f.form) { self.remember(r); self.touched.add(r); }
            });
        }
    };
    Guard.prototype.changed = function () { this.forced = true; };
    Guard.prototype.dirty = function () {
        if (! this.el.isConnected) return false;
        if (this.forced) return true;
        var el = this.el, base = this.base, found = false;
        this.touched.forEach(function (f) {
            if (found || ! f.isConnected || ! el.contains(f) || ignored(f)) return;
            if (valueOf(f) !== base.get(f)) found = true;
        });
        return found;
    };
    Guard.prototype.clean = function () {
        var self = this;
        this.forced = false;
        this.touched = new Set();
        this.base = new WeakMap();
        this.snapshot();
        // Livewire may still be morphing in the saved values: take the snapshot again after it.
        setTimeout(function () { self.snapshot(); }, 0);
    };
    Guard.prototype.destroy = function () {
        this.el.removeEventListener('focusin', this.onFocus);
        this.el.removeEventListener('beforeinput', this.onFocus);
        this.el.removeEventListener('input', this.onChange);
        this.el.removeEventListener('change', this.onChange);
        guards.delete(this);
        byElement.delete(this.el);
    };

    function attach(el, name) {
        var existing = byElement.get(el);
        if (existing) return existing;
        var guard = new Guard(el, name);
        guards.add(guard);
        byElement.set(el, guard);
        return guard;
    }
    function guardFor(el) {
        while (el && el.nodeType === 1) {
            var g = byElement.get(el);
            if (g) return g;
            el = el.parentElement;
        }
        return null;
    }

    // Which guards an action is about: a selector, an element, or (null) the whole page.
    function scoped(scope) {
        var roots = null;
        if (typeof scope === 'string' && scope !== '') roots = Array.prototype.slice.call(document.querySelectorAll(scope));
        else if (scope && scope.nodeType === 1) roots = [scope];
        return Array.from(guards).filter(function (g) {
            if (! g.el.isConnected) return false;
            if (! roots) return true;
            return roots.some(function (r) { return r.contains(g.el) || g.el.contains(r); });
        });
    }
    function isDirty(scope) { return scoped(scope).some(function (g) { return g.dirty(); }); }
    function clean(scope) { scoped(scope).forEach(function (g) { g.clean(); }); }

    // The question ---------------------------------------------------------------------------
    // While the dialog is open, keep its keys, clicks and focus away from the page's own handlers:
    // an open modal's Escape-to-close or focus trap must not act on them. Defaults (Tab, Escape,
    // pressing a button) still happen.
    ['focusin', 'keydown', 'keyup', 'pointerdown', 'mousedown', 'touchstart', 'click'].forEach(function (type) {
        window.addEventListener(type, function (e) {
            var d = dialog();
            if (d && d.open && e.target && e.target.nodeType === 1 && d.contains(e.target)) e.stopImmediatePropagation();
        }, true);
    });
    function ask() {
        if (pending) return pending;
        pending = new Promise(function (resolve) {
            var d = dialog();
            if (! d || typeof d.showModal !== 'function') { resolve(window.confirm(setting('message', 'You have unsaved changes. Leave without saving?'))); return; }
            var before = document.activeElement;
            d.returnValue = '';
            d.addEventListener('close', function () {
                resolve(d.returnValue === 'leave');
                if (before && before.isConnected && typeof before.focus === 'function') before.focus();
            }, { once: true });
            d.showModal();
            var stay = d.querySelector('[data-unsaved-stay]');
            if (stay) stay.focus();
        });
        pending.then(function () { pending = null; });
        return pending;
    }
    // Resolves true when it is fine to go on: nothing unsaved, or the person chose to leave
    // (those guards are then counted as discarded).
    function confirmLeave(scope) {
        if (! isDirty(scope)) return Promise.resolve(true);
        return ask().then(function (leave) { if (leave) clean(scope); return leave; });
    }
    function allowLeave() {
        leaving = true;
        clearTimeout(leavingTimer);
        leavingTimer = setTimeout(function () { leaving = false; }, 2000);
    }

    // Closing the tab, reloading, typing an address, and full-page back/forward.
    window.addEventListener('beforeunload', function (e) {
        if (leaving || ! isDirty(null)) return;
        e.preventDefault();
        e.returnValue = '';
        return '';
    });

    // Clicks: links, data-unsaved-confirm (tabs, closing a modal) and data-unsaved-discard.
    function hasNavigate(el) {
        for (var i = 0; i < el.attributes.length; i++) if (el.attributes[i].name.indexOf('wire:navigate') === 0) return true;
        return false;
    }
    function leavesPage(a) {
        if (a.hasAttribute('download') || a.closest('[data-unsaved-ignore]')) return false;
        var target = (a.getAttribute('target') || '').toLowerCase();
        if (target && target !== '_self' && target !== '_top' && target !== '_parent') return false;
        var url;
        try { url = new URL(a.href, location.href); } catch (err) { return false; }
        if (url.protocol !== 'http:' && url.protocol !== 'https:') return false;
        if (url.hash && url.href.split('#')[0] === location.href.split('#')[0]) return false;
        return true;
    }
    // wire:navigate starts navigating on mouseup (after mousedown) or on Enter keydown, before any
    // click, and only cancels the click. Livewire 3 and 4 defer that to the next animation frame
    // (mouseup -> requestAnimationFrame -> navigate), so the note must outlive the press. A deliberate
    // Cancel/Discard on such a link is noted when it is pressed and kept until the livewire:navigate
    // handler below uses it, the next press replaces it, or ARM_MS passes. It is only ever applied
    // to a navigation to that same link's URL. The click that follows must not act on it again.
    var ARM_MS = 1000;
    var armed = null;
    var armTimer = null;
    function disarm() { armed = null; if (armTimer) { clearTimeout(armTimer); armTimer = null; } }
    function navigating(el) {
        // The element Livewire would navigate for, when Livewire is there to do it.
        if (! window.Livewire || ! el || ! el.closest) return null;
        var a = el.closest('a[href]');
        return a && hasNavigate(a) ? a : null;
    }
    function discardScope(discard) {
        var which = discard.getAttribute('data-unsaved-discard');
        var g = guardFor(discard);
        return which || (g && g.el) || null;
    }
    function arm(e) {
        disarm();
        if (! e.target || ! e.target.closest) return;
        var link = navigating(e.target);
        if (! link) return;
        var discard = e.target.closest('[data-unsaved-discard]');
        if (discard && (discard === link || link.contains(discard) || discard.contains(link))) {
            armed = { link: link, scope: discardScope(discard) };
            armTimer = setTimeout(disarm, ARM_MS);
        }
    }
    document.addEventListener('mousedown', function (e) {
        if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) { disarm(); return; }
        arm(e);
    }, true);
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter') return;
        arm(e);
    }, true);
    function sameUrl(a, b) {
        try { return new URL(a, location.href).href === new URL(b, location.href).href; } catch (err) { return false; }
    }

    document.addEventListener('click', function (e) {
        if (bypassClick || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || ! e.target.closest) return;
        // While the question is open, nothing on the page may count the form as discarded or ask again.
        if (pending) return;
        // wire:navigate links (Cancel/Discard and data-unsaved-confirm too) are handled at
        // livewire:navigate, which has already happened by the time this click arrives.
        if (navigating(e.target)) return;

        var discard = e.target.closest('[data-unsaved-discard]');
        if (discard) {
            var which = discard.getAttribute('data-unsaved-discard');
            clean(which || guardFor(discard) && guardFor(discard).el || null);
            if (discard.matches('a[href]')) allowLeave();
            return;
        }

        var trigger = e.target.closest('[data-unsaved-confirm]');
        var scope = null;
        if (trigger) {
            scope = trigger.getAttribute('data-unsaved-confirm') || null;
        } else {
            trigger = e.target.closest('a[href]');
            // wire:navigate links are caught at livewire:navigate below.
            if (! trigger || hasNavigate(trigger) || ! leavesPage(trigger)) return;
        }
        if (! isDirty(scope)) return;

        e.preventDefault();
        e.stopImmediatePropagation();
        var isLink = trigger.matches('a[href]') && ! trigger.hasAttribute('data-unsaved-confirm');
        confirmLeave(scope).then(function (leave) {
            if (! leave) return;
            if (isLink) allowLeave();
            bypassClick = true;
            try { trigger.click(); } finally { bypassClick = false; }
        });
    }, true);

    // A real submit goes ahead. Its own form is being saved; other unsaved forms ask first.
    window.addEventListener('submit', function (e) {
        if (e.defaultPrevented) return;
        var form = e.target;
        var method = ((e.submitter && e.submitter.getAttribute('formmethod')) || form.getAttribute('method') || '').toLowerCase();
        var target = ((e.submitter && e.submitter.getAttribute('formtarget')) || form.getAttribute('target') || '').toLowerCase();
        if (method === 'dialog' || (target && target !== '_self' && target !== '_top' && target !== '_parent')) return;
        if (bypassSubmit) { allowLeave(); return; }
        var others = Array.from(guards).filter(function (g) { return g.el.isConnected && ! g.el.contains(form) && ! form.contains(g.el) && g.dirty(); });
        if (others.length === 0) { allowLeave(); return; }
        e.preventDefault();
        var submitter = e.submitter || null;
        ask().then(function (leave) {
            if (! leave) return;
            others.forEach(function (g) { g.clean(); });
            bypassSubmit = true;
            try {
                if (typeof form.requestSubmit === 'function') form.requestSubmit(submitter && submitter.form === form ? submitter : undefined);
                else { allowLeave(); form.submit(); }
            } finally { bypassSubmit = false; }
        });
    });

    // Livewire 3: wire:navigate links, Livewire.navigate(), redirects with navigate: true, and
    // back/forward between wire:navigate pages.
    document.addEventListener('livewire:navigate', function (e) {
        var detail = e.detail || {};
        var url = detail.url ? String(detail.url.href || detail.url) : null;
        // A Cancel/Discard wire:navigate link that was just pressed: its form is discarded on
        // purpose, so it does not count. It is only cleaned once the navigation goes ahead: never
        // while a question is open, and not if the person then chooses Stay.
        var discarded = armed;
        disarm();
        var skip = (discarded && ! pending && ! detail.history && url && sameUrl(url, discarded.link.href)) ? scoped(discarded.scope) : [];
        var unsaved = Array.from(guards).some(function (g) { return g.el.isConnected && skip.indexOf(g) === -1 && g.dirty(); });
        if (leaving || ! unsaved) { skip.forEach(function (g) { g.clean(); }); return; }
        e.preventDefault();
        // Already asking (a second press while the dialog is up): do not ask again.
        if (pending) return;
        if (detail.history) history.pushState(currentState, '', currentUrl); // stay put: undo the back/forward step
        ask().then(function (leave) {
            if (! leave) return;
            clean(null);
            allowLeave();
            if (detail.history) history.back();
            else if (url && window.Livewire && typeof window.Livewire.navigate === 'function') window.Livewire.navigate(url);
            else if (url) location.href = url;
        });
    });
    document.addEventListener('livewire:navigated', function () {
        leaving = false;
        currentUrl = location.href;
        setTimeout(function () { currentState = history.state; currentUrl = location.href; }, 0);
    });

    // markSaved(): clean the saving component's guards (or the named one).
    function saved(detail) {
        detail = Array.isArray(detail) ? detail[0] : detail;
        detail = detail || {};
        if (detail.form) { Array.from(guards).filter(function (g) { return g.name === detail.form; }).forEach(function (g) { g.clean(); }); return; }
        if (detail.component) {
            var root = document.querySelector('[wire\\:id="' + String(detail.component).replace(/"/g, '') + '"]');
            if (root) { clean(root); return; }
        }
        clean(null);
    }
    window.addEventListener(eventName(), function (e) { saved(e.detail); });
    function hookLivewire() {
        if (! window.Livewire || typeof window.Livewire.hook !== 'function' || window.Livewire.__foundationUnsaved) return;
        window.Livewire.__foundationUnsaved = true;
        // Clean before the response's redirect runs, so a save that redirects does not ask.
        // Livewire 3 and 4 run the redirect (window.location or Alpine.navigate, which fires
        // livewire:navigate at once) inside an 'effect' listener, and send dispatches three
        // microtasks later; the 'commit' hook's succeed comes after both. processEffects()
        // triggers 'effects' (component, effects) before any 'effect' listener, so read the
        // markSaved() dispatch from there.
        window.Livewire.hook('effects', function (component, effects) {
            var list = (effects && effects.dispatches) || [];
            list.forEach(function (d) { if (d && d.name === eventName()) saved(d.params); });
        });
    }
    hookLivewire();
    document.addEventListener('livewire:init', hookLivewire);

    // Alpine: x-unsaved (optionally x-unsaved="name") and the $unsaved magic.
    function api(el) {
        return {
            get dirty() { var g = guardFor(el); return g ? g.dirty() : isDirty(null); },
            changed: function () { var g = guardFor(el); if (g) g.changed(); },
            saved: function () { var g = guardFor(el); g ? g.clean() : clean(null); },
            discard: function () { var g = guardFor(el); g ? g.clean() : clean(null); },
            confirm: function () { var g = guardFor(el); return confirmLeave(g ? g.el : null); },
        };
    }
    function registerAlpine(Alpine) {
        if (! Alpine || Alpine.__foundationUnsaved) return;
        Alpine.__foundationUnsaved = true;
        Alpine.directive('unsaved', function (el, directive, tools) {
            var guard = attach(el, (directive.expression || '').trim());
            // It may have been attached before Alpine filled the fields in: snapshot again.
            setTimeout(function () { guard.snapshot(); }, 0);
            tools.cleanup(function () { var g = byElement.get(el); if (g) g.destroy(); });
        });
        Alpine.magic('unsaved', function (el) { return api(el); });
    }
    document.addEventListener('alpine:init', function () { registerAlpine(window.Alpine); });
    if (window.Alpine && typeof window.Alpine.directive === 'function') registerAlpine(window.Alpine);

    // Without Alpine (or loaded after it started, on a wire:navigate to the first page that has
    // this): attach [x-unsaved] ourselves. attach() returns the existing guard, so this and the
    // directive never double up.
    function attachMarked(el) { return attach(el, (el.getAttribute('x-unsaved') || '').trim()); }
    function attachAll() { Array.prototype.forEach.call(document.querySelectorAll('[x-unsaved]'), attachMarked); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', attachAll);
    else attachAll();
    document.addEventListener('livewire:navigated', function () { setTimeout(attachAll, 0); });
    // Elements added to the page later are attached when first used: this runs in the capture
    // phase, so the new guard still sees the same event.
    ['focusin', 'beforeinput', 'input', 'change'].forEach(function (type) {
        document.addEventListener(type, function (e) {
            for (var el = e.target; el && el.nodeType === 1; el = el.parentElement) {
                if (el.hasAttribute('x-unsaved')) attachMarked(el);
            }
        }, true);
    });

    window.FoundationUnsaved = {
        attach: attach,
        isDirty: isDirty,
        confirm: confirmLeave,
        saved: clean,
        discard: clean,
        allowLeave: allowLeave,
    };
})();
@endverbatim
</script>
@endonce
