<x-dynamic-component component="foundation::layout" :title="__('Choose your password')">
    <style @if ($nonce = \Illuminate\Support\Facades\Vite::cspNonce()) nonce="{{ $nonce }}" @endif>input[type=password] { font: inherit; width: 100%; max-width: 20rem; padding: .6rem; border: 1px solid var(--line); border-radius: 8px; }</style>
    <div class="card">
        <h1>{{ __('Welcome, :name', ['name' => $account->name]) }}</h1>
        @if ($other)
            <p>{{ __('This link is for another account. Log out first, then open it again.') }}</p>
        @else
            <p>{{ __('Your account (:email) is ready. Choose a password to finish.', ['email' => $account->email]) }}</p>
            <form method="POST" action="{{ route('foundation.invite.claim', $invitation->token) }}">
                @csrf
                <p><label for="password">{{ __('Password') }}</label><br><input id="password" type="password" name="password" required autocomplete="new-password"></p>
                <p><label for="password_confirmation">{{ __('Confirm password') }}</label><br><input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password"></p>
                @error('password')<p role="alert">{{ $message }}</p>@enderror
                <button type="submit">{{ __('Save and log in') }}</button>
            </form>
        @endif
    </div>
</x-dynamic-component>
