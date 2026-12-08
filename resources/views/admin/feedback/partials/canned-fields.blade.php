<label class="block text-sm font-medium text-gray-700">{{ __('Title') }}
    <x-foundation::input name="title" :value="$reply?->title" required maxlength="120" class="mt-1 block w-full" /></label>
<label class="block text-sm font-medium text-gray-700">{{ __('Reply') }}
    <textarea name="body" rows="5" required maxlength="5000" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">{{ $reply?->body }}</textarea></label>
<label class="block text-sm font-medium text-gray-700">{{ __('For') }}
    <select name="type" class="mt-1 block min-h-11 w-full rounded-md border-gray-300 text-sm shadow-sm">
        <option value="">{{ __('Everything') }}</option>
        @foreach (app(\Sunlit\Foundation\Feedback\Feedback::class)->types() as $key => $t) <option value="{{ $key }}" @selected($reply?->type === $key)>{{ app(\Sunlit\Foundation\Feedback\Feedback::class)->typePlural($key) }}</option> @endforeach
    </select></label>
