<x-dynamic-component :component="$layout" :title="$admin ? __('Invitations') : __('Invite someone')">
    <x-foundation::unsaved-changes />
    <x-foundation::page class="space-y-5">
        <div>
            @if ($admin)
                <a href="{{ route('foundation.admin') }}" class="inline-flex min-h-11 items-center gap-1 text-sm font-medium text-gray-500 hover:text-gray-800">
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M12.8 5.2a1 1 0 0 1 0 1.4L9.4 10l3.4 3.4a1 1 0 0 1-1.4 1.4L7.3 10.7a1 1 0 0 1 0-1.4l4.1-4.1a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                    {{ __('Admin') }}
                </a>
            @endif
            <x-foundation::page-header :title="$admin ? __('Invitations') : __('Invite someone')"
                :subtitle="$admin ? __('Everything that has been sent. Yours work whatever the sign-up setting is.') : __('Each link makes one account.')" class="!mb-0" />
        </div>

        <x-foundation::flash />

        @if ($service->oneFlow())
            <x-foundation::invite-someone :list="false" :title="$admin ? __('Invite someone') : __('Who is it for?')" />

            <x-foundation::card class="overflow-hidden">
                <ul class="divide-y divide-gray-100">
                    @php($sealed = \Sunlit\Foundation\Http\Controllers\InviteSomeoneController::seal(null))
                    @forelse ($invitations as $invitation)
                        @include('foundation::invitations.row', ['invitation' => $invitation, 'sealed' => $sealed])
                    @empty
                        <li class="px-4 py-10 text-center text-sm text-gray-500">{{ __('No invitations yet.') }}</li>
                    @endforelse
                </ul>
            </x-foundation::card>
        @else
        <x-foundation::card class="p-4 sm:p-6">
            @if ($remaining === 0)
                <p class="text-sm text-gray-600">{{ __('You have used all of your invitations. Withdraw one that has not been used to free it up.') }}</p>
            @else
                <form x-data x-unsaved method="POST" action="{{ route($admin ? 'foundation.admin.invitations.store' : 'foundation.invitations.store') }}" class="space-y-3">
                    @csrf
                    <p class="text-sm text-gray-600">
                        {{ __('Fill in what you know, or nothing at all to just make a link you can share.') }}
                        @if ($remaining !== null)
                            <span class="font-medium text-gray-900">{{ trans_choice('{1} 1 invitation left.|[2,*] :count invitations left.', $remaining, ['count' => $remaining]) }}</span>
                        @endif
                    </p>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <x-foundation::field name="name" :label="__('Name (optional)')" autocomplete="off" />
                        <x-foundation::field name="email" type="email" :label="__('Email (optional)')" autocomplete="off" />
                        <x-foundation::field name="phone" type="tel" :label="__('Mobile (optional)')" autocomplete="off" />
                    </div>
                    <div class="flex flex-wrap gap-x-5">
                        <label class="flex min-h-11 items-center gap-2 text-sm text-gray-700"><input type="checkbox" name="send_email" value="1" checked class="rounded border-gray-300"> {{ __('Send the email') }}</label>
                        @if ($texts)
                            <label class="flex min-h-11 items-center gap-2 text-sm text-gray-700"><input type="checkbox" name="send_text" value="1" checked class="rounded border-gray-300"> {{ __('Send the text (they are asked first)') }}</label>
                        @endif
                    </div>
                    <x-foundation::button type="submit">{{ __('Make invitation') }}</x-foundation::button>
                </form>
            @endif
        </x-foundation::card>

        <x-foundation::card class="overflow-hidden">
            <ul class="divide-y divide-gray-100">
                @forelse ($invitations as $invitation)
                    @php($status = $invitation->status())
                    @php($label = $invitation->name ?? $invitation->email ?? $invitation->phone ?? __('Anyone with the link'))
                    <li class="space-y-2 px-4 py-4 sm:px-6">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="min-w-0">
                                <p class="flex flex-wrap items-center gap-2 font-medium text-gray-900">
                                    <span class="truncate">{{ $label }}</span>
                                    <x-foundation::badge :tone="$status === 'pending' ? 'warning' : 'neutral'">{{ __(ucfirst($status)) }}</x-foundation::badge>
                                    @if ($invitation->text_pending_at)
                                        <x-foundation::badge tone="neutral">{{ __('Waiting for YES') }}</x-foundation::badge>
                                    @endif
                                </p>
                                <p class="text-sm text-gray-500">
                                    @if ($invitation->isClaim())
                                        {{ __('Password link for an added account') }} &middot;
                                    @endif
                                    @if ($invitation->subject instanceof \Sunlit\Foundation\Invitations\Contracts\AcceptsInvitations)
                                        {{ $invitation->subject->invitationLabel() }} &middot;
                                    @endif
                                    @if ($admin && $invitation->inviter)
                                        {{ __('From :name', ['name' => $invitation->inviter->name]) }} &middot;
                                    @endif
                                    <x-foundation::time :value="$invitation->created_at" format="date" />
                                    @if ($status === 'pending' && $invitation->expires_at)
                                        &middot; {{ \Sunlit\Foundation\Support\Time::sentence(__('expires :date'), $invitation->expires_at, 'date') }}
                                    @endif
                                </p>
                            </div>
                            @if ($status === 'pending')
                                <div class="flex items-center gap-3">
                                <button type="button" x-data="{ copied: false }" data-foundation-copy-link
                                        x-on:click="navigator.clipboard?.writeText({{ \Illuminate\Support\Js::from($invitation->url()) }}); copied = true; setTimeout(() => copied = false, 2000)"
                                        class="inline-flex min-h-11 items-center text-sm font-medium text-gray-600 hover:text-gray-900">
                                    <span x-show="! copied">{{ __('Copy link') }}</span><span x-show="copied" x-cloak role="status">{{ __('Copied') }}</span>
                                </button>
                                <form method="POST" action="{{ route($admin ? 'foundation.admin.invitations.destroy' : 'foundation.invitations.destroy', $invitation->getKey()) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="inline-flex min-h-11 items-center text-sm font-medium text-red-600 hover:text-red-800">{{ __('Withdraw') }}</button>
                                </form>
                                </div>
                            @endif
                        </div>
                        @if ($status === 'pending')
                            <details @if ((int) session('foundation_invitation') === $invitation->getKey()) open @endif>
                                <summary class="inline-flex min-h-11 cursor-pointer items-center text-sm font-medium text-gray-600 hover:text-gray-900">{{ __('Share the link') }}</summary>
                                <x-foundation::share-link class="mt-2" :url="$invitation->url()" :text="$service->words($invitation)" :email="$invitation->email" :phone="$invitation->phone" />
                            </details>
                        @endif
                    </li>
                @empty
                    <li class="px-4 py-10 text-center text-sm text-gray-500">{{ __('No invitations yet.') }}</li>
                @endforelse
            </ul>
        </x-foundation::card>
        @endif

        {{ $invitations->links() }}
    </x-foundation::page>
</x-dynamic-component>
