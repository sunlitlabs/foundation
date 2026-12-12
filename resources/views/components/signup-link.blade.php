{{-- On the login page: the way to a new account, only when this visitor may make one. --}}
@if (\Illuminate\Support\Facades\Route::has('register') && app(\Sunlit\Foundation\Invitations\Signup::class)->allowed())
    <p {{ $attributes->merge(['class' => 'mt-4 text-center text-sm text-gray-600']) }}>
        {{ __('New here?') }}
        <a href="{{ route('register') }}" class="font-medium underline">{{ __('Create an account') }}</a>
    </p>
@endif
