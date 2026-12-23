{{-- Every invite link opens this page: who invited you, to what, and what you can do about it. --}}
<x-dynamic-component component="foundation::layout" :title="__('Invitation')">
    <div class="card">
        @if (! $usable)
            <h1>{{ __('This link no longer works') }}</h1>
            <p>{{ __('It was used, cancelled or has run out. Ask the person who sent it for a new one.') }}</p>
            <p><a href="{{ $user || ! $login ? $home : route('login') }}">{{ $user || ! $login ? __('Go to :app', ['app' => config('app.name')]) : __('Log in') }}</a></p>
        @else
            <h1>{{ $headline }}</h1>
            @if ($chosen !== [])
                <p>{{ __('Invited as: :what', ['what' => implode(', ', $chosen)]) }}</p>
            @endif

            @if (session('invite_error'))
                <p role="alert"><strong>{{ session('invite_error') }}</strong></p>
            @endif

            @if ($wrongEmail)
                <p>{{ __('This invitation was sent to a different email address than the one you are signed in with (:email). Log out first, then open it again.', ['email' => $user->email]) }}</p>
                <p><a href="{{ $home }}">{{ __('Go to :app', ['app' => config('app.name')]) }}</a></p>
            @else
                @if ($user)
                    <p>{{ __('You are signed in as :name.', ['name' => $user->name]) }}</p>
                @elseif ($signup)
                    <p>{{ $guest ? __('Create an account or log in to accept, or go on without one. You can make an account later.') : __('Create an account to accept, or log in if you already have one.') }}</p>
                @elseif ($guest)
                    <p>{{ __('You do not need an account.') }}</p>
                @else
                    <p>{{ __('This link does not open a new account. Log in if you have one, or ask whoever runs this site for an invitation.') }}</p>
                @endif
                @if (! $user && $invitation?->email && ($signup || $login))
                    <p class="muted">{{ __('For an account, use the email address this invitation was sent to.') }}</p>
                @endif

                <form method="POST" action="{{ $action }}" class="foundation-answers">
                    @csrf
                    @if ($user)
                        <button type="submit" name="choice" value="accept">{{ __('Accept') }}</button>
                    @else
                        @if ($signup)
                            <button type="submit" name="choice" value="register">{{ __('Create an account') }}</button>
                        @endif
                        @if ($login)
                            <button type="submit" name="choice" value="login" @class(['secondary' => $signup])>{{ __('Log in') }}</button>
                        @endif
                        @if ($guest)
                            <button type="submit" name="choice" value="guest" @class(['secondary' => $signup || $login])>{{ __('Continue without an account') }}</button>
                        @endif
                    @endif
                </form>
                @if ($invitation?->expires_at)
                    <p class="muted">{{ \Sunlit\Foundation\Support\Time::sentence(__('This invitation can be used until :date.'), $invitation->expires_at, 'date') }}</p>
                @endif
            @endif
        @endif
    </div>
</x-dynamic-component>
