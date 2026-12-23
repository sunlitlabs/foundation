<?php

namespace Sunlit\Foundation\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Sunlit\Foundation\Admin\Admins;
use Sunlit\Foundation\Invitations\Contracts\AcceptsInvitations;
use Sunlit\Foundation\Invitations\InvitationException;
use Sunlit\Foundation\Invitations\Invitations;
use Sunlit\Foundation\Invitations\Models\Invitation;
use Sunlit\Foundation\Invitations\PendingInvite;
use Sunlit\Foundation\Invitations\Signup;

/**
 * The link someone was sent. No sign-in needed. An invitation leads to sign-up or login; a link
 * for an account an admin already made lets its owner choose a password. With
 * `foundation.invitations.one_flow`, single-use and reusable links open the same landing page
 * first, and nothing happens until the visitor presses a button there.
 */
class InvitationLinkController extends Controller
{
    public function __construct(private Invitations $invitations) {}

    public function show(string $token): View|Response|RedirectResponse
    {
        $invitation = $this->invitations->find($token);

        if (! $invitation?->isClaim()) {
            if ($this->invitations->oneFlow()) {
                return $this->landing($invitation, $invitation?->subject, route('foundation.invite.answer', $token), $token);
            }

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

    /** The same page for a reusable link (a join code). */
    public function showCode(string $code): View|Response|RedirectResponse
    {
        if (! $this->invitations->oneFlow()) {
            return $this->invitations->followCode($code);
        }

        $subject = $this->invitations->findCode($code);

        return $this->landing(null, $subject, route('foundation.invite.code.answer', $code));
    }

    public function answer(Request $request, string $token): RedirectResponse
    {
        $invitation = $this->invitations->find($token);
        $back = redirect()->route('foundation.invite', $token);

        if (! $invitation || $invitation->isClaim() || $this->lost($invitation)) {
            return $back;
        }

        return $this->act($request, $invitation, $invitation->subject, $back, fn () => PendingInvite::remember($token, 'token'));
    }

    public function answerCode(Request $request, string $code): RedirectResponse
    {
        $subject = $this->invitations->findCode($code);
        $back = redirect()->route('foundation.invite.code', $code);

        return $subject ? $this->act($request, null, $subject, $back, fn () => PendingInvite::remember($code)) : $back;
    }

    /** What the visitor pressed on the landing page. */
    private function act(Request $request, ?Invitation $invitation, ?Model $subject, RedirectResponse $back, \Closure $remember): RedirectResponse
    {
        abort_unless($this->invitations->oneFlow(), 404);

        $choice = $request->validate(['choice' => ['required', Rule::in(['accept', 'register', 'login', 'guest'])]])['choice'];
        $user = $request->user();

        // Signed in (or out) in another tab since the page was opened: show it again as it is now.
        if (($choice === 'accept') !== ($user !== null)) {
            return $back;
        }

        try {
            if ($choice === 'accept') {
                $url = $invitation ? $this->invitations->accept($invitation, $user) : $this->invitations->acceptCode($subject, $user);

                return redirect()->to($url ?? $this->invitations->home())->with('status', __('Invitation accepted.'));
            }

            if ($choice === 'guest') {
                $url = $this->invitations->continueAsGuest($invitation, $subject);
                // They chose no account: a later login in this browser must not accept it for them.
                PendingInvite::forget('token');
                PendingInvite::forget();

                return redirect()->to($url);
            }
        } catch (InvitationException $e) {
            return $back->with('invite_error', $e->getMessage());
        }

        if (! Route::has($choice) || ($choice === 'register' && ! $this->opensSignup($invitation, $subject))) {
            return $back;
        }

        $remember();

        return redirect()->route($choice);
    }

    private function landing(?Invitation $invitation, ?Model $subject, string $action, ?string $token = null): Response|RedirectResponse
    {
        $user = Auth::user();

        if ($user && ! $invitation && $token !== null
            && Invitation::query()->where('token', $token)->where('accepted_by', (string) $user->getKey())->exists()) {
            return redirect()->to($this->invitations->home())->with('status', __('You have already accepted this invitation.'));
        }

        $usable = $invitation ? ! $this->lost($invitation) : $subject !== null;
        $place = $subject instanceof AcceptsInvitations ? $subject : null;

        return response()->view('foundation::invitations.landing', [
            'usable' => $usable,
            'invitation' => $invitation,
            'headline' => $usable ? $this->invitations->headline($invitation, $place) : null,
            'chosen' => $invitation?->data['chosen'] ?? [],
            'user' => $user,
            'wrongEmail' => $user && $invitation && ! $invitation->isForEmail((string) $user->email),
            'signup' => $usable && ! $user && Route::has('register') && $this->opensSignup($invitation, $subject),
            'login' => Route::has('login'),
            'guest' => $usable && ! $user && $this->invitations->allowsGuest($invitation, $subject),
            'action' => $action,
            'home' => $this->invitations->home(),
        ], $usable ? 200 : 410);
    }

    private function opensSignup(?Invitation $invitation, ?Model $subject): bool
    {
        return app(Signup::class)->allowed()
            || ($invitation ? $this->invitations->opensSignup($invitation) : $this->invitations->codeOpensSignup($subject));
    }

    /** What it led to has been deleted. */
    private function lost(Invitation $invitation): bool
    {
        return $invitation->subject_type !== null && $invitation->subject === null;
    }

    /** The account the link is for, while its password is still the one the link was made with. */
    private function account(Invitation $invitation): ?Model
    {
        $model = app(Admins::class)->model();
        $account = $model::query()->find($invitation->account_id);

        return $account && hash_equals((string) ($invitation->data['password'] ?? ''), sha1((string) $account->getAuthPassword())) ? $account : null;
    }
}
