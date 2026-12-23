@props([
    // What people are invited into (a model with AcceptsInvitations), or null for the site.
    'subject' => null,
    'title' => __('Invite someone'),
    // The pending list under the form. False when the page shows its own.
    'list' => true,
    // The address of the reusable link, when the app has a shorter one than foundation's.
    'codeUrl' => null,
])

{{--
    Inviting someone: a name, the app's choices, and how to hand it over. Text, email, link and QR
    all make the same invitation. Below it the invitations still waiting and, for a subject with a
    join code, one link for several people. Shows nothing to someone who may not invite here.
--}}
@php
    $service = app(\Sunlit\Foundation\Invitations\Invitations::class);
    $controller = \Sunlit\Foundation\Http\Controllers\InviteSomeoneController::class;
    $user = auth()->user();
    $may = $service->mayInviteTo($user, $subject);
@endphp
@if ($may)
    @php
        // From the session: inside a Livewire component $errors holds only that component's own.
        $bag = session('errors') instanceof \Illuminate\Support\ViewErrorBag ? session('errors')->getBag($controller::BAG) : new \Illuminate\Support\MessageBag;
        $old = fn (string $key, $default = null) => $bag->isNotEmpty() ? old($key, $default) : $default;
        $sealed = $controller::seal($subject);
        $remaining = $subject === null ? $service->remaining($user) : null;
        $via = $old('invite_via', 'text');
        $select = 'mt-1 block min-h-11 w-full rounded-md border-gray-300 shadow-sm focus:border-gray-500 focus:ring-gray-500';
        $code = $service->hasCode($subject) && $service->rules()->mayManageCode($user, $subject);
    @endphp
    <x-foundation::actions-script />
    <div id="invite-someone" {{ $attributes->merge(['class' => 'space-y-5']) }}>
        <x-foundation::card class="space-y-3 p-4 sm:p-6">
            <h2 class="font-semibold text-gray-900">{{ $title }}</h2>

            @if (session('foundation_invite_status'))
                <p class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800" role="status">{{ session('foundation_invite_status') }}</p>
            @endif

            @if ($remaining === 0)
                <p class="text-sm text-gray-600">{{ __('You have used all of your invitations. Cancel one that has not been used to free it up.') }}</p>
            @else
                <form method="POST" action="{{ route('foundation.invitations.invite') }}" class="space-y-4" x-data="{ via: {{ \Illuminate\Support\Js::from($via) }} }" x-unsaved>
                    @csrf
                    <input type="hidden" name="subject" value="{{ $sealed }}">

                    @if ($bag->has('invite'))
                        <p class="text-sm text-red-600" role="alert">{{ $bag->first('invite') }}</p>
                    @endif
                    @if ($remaining !== null)
                        <p class="text-sm font-medium text-gray-900">{{ trans_choice('{1} 1 invitation left.|[2,*] :count invitations left.', $remaining, ['count' => $remaining]) }}</p>
                    @endif

                    <div>
                        <label for="invite_name" class="block text-sm font-medium text-gray-700">{{ __('Name (optional)') }}</label>
                        <x-foundation::input id="invite_name" name="invite_name" type="text" maxlength="255" autocomplete="off" :value="$old('invite_name')" class="mt-1 block w-full" />
                        @if ($bag->has('invite_name'))
                            <p class="mt-1 text-sm text-red-600">{{ $bag->first('invite_name') }}</p>
                        @endif
                    </div>

                    @foreach ($service->rules()->choices($user, $subject) as $choice)
                        @php($picked = (string) $old('invite_choices.'.$choice->name, $choice->default))
                        <div>
                            <label for="invite_choice_{{ $choice->name }}" class="block text-sm font-medium text-gray-700">{{ $choice->label }}</label>
                            <select id="invite_choice_{{ $choice->name }}" name="invite_choices[{{ $choice->name }}]" class="{{ $select }}" @required($choice->required)>
                                @if (! $choice->required || $choice->default === null)
                                    <option value="">{{ $choice->required ? __('Choose one') : __('None') }}</option>
                                @endif
                                @foreach ($choice->options as $value => $label)
                                    <option value="{{ $value }}" @selected($picked === (string) $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach

                    <fieldset>
                        <legend class="block text-sm font-medium text-gray-700">{{ __('How will you send it?') }}</legend>
                        <div class="mt-1 grid grid-cols-2 gap-2 sm:grid-cols-4">
                            @foreach (['text' => __('Text'), 'email' => __('Email'), 'link' => __('Link'), 'qr' => __('QR code')] as $value => $label)
                                <x-foundation::choice name="invite_via" :value="$value" :label="$label" :checked="$via === $value" x-model="via" />
                            @endforeach
                        </div>
                    </fieldset>

                    <div x-show="via === 'text'" @if ($via !== 'text') x-cloak @endif>
                        <label for="invite_phone" class="block text-sm font-medium text-gray-700">{{ __('Mobile number') }}</label>
                        <x-foundation::input id="invite_phone" name="invite_phone" type="tel" autocomplete="off" :value="$old('invite_phone')" class="mt-1 block w-full" />
                        @if ($bag->has('invite_phone'))
                            <p class="mt-1 text-sm text-red-600">{{ $bag->first('invite_phone') }}</p>
                        @endif
                        <p class="mt-1 text-xs text-gray-500">{{ $service->canSendTexts() ? __('The first text asks them to reply YES; the invitation follows.') : __('You send the text from your own phone in the next step.') }}</p>
                    </div>
                    <div x-show="via === 'email'" @if ($via !== 'email') x-cloak @endif>
                        <label for="invite_email" class="block text-sm font-medium text-gray-700">{{ __('Email') }}</label>
                        <x-foundation::input id="invite_email" name="invite_email" type="email" autocomplete="off" :value="$old('invite_email')" class="mt-1 block w-full" />
                        @if ($bag->has('invite_email'))
                            <p class="mt-1 text-sm text-red-600">{{ $bag->first('invite_email') }}</p>
                        @endif
                    </div>

                    <x-foundation::button type="submit">{{ __('Invite') }}</x-foundation::button>
                </form>
            @endif
        </x-foundation::card>

        @if ($list)
            <x-foundation::card class="overflow-hidden">
                <h2 class="px-4 pt-4 font-semibold text-gray-900 sm:px-6">{{ __('Waiting for an answer') }}</h2>
                <ul class="divide-y divide-gray-100">
                    @forelse ($service->pending($user, $subject)->with(['inviter', 'subject'])->latest('id')->limit(100)->get() as $invitation)
                        @include('foundation::invitations.row', ['invitation' => $invitation, 'sealed' => $sealed, 'inList' => $subject])
                    @empty
                        <li class="px-4 py-10 text-center text-sm text-gray-500">{{ __('No invitations waiting.') }}</li>
                    @endforelse
                </ul>
            </x-foundation::card>
        @endif

        @if ($code)
            @php($on = $subject->joinsEnabled())
            @php($value = $subject->getAttribute($subject->joinCodeColumn()))
            <x-foundation::card class="p-4 sm:p-6">
                <x-foundation::invite-card :url="$codeUrl ?? route('foundation.invite.code', $value)" :code="$value" :enabled="$on" :title="__('One link for several people')">
                    {{ $on ? __('Anyone with this link or QR code can join, until you turn it off or replace it. It never makes anyone an admin.') : __('This link is off, so nobody can join with it.') }}
                    <x-slot:actions>
                        <form method="POST" action="{{ route('foundation.invitations.code') }}" @if ($on) data-foundation-confirm="{{ __('Turn this link off? Nobody can join with it until you turn it on again.') }}" @endif>
                            @csrf
                            <input type="hidden" name="subject" value="{{ $sealed }}">
                            <input type="hidden" name="do" value="{{ $on ? 'off' : 'on' }}">
                            <x-foundation::button type="submit" variant="secondary">{{ $on ? __('Turn off') : __('Turn on') }}</x-foundation::button>
                        </form>
                        @if ($on)
                            <form method="POST" action="{{ route('foundation.invitations.code') }}" data-foundation-confirm="{{ __('Replace this link? The old link, code and QR code stop working.') }}">
                                @csrf
                                <input type="hidden" name="subject" value="{{ $sealed }}">
                                <input type="hidden" name="do" value="replace">
                                <x-foundation::button type="submit" variant="secondary">{{ __('Replace') }}</x-foundation::button>
                            </form>
                        @endif
                    </x-slot:actions>
                </x-foundation::invite-card>
            </x-foundation::card>
        @endif
    </div>
@endif
