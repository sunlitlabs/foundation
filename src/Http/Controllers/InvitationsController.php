<?php

namespace Sunlit\Foundation\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Sunlit\Foundation\Admin\Admins;
use Sunlit\Foundation\Invitations\InvitationException;
use Sunlit\Foundation\Invitations\Invitations;
use Sunlit\Foundation\Invitations\Models\Invitation;
use Sunlit\Foundation\Sms\PhoneNumber;

/**
 * "Invite someone": a person's own invitations at /invitations, and everyone's at Admin →
 * Invitations (`people.manage`). The same page, scoped by the route.
 */
class InvitationsController extends Controller
{
    public function __construct(private Invitations $invitations) {}

    public function index(Request $request): View
    {
        $admin = $this->admin($request);
        $user = $request->user();

        $list = Invitation::query()->with(['inviter', 'subject'])
            ->when(! $admin, fn ($q) => $q->where('inviter_id', (string) $user->getKey())->whereNull('account_id'))
            ->latest('id')
            ->paginate(25);

        return view('foundation::invitations.index', [
            'layout' => $admin ? SystemAdminController::layout() : SystemAdminController::appLayout(),
            'admin' => $admin,
            'invitations' => $list,
            'service' => $this->invitations,
            'remaining' => $admin ? null : $this->invitations->remaining($user),
            'texts' => $this->invitations->canSendTexts(),
        ]);
    }

    public function store(Request $request, Admins $admins): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30', function (string $attribute, mixed $value, \Closure $fail): void {
                if (filled($value) && PhoneNumber::normalize($value) === null) {
                    $fail(__('That does not look like a mobile number. Use 10 digits, or start with + and the country code.'));
                }
            }],
        ]);

        $model = $admins->model();
        if (filled($data['email'] ?? null) && $model::query()->where('email', mb_strtolower($data['email']))->exists()) {
            throw ValidationException::withMessages(['email' => __('They already have an account.')]);
        }

        try {
            $invitation = $this->invitations->create($request->user(), $data);
        } catch (InvitationException $e) {
            throw ValidationException::withMessages(['email' => $e->getMessage()]);
        }

        $sent = $this->invitations->send($invitation, $request->boolean('send_email'), $request->boolean('send_text'));

        return redirect()->route($this->admin($request) ? 'foundation.admin.invitations' : 'foundation.invitations')
            ->with('status', $this->describe($sent))
            ->with('foundation_invitation', $invitation->getKey());
    }

    public function destroy(Request $request, string $invitation): RedirectResponse
    {
        $model = Invitation::query()->findOrFail($invitation);
        abort_unless($this->admin($request) || $model->inviter_id === (string) $request->user()->getKey(), 404);

        $this->invitations->revoke($model);

        return back()->with('status', __('Invitation withdrawn. Its link no longer works.'));
    }

    /** @param  array{email: ?string, text: ?string}  $sent */
    private function describe(array $sent): string
    {
        $parts = [__('Invitation made.')];

        if ($sent['email'] === 'sent') {
            $parts[] = __('The email is on its way.');
        } elseif ($sent['email'] === 'failed') {
            $parts[] = __('The email could not be sent; share the link instead.');
        }

        if ($sent['text'] === 'sent') {
            $parts[] = __('The text is on its way.');
        } elseif ($sent['text'] === 'waiting') {
            $parts[] = __('We texted them to ask if texts are OK; the link follows when they reply YES.');
        } elseif ($sent['text'] === 'failed') {
            $parts[] = __('That number cannot be texted from here; share the link instead.');
        }

        return implode(' ', $parts);
    }

    private function admin(Request $request): bool
    {
        $admin = str_starts_with((string) $request->route()->getName(), 'foundation.admin.');

        abort_unless($this->invitations->enabled() && ($admin ? $this->invitations->manages($request->user()) : $this->invitations->mayInvite($request->user())), 404);

        return $admin;
    }
}
