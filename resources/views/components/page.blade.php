{{--
    The width and padding of package screens inside the app's layout. Apps whose layout already
    pads its content set foundation.ui.page_class (for example 'max-w-5xl').
--}}
<x-foundation::actions-script />
<div {{ $attributes->merge(['class' => (string) config('foundation.ui.page_class', 'mx-auto max-w-5xl px-4 py-8 sm:px-6 lg:px-8')]) }}>
    {{ $slot }}
</div>
{{-- After the content, for the times in it. Harmless if the app's layout loads it too. --}}
@once('foundation-time-script')
<x-foundation::time-script :nonce="\Illuminate\Support\Facades\Vite::cspNonce()" />
@endonce
