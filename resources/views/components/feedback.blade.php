@props(['nonce' => \Illuminate\Support\Facades\Vite::cspNonce()])
@php
    $feedback = app(\Sunlit\Foundation\Feedback\Feedback::class);
    $show = $feedback->enabled() && auth()->check();
    $types = collect($feedback->types())->map(fn ($type, $key) => [
        'key' => $key,
        'label' => match ($key) { 'bug' => __('Report a problem'), 'feature' => __('Suggest an idea'), 'support' => __('Ask a question'), default => __('Send :type', ['type' => strtolower($feedback->typeLabel($key))]) },
        'help' => __($type['help'] ?? ''),
        'prompt' => __($type['prompt'] ?? 'What happened?'),
        'placeholder' => __($type['placeholder'] ?? ''),
        'expected' => (bool) ($type['expected'] ?? false),
        'diagnostics' => (bool) ($type['diagnostics'] ?? false),
        'public' => (bool) ($type['public'] ?? false) && config('foundation.feedback.ideas.enabled', true),
    ])->values();
    $config = $show ? [
        'url' => route('foundation.feedback.store'),
        'similarUrl' => route('foundation.feedback.similar'),
        'scriptUrl' => route('foundation.feedback.script'),
        'listUrl' => route('foundation.feedback.index'),
        'csrf' => csrf_token(),
        'route' => request()->route()?->getName(),
        'types' => $types,
        'screenshot' => (bool) config('foundation.feedback.widget.screenshot', true),
        'publicByDefault' => (bool) config('foundation.feedback.ideas.public_by_default', true),
        'maxFiles' => (int) config('foundation.feedback.attachments.max_files', 5),
    ] : null;
@endphp

{{--
    The "send feedback" window. Put it once in the app layout, for signed-in people. It opens on the
    "open-feedback" event ({ detail: { type: 'bug' } }), which <x-foundation::feedback-link /> sends,
    and keeps a short, private list of recent errors and steps in the page so a report can say what
    happened. Nothing is sent anywhere until the person presses Send.

    Its scripts carry Vite::cspNonce() when the app sets one; nonce="..." passes another.
--}}
@if ($show)
    @once
        <script @if ($nonce) nonce="{{ $nonce }}" @endif>
        @verbatim
        (function () {
            if (window.foundationFeedback) return;
            var start = Date.now(), errors = [], requests = [], steps = [];
            var ago = function (t) { return Math.round((Date.now() - t) / 1000); };
            var keep = function (list, item, max) { list.push(item); if (list.length > max) list.shift(); };
            var text = function (v, n) { return String(v == null ? '' : v).slice(0, n); };
            var path = function (u) { try { var a = new URL(u, location.href); return a.pathname + a.search; } catch (e) { return text(u, 200); } };

            window.addEventListener('error', function (e) { keep(errors, { message: text(e.message, 300), source: path(e.filename || ''), line: e.lineno, t: Date.now() }, 20); });
            window.addEventListener('unhandledrejection', function (e) { keep(errors, { message: text((e.reason && (e.reason.message || e.reason)) || 'Unhandled promise rejection', 300), t: Date.now() }, 20); });
            var consoleError = console.error;
            console.error = function () { try { keep(errors, { message: text(Array.prototype.slice.call(arguments).map(function (a) { return a && a.message ? a.message : (typeof a === 'object' ? '[object]' : a); }).join(' '), 300), t: Date.now() }, 20); } catch (e) {} return consoleError.apply(console, arguments); };

            if (window.fetch) {
                var realFetch = window.fetch;
                window.fetch = function (input, init) {
                    var began = Date.now(), method = ((init && init.method) || (input && input.method) || 'GET').toUpperCase(), url = typeof input === 'string' ? input : (input && input.url);
                    return realFetch.apply(this, arguments).then(function (r) { if (r.status >= 400) keep(requests, { method: method, path: path(url), status: r.status, ms: Date.now() - began, t: Date.now() }, 20); return r; }, function (err) { keep(requests, { method: method, path: path(url), status: 0, ms: Date.now() - began, t: Date.now() }, 20); throw err; });
                };
            }
            var realOpen = XMLHttpRequest.prototype.open, realSend = XMLHttpRequest.prototype.send;
            XMLHttpRequest.prototype.open = function (m, u) { this.__fb = { method: String(m).toUpperCase(), path: path(u) }; return realOpen.apply(this, arguments); };
            XMLHttpRequest.prototype.send = function () { var x = this, began = Date.now(); this.addEventListener('loadend', function () { if (x.__fb && (x.status >= 400 || x.status === 0)) keep(requests, { method: x.__fb.method, path: x.__fb.path, status: x.status, ms: Date.now() - began, t: Date.now() }, 20); }); return realSend.apply(this, arguments); };

            document.addEventListener('click', function (e) {
                var el = e.target && e.target.closest ? e.target.closest('a,button,[role=button],summary,label,input[type=submit],input[type=checkbox],input[type=radio]') : null;
                if (!el || el.closest('[data-feedback-ui]')) return;
                var label = el.getAttribute('aria-label') || (el.tagName === 'INPUT' ? el.type : el.innerText) || el.getAttribute('title') || el.tagName.toLowerCase();
                keep(steps, { kind: 'click', label: text(String(label).replace(/\s+/g, ' ').trim(), 80), t: Date.now() }, 25);
            }, true);
            var navigated = function () { var last = steps[steps.length - 1], label = text(location.pathname, 80); if (last && last.kind === 'navigate' && last.label === label && Date.now() - last.t < 3000) return; keep(steps, { kind: 'navigate', label: label, t: Date.now() }, 25); };
            window.addEventListener('popstate', navigated); document.addEventListener('livewire:navigated', navigated);
            ['pushState', 'replaceState'].forEach(function (m) { var real = history[m]; history[m] = function () { var r = real.apply(this, arguments); navigated(); return r; }; });

            window.foundationFeedback = {
                // For the script loaded later (the screenshot library).
                nonce: document.currentScript ? document.currentScript.nonce : '',
                snapshot: function () {
                    var c = navigator.connection || {};
                    return {
                        env: { user_agent: navigator.userAgent, platform: navigator.platform, language: navigator.language, timezone: (Intl.DateTimeFormat().resolvedOptions() || {}).timeZone, screen: screen.width + 'x' + screen.height, viewport: innerWidth + 'x' + innerHeight, pixel_ratio: window.devicePixelRatio, touch: 'ontouchstart' in window || navigator.maxTouchPoints > 0, online: navigator.onLine, dark_mode: !!(window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches), installed_app: !!(window.matchMedia && matchMedia('(display-mode: standalone)').matches), connection: c.effectiveType },
                        page: { url: location.href, title: document.title, referrer: document.referrer, loaded_ms: Date.now() - start },
                        errors: errors.map(function (e) { return { message: e.message, source: e.source, line: e.line, seconds_ago: ago(e.t) }; }),
                        requests: requests.map(function (r) { return { method: r.method, path: r.path, status: r.status, ms: r.ms, seconds_ago: ago(r.t) }; }),
                        steps: steps.map(function (s) { return { kind: s.kind, label: s.label, seconds_ago: ago(s.t) }; })
                    };
                }
            };
        })();

        window.foundationFeedbackData = function (cfg) {
            return {
                cfg: cfg, open: false, type: '', body: '', expected: '', subject: '', isPublic: cfg.publicByDefault,
                includeShot: true, includeDetails: true, shot: null, shotUrl: null, shotBusy: false, files: [],
                sending: false, error: '', done: null, similar: [], timer: null,
                get current() { return this.cfg.types.find((t) => t.key === this.type) || null; },
                get summary() { var s = window.foundationFeedback.snapshot(); return { browser: s.env.platform + ' · ' + s.env.viewport, errors: s.errors.length, steps: s.steps.length, requests: s.requests.length }; },
                async show(type) {
                    this.error = ''; this.done = null; this.type = this.cfg.types.some((t) => t.key === type) ? type : '';
                    this.restore();
                    this.shot = null; this.shotUrl = null;
                    // Take the picture before the window covers the page.
                    if (this.cfg.screenshot && this.type && this.current.diagnostics) { await this.capture(); }
                    this.open = true;
                    this.$nextTick(() => { this.$refs.dialog.showModal(); var f = this.$refs.body; if (f) f.focus(); });
                },
                choose(type) { this.type = type; this.restore(); this.similar = []; if (this.cfg.screenshot && this.current.diagnostics && !this.shot) { this.capture(); } this.$nextTick(() => this.$refs.body && this.$refs.body.focus()); },
                close() { this.persist(); this.open = false; if (this.$refs.dialog.open) this.$refs.dialog.close(); },
                key(type) { return 'foundation.feedback.draft.' + type; },
                restore() { try { this.body = (this.type && localStorage.getItem(this.key(this.type))) || ''; } catch (e) { this.body = ''; } this.expected = ''; this.subject = ''; this.files = []; },
                persist() { try { if (this.type && !this.done) { this.body.trim() ? localStorage.setItem(this.key(this.type), this.body) : localStorage.removeItem(this.key(this.type)); } } catch (e) {} },
                look() {
                    if (this.type !== 'feature') return;
                    clearTimeout(this.timer);
                    this.timer = setTimeout(() => {
                        if (this.body.trim().length < 8) { this.similar = []; return; }
                        fetch(this.cfg.similarUrl + '?q=' + encodeURIComponent(this.body), { headers: { Accept: 'application/json' } }).then((r) => r.json()).then((d) => { this.similar = d; }).catch(() => {});
                    }, 400);
                },
                loadScript() {
                    return new Promise((resolve, reject) => {
                        if (window.htmlToImage) return resolve();
                        var s = document.createElement('script'); s.src = this.cfg.scriptUrl; s.nonce = window.foundationFeedback.nonce; s.onload = resolve; s.onerror = reject; document.head.appendChild(s);
                    });
                },
                async capture() {
                    this.shotBusy = true;
                    var real = XMLSerializer.prototype.serializeToString;
                    try {
                        await this.loadScript();
                        // The library draws a detached copy of the page. Alpine and Livewire attributes (@click, x-on:click) are not valid XML,
                        // so they are dropped from that copy while it is drawn; the live page is never touched.
                        XMLSerializer.prototype.serializeToString = function (node) {
                            if (node && node.querySelectorAll) { [node].concat(Array.from(node.querySelectorAll('*'))).forEach(function (el) { Array.from(el.attributes || []).forEach(function (a) { if (/[@:]/.test(a.name) && !/^(xmlns:|xlink:|xml:)/.test(a.name)) el.removeAttribute(a.name); }); }); }
                            return real.call(this, node);
                        };
                        var look = function (el) { var c = getComputedStyle(el).backgroundColor; return c && c !== 'rgba(0, 0, 0, 0)' && c !== 'transparent' ? c : null; };
                        var blob = await Promise.race([
                            window.htmlToImage.toBlob(document.body, {
                                width: innerWidth, height: innerHeight, pixelRatio: 1, cacheBust: false, skipFonts: true,
                                backgroundColor: look(document.body) || look(document.documentElement) || '#ffffff',
                                style: { transform: 'translate(' + (-scrollX) + 'px,' + (-scrollY) + 'px)', transformOrigin: 'top left', margin: '0' },
                                filter: (n) => !(n.nodeType === 1 && (['SCRIPT', 'NOSCRIPT', 'IFRAME', 'VIDEO', 'CANVAS', 'DIALOG'].indexOf(n.tagName) > -1 || n.hasAttribute('data-feedback-ui') || n.hasAttribute('data-feedback-hide') || n.matches('input[type=password]'))),
                            }),
                            new Promise((_, reject) => setTimeout(() => reject(new Error('slow')), 7000)),
                        ]);
                        if (blob && blob.size > 0 && blob.size < 5 * 1024 * 1024) { this.shot = blob; this.shotUrl = URL.createObjectURL(blob); }
                    } catch (e) { this.shot = null; this.shotUrl = null; }
                    XMLSerializer.prototype.serializeToString = real;
                    this.shotBusy = false;
                },
                addFiles(list) { Array.from(list || []).forEach((f) => { if (this.files.length < this.cfg.maxFiles) this.files.push(f); }); },
                paste(e) { var items = (e.clipboardData && e.clipboardData.files) || []; if (items.length) { this.addFiles(items); } },
                async send() {
                    if (!this.type || !this.body.trim()) { this.error = this.cfg.t.empty; return; }
                    this.sending = true; this.error = '';
                    var data = new FormData();
                    data.append('type', this.type); data.append('body', this.body);
                    if (this.subject.trim()) data.append('subject', this.subject);
                    if (this.expected.trim()) data.append('expected', this.expected);
                    if (this.current.public) data.append('is_public', this.isPublic ? '1' : '0');
                    data.append('page_url', location.href); if (this.cfg.route) data.append('route', this.cfg.route);
                    if (this.includeDetails && this.current.diagnostics) data.append('context', JSON.stringify(window.foundationFeedback.snapshot()));
                    if (this.includeShot && this.shot && this.current.diagnostics) data.append('screenshot', this.shot, 'screenshot.png');
                    this.files.forEach((f) => data.append('files[]', f));
                    try {
                        var r = await fetch(this.cfg.url, { method: 'POST', body: data, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': this.cfg.csrf, 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
                        var j = await r.json().catch(() => ({}));
                        if (!r.ok) { this.error = (j.errors && Object.values(j.errors)[0][0]) || j.message || this.cfg.t.failed; }
                        else { this.done = j; try { localStorage.removeItem(this.key(this.type)); } catch (e) {} this.body = ''; this.files = []; this.shot = null; this.shotUrl = null; }
                    } catch (e) { this.error = this.cfg.t.failed; }
                    this.sending = false;
                },
            };
        };
        @endverbatim
        </script>
    @endonce

    @php($config['t'] = ['empty' => __('Tell us a little first.'), 'failed' => __('That did not go through. Please try again in a moment.')])
    <div data-feedback-ui x-data="foundationFeedbackData(@js($config))" x-on:open-feedback.window="show($event.detail && $event.detail.type)">
        @if (config('foundation.feedback.widget.floating'))
            <button type="button" x-on:click="show()" class="fixed bottom-4 right-4 z-40 inline-flex min-h-12 items-center gap-2 rounded-full bg-gray-900 px-5 text-sm font-semibold text-white shadow-lg hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">{{ __('Feedback') }}</button>
        @endif

        <dialog x-ref="dialog" x-on:close="open = false; persist()" x-on:paste="paste($event)" aria-labelledby="foundation-feedback-title"
                class="m-0 h-full max-h-full w-full max-w-full overflow-y-auto bg-white p-0 text-gray-900 backdrop:bg-black/50 sm:m-auto sm:h-auto sm:max-h-[90vh] sm:max-w-lg sm:rounded-2xl sm:shadow-2xl">
            <div class="flex items-center justify-between border-b border-gray-100 px-5 py-3">
                <h2 id="foundation-feedback-title" class="text-base font-semibold" x-text="done ? @js(__('Thank you')) : (current ? current.label : @js(__('Help and feedback')))"></h2>
                <button type="button" x-on:click="close()" class="grid h-11 w-11 place-items-center rounded-full text-gray-500 hover:bg-gray-100" aria-label="{{ __('Close') }}"><svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6.3 5 5 6.3 8.7 10 5 13.7 6.3 15 10 11.3l3.7 3.7 1.3-1.3L11.3 10 15 6.3 13.7 5 10 8.7 6.3 5Z"/></svg></button>
            </div>

            {{-- Sent. --}}
            <div x-show="done" x-cloak class="space-y-4 px-5 py-6 text-sm">
                <p class="text-gray-800">{{ __('We have it, as #') }}<span x-text="done && done.number"></span>. {{ __('We will answer in your notifications and on its page.') }}</p>
                <div class="flex flex-wrap gap-3">
                    <a :href="done && done.url" class="inline-flex min-h-11 items-center rounded-md bg-gray-900 px-4 text-sm font-semibold text-white hover:bg-gray-700">{{ __('See it') }}</a>
                    <button type="button" x-on:click="close()" class="inline-flex min-h-11 items-center rounded-md border border-gray-300 px-4 text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('Done') }}</button>
                </div>
            </div>

            {{-- Choose what kind. --}}
            <div x-show="! done && ! current" x-cloak class="space-y-2 px-5 py-5">
                <template x-for="t in cfg.types" :key="t.key">
                    <button type="button" x-on:click="choose(t.key)" class="block min-h-14 w-full rounded-xl border border-gray-200 px-4 py-3 text-left hover:border-gray-400 focus:border-gray-400 focus:outline-none">
                        <span class="block font-semibold" x-text="t.label"></span>
                        <span class="block text-sm text-gray-600" x-text="t.help"></span>
                    </button>
                </template>
                <a :href="cfg.listUrl" class="inline-flex min-h-11 items-center text-sm text-gray-600 underline">{{ __('See what you have sent') }}</a>
            </div>

            {{-- The form: one question first. --}}
            <form x-show="! done && current" x-cloak x-on:submit.prevent="send()" class="space-y-4 px-5 py-5">
                <div class="flex flex-wrap gap-2" role="tablist">
                    <template x-for="t in cfg.types" :key="t.key">
                        <button type="button" role="tab" :aria-selected="t.key === type" x-on:click="choose(t.key)" :class="t.key === type ? 'border-gray-900 bg-gray-900 text-white' : 'border-gray-300 bg-white text-gray-700'" class="inline-flex min-h-9 items-center rounded-full border px-3 text-xs font-medium" x-text="t.label"></button>
                    </template>
                </div>
                <div>
                    <label for="foundation-feedback-body" class="block text-sm font-medium" x-text="current && current.prompt"></label>
                    <textarea id="foundation-feedback-body" x-ref="body" x-model="body" x-on:input="look()" x-on:keydown.ctrl.enter="send()" x-on:keydown.meta.enter="send()" rows="5" maxlength="10000" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm" :placeholder="current && current.placeholder"></textarea>
                </div>

                <div x-show="similar.length" x-cloak class="rounded-lg border border-indigo-200 bg-indigo-50 p-3 text-sm">
                    <p class="font-medium text-indigo-900">{{ __('Someone may have asked already. Vote for it instead?') }}</p>
                    <ul class="mt-1 space-y-1"><template x-for="idea in similar" :key="idea.number"><li class="flex justify-between gap-3"><a :href="idea.url" class="truncate text-indigo-900 underline" x-text="idea.subject"></a><span class="shrink-0 text-indigo-700" x-text="idea.votes + ' ' + @js(__('votes'))"></span></li></template></ul>
                </div>

                <details class="rounded-lg border border-gray-200 px-4 py-1">
                    <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between text-sm font-medium text-gray-700">{{ __('Add details (optional)') }} <span aria-hidden="true">›</span></summary>
                    <div class="space-y-3 pb-3">
                        <div x-show="current && current.expected"><label for="foundation-feedback-expected" class="block text-sm text-gray-700">{{ __('What did you expect to happen?') }}</label><textarea id="foundation-feedback-expected" x-model="expected" rows="2" maxlength="5000" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm"></textarea></div>
                        <div x-show="type === 'feature'"><label for="foundation-feedback-subject" class="block text-sm text-gray-700">{{ __('A short title') }}</label><input id="foundation-feedback-subject" x-model="subject" maxlength="200" class="mt-1 block min-h-11 w-full rounded-md border-gray-300 text-sm shadow-sm"></div>
                        <div><label for="foundation-feedback-files" class="block text-sm text-gray-700">{{ __('Add a picture or file (you can also paste one)') }}</label><input id="foundation-feedback-files" type="file" multiple accept="image/*,.pdf,.txt,.log,.csv,.json" x-on:change="addFiles($event.target.files); $event.target.value = ''" class="mt-1 block w-full text-sm file:mr-3 file:min-h-11 file:rounded-md file:border-0 file:bg-gray-100 file:px-4 file:text-sm file:font-medium"></div>
                        <ul class="text-xs text-gray-600"><template x-for="(f, i) in files" :key="i"><li class="flex items-center justify-between"><span class="truncate" x-text="f.name"></span><button type="button" class="min-h-8 px-2 underline" x-on:click="files.splice(i, 1)">{{ __('Remove') }}</button></li></template></ul>
                        <label x-show="current && current.public" class="flex min-h-11 items-start gap-3 text-sm text-gray-700"><input type="checkbox" x-model="isPublic" class="mt-1 rounded border-gray-300"><span>{{ __('Show on the ideas board so others can vote.') }}</span></label>
                    </div>
                </details>

                <div x-show="current && current.diagnostics" class="space-y-2 rounded-lg bg-gray-50 p-3 text-sm">
                    <label class="flex min-h-11 items-start gap-3"><input type="checkbox" x-model="includeDetails" class="mt-1 rounded border-gray-300"><span>{{ __('Include technical details to help us find it') }}</span></label>
                    <p x-show="includeDetails" x-cloak class="pl-7 text-xs text-gray-500">{{ __('The page, your browser and screen size, the app version, recent errors and what you tapped. Never what you type into forms.') }} <span x-text="summary.errors + ' ' + @js(__('errors')) + ', ' + summary.steps + ' ' + @js(__('steps'))"></span></p>
                    <template x-if="cfg.screenshot">
                        <div>
                            <label class="flex min-h-11 items-start gap-3"><input type="checkbox" x-model="includeShot" class="mt-1 rounded border-gray-300"><span>{{ __('Include a screenshot of this page') }} <span x-show="shotBusy" x-cloak class="text-xs text-gray-500">{{ __('(taking it…)') }}</span><span x-show="! shotBusy && ! shot" x-cloak class="text-xs text-gray-500">{{ __('(not available here)') }}</span></span></label>
                            <img x-show="includeShot && shotUrl" x-cloak :src="shotUrl" alt="{{ __('Screenshot preview') }}" class="mt-2 max-h-40 rounded border border-gray-200">
                        </div>
                    </template>
                </div>

                <p x-show="error" x-cloak class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700" role="alert" x-text="error"></p>
                <div class="flex items-center gap-3">
                    <button type="submit" :disabled="sending" class="inline-flex min-h-11 items-center rounded-md bg-gray-900 px-5 text-sm font-semibold text-white hover:bg-gray-700 disabled:opacity-60"><span x-text="sending ? @js(__('Sending…')) : @js(__('Send'))"></span></button>
                    <button type="button" x-on:click="close()" class="inline-flex min-h-11 items-center px-3 text-sm text-gray-600 underline">{{ __('Cancel') }}</button>
                </div>
            </form>
        </dialog>
    </div>
@endif
