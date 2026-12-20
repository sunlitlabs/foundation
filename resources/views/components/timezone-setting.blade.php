@props(['action' => null, 'nonce' => null])

{{--
    A time zone preference for the app's settings page. A plain select inside a form (works without
    JS); with JS a search box filters the list. Needs the HasTimezone trait and the users.timezone
    column. Posts to the package route unless `action` is given (it must accept a `timezone` field).
    Pass nonce="..." when the app uses a CSP nonce.
--}}
@php
    use Sunlit\Foundation\Support\Timezone;

    $user = auth()->user();
    $saved = $user && method_exists($user, 'timezone') ? $user->timezone() : null;
    $selected = old('timezone', $saved ?? '');
    $inEffect = Timezone::current();
    $id = 'timezone-'.\Illuminate\Support\Str::random(6);
    $how = ['saved' => __('your saved setting'), 'browser' => __("your browser's setting"), 'default' => __('the default, until your browser reports its zone')][Timezone::source()];
@endphp

<form method="POST" action="{{ $action ?? route('foundation.timezone.update') }}" x-data x-unsaved {{ $attributes }}>
    @csrf
    @method('PUT')

    <label for="{{ $id }}" class="block text-sm font-medium text-gray-700">{{ __('Time zone') }}</label>

    <input type="search" id="{{ $id }}-search" hidden data-timezone-search data-unsaved-ignore autocomplete="off"
           class="mt-1 block w-full rounded-md border-gray-300 text-sm"
           placeholder="{{ __('Search time zones') }}" aria-label="{{ __('Search time zones') }}" aria-controls="{{ $id }}">

    <select id="{{ $id }}" name="timezone" aria-describedby="{{ $id }}-now" class="mt-1 block w-full rounded-md border-gray-300 text-sm">
        <option value="" @selected($selected === '')>{{ __("Use my browser's setting") }}</option>
        <option value="UTC" @selected($selected === 'UTC')>UTC</option>
        @foreach (Timezone::grouped() as $region => $zones)
            <optgroup label="{{ $region }}">
                @foreach ($zones as $zone)
                    <option value="{{ $zone }}" @selected($selected === $zone)>{{ str_replace('_', ' ', substr($zone, strlen($region) + 1)) }} ({{ Timezone::offset($zone) }})</option>
                @endforeach
            </optgroup>
        @endforeach
    </select>

    @error('timezone')
        <p class="mt-1 text-sm text-red-600" role="alert">{{ $message }}</p>
    @enderror

    <p id="{{ $id }}-now" class="mt-1 text-xs text-gray-500" aria-live="polite">
        {{ __('In effect: :zone (:offset), from :how.', ['zone' => $inEffect, 'offset' => Timezone::offset($inEffect), 'how' => $how]) }}
    </p>

    <button type="submit" class="mt-3 rounded-md bg-gray-900 px-3 py-1.5 text-sm font-medium text-white">{{ __('Save') }}</button>

    <script @if (isset($nonce)) nonce="{{ $nonce }}" @endif>
        (function () {
            var search = document.getElementById('{{ $id }}-search');
            var select = document.getElementById('{{ $id }}');
            if (!search || !select) { return; }
            search.hidden = false;
            search.addEventListener('input', function () {
                var q = search.value.toLowerCase().trim();
                Array.prototype.forEach.call(select.querySelectorAll('option'), function (o) {
                    var text = ((o.parentNode.label || '') + ' ' + o.textContent + ' ' + o.value).toLowerCase();
                    var show = q === '' || o.selected || text.indexOf(q) !== -1;
                    o.hidden = !show; o.disabled = !show && !o.selected;
                });
                Array.prototype.forEach.call(select.querySelectorAll('optgroup'), function (g) {
                    g.hidden = !g.querySelector('option:not([hidden])');
                });
            });
        })();
    </script>
</form>
