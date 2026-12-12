<?php

namespace Sunlit\Foundation\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Sunlit\Foundation\Admin\Admins;
use Sunlit\Foundation\Invitations\InvitationException;
use Sunlit\Foundation\Invitations\Invitations;
use Sunlit\Foundation\Invitations\Models\Invitation;

/**
 * The link someone was sent. No sign-in needed. An invitation leads to sign-up or login; a link
 * for an account an admin already made lets its owner choose a password.
 */
class InvitationLinkController extends Controller
{
    public function __construct(private Invitations $invitations) {}

    public function show(string $token): View|RedirectResponse
    {
        $invitation = $this->invitations->find($token);

        if (! $invitation?->isClaim()) {
            return $this->invitations->follow($token);
        }

        $account = $this->account($invitation);

        if (! $account) {
            return redirect()->route('login')->with('status', InvitationException::unusable()->getMessage());
        }

        return view('foundation::invitations.claim', ['invitation' => $invitation, 'account' => $account, 'other' => Auth::check() && ! Auth::user()->is($account)]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $invitation = $this->invitations->find($token);
        $account = $invitation?->isClaim() ? $this->account($invitation) : null;

        abort_unless($account, 404);
        abort_if(Auth::check() && ! Auth::user()->is($account), 403);

        $data = $request->validate(['password' => ['required', 'string', 'confirmed', Password::defaults()]]);

        $account->forceFill(['password' => Hash::make($data['password'])]);
        if (Schema::hasColumn($account->getTable(), 'email_verified_at') && $account->email_verified_at === null) {
            $account->forceFill(['email_verified_at' => now()]);
        }
        $account->save();
        $invitation->forceFill(['accepted_at' => now(), 'accepted_by' => (string) $account->getKey()])->save();

        Auth::login($account);
        $request->session()->regenerate();

        return redirect()->to($this->invitations->home());
    }

    /** The account the link is for, while its password is still the one the link was made with. */
    private function account(Invitation $invitation): ?Model
    {
        $model = app(Admins::class)->model();
        $account = $model::query()->find($invitation->account_id);

        return $account && hash_equals((string) ($invitation->data['password'] ?? ''), sha1((string) $account->getAuthPassword())) ? $account : null;
    }
}
