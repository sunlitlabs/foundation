@props([
    // Where the stack sits. Apps with a bottom bar on phones move it up, for example
    // "inset-x-0 bottom-20 lg:bottom-6".
    'position' => 'inset-x-0 bottom-4 sm:bottom-6',
])

{{--
    Toasts: short messages that pop up and go away by themselves. Put this once in the layout
    (it needs Alpine, which Livewire and Breeze bring). Send one with the SendsToasts trait
    ($this->toast('Saved.')), Toast::flash() before a redirect, or a "toast" browser event
    with { message, tone, action: { label, url } }. Tones: success, error, warning, info.
    Errors stay twice as long; hovering or focusing a toast pauses it.
--}}
@php($pending = \Sunlit\Foundation\Support\Toast::pending())

<div {{ $attributes->merge(['class' => 'pointer-events-none fixed z-[80] flex flex-col items-center gap-2 px-4 '.$position]) }}
     role="region" aria-label="{{ __('Notifications') }}"
     x-data="{
        items: [],
        next: 1,
        push(toast) {
            if (! toast || ! toast.message) return;
            const item = { id: this.next++, message: String(toast.message), tone: toast.tone || 'success', action: toast.action || null, left: 0, started: 0, handle: null };
            this.items.push(item);
            this.start(item, item.tone === 'error' ? 9000 : 4500);
        },
        start(item, ms) {
            item.left = ms;
            item.started = Date.now();
            item.handle = setTimeout(() => this.close(item.id), ms);
        },
        pause(item) {
            clearTimeout(item.handle);
            item.left -= Date.now() - item.started;
        },
        resume(item) {
            this.start(item, Math.max(1500, item.left));
        },
        close(id) {
            this.items = this.items.filter((item) => item.id !== id);
        },
     }"
     x-init="@js($pending).forEach((toast) => push(toast))"
     x-on:toast.window="push(Array.isArray($event.detail) ? $event.detail[0] : $event.detail)">
    <template x-for="item in items" :key="item.id">
        <div x-data="{ shown: false }" x-init="$nextTick(() => shown = true)"
             :class="shown ? 'translate-y-0 opacity-100' : 'translate-y-2 opacity-0'"
             :role="item.tone === 'error' ? 'alert' : 'status'"
             x-on:mouseenter="pause(item)" x-on:mouseleave="resume(item)" x-on:focusin="pause(item)" x-on:focusout="resume(item)"
             class="pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-xl bg-gray-900 px-4 py-3 text-sm text-white shadow-2xl ring-1 ring-black/10 transition duration-200 ease-out motion-reduce:transition-none">
            <span class="mt-0.5 shrink-0" aria-hidden="true">
                <svg x-show="item.tone === 'success'" class="h-5 w-5 text-emerald-400" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.7-9.3a1 1 0 0 0-1.4-1.4L9 10.6 7.7 9.3a1 1 0 0 0-1.4 1.4l2 2a1 1 0 0 0 1.4 0l4-4Z" clip-rule="evenodd"/></svg>
                <svg x-show="item.tone === 'error'" class="h-5 w-5 text-red-400" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM9 6a1 1 0 1 1 2 0v4a1 1 0 1 1-2 0V6Zm1 9a1.25 1.25 0 1 0 0-2.5A1.25 1.25 0 0 0 10 15Z" clip-rule="evenodd"/></svg>
                <svg x-show="item.tone === 'warning'" class="h-5 w-5 text-amber-400" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M8.3 2.9a2 2 0 0 1 3.4 0l6 10.6A2 2 0 0 1 16 16.5H4a2 2 0 0 1-1.7-3l6-10.6ZM10 7a1 1 0 0 0-1 1v3a1 1 0 1 0 2 0V8a1 1 0 0 0-1-1Zm0 7.5a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" clip-rule="evenodd"/></svg>
                <svg x-show="item.tone === 'info'" class="h-5 w-5 text-sky-400" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm1-11a1 1 0 1 1-2 0 1 1 0 0 1 2 0Zm-2 2a1 1 0 0 0 0 2v3a1 1 0 0 0 1 1h1a1 1 0 1 0 0-2v-3a1 1 0 0 0-1-1H9Z" clip-rule="evenodd"/></svg>
            </span>
            <p class="min-w-0 flex-1 leading-snug" x-text="item.message"></p>
            <template x-if="item.action">
                <a :href="item.action.url" x-text="item.action.label" class="shrink-0 rounded-md px-2 py-0.5 font-semibold text-white underline-offset-2 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-white/60"></a>
            </template>
            <button type="button" x-on:click="close(item.id)" class="-me-1 shrink-0 rounded-md p-0.5 text-white/60 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-white/60" aria-label="{{ __('Dismiss') }}">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M5.3 5.3a1 1 0 0 1 1.4 0L10 8.6l3.3-3.3a1 1 0 1 1 1.4 1.4L11.4 10l3.3 3.3a1 1 0 0 1-1.4 1.4L10 11.4l-3.3 3.3a1 1 0 0 1-1.4-1.4L8.6 10 5.3 6.7a1 1 0 0 1 0-1.4Z"/></svg>
            </button>
        </div>
    </template>
</div>
