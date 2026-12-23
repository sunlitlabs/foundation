<?php

namespace Sunlit\Foundation\Http\Controllers;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Sunlit\Foundation\Admin\Admins;
use Sunlit\Foundation\Invitations\Contracts\AcceptsInvitations;
use Sunlit\Foundation\Invitations\InvitationException;
use Sunlit\Foundation\Invitations\Invitations;
use Sunlit\Foundation\Invitations\Models\Invitation;
use Sunlit\Foundation\Sms\PhoneNumber;

/**
 * What <x-foundation::invite-someone /> posts to. It sits in any page of an app, so everything
 * goes back there, with its own messages (error bag and session keys) apart from the page's.
 */
class InviteSomeoneController extends Controller
{
    public const BAG = 'foundationInvite';

    public function __construct(private Invitations $invitations) {}

    /** What the form carries to say what people are invited into. Encrypted, so it cannot be made up. */
    public static function seal(?Model $subject): string
    {
        return Crypt::encryptString(json_encode($subject ? [$subject->getMorphClass(), (string) $subject->getKey()] : null));
    }

    public function store(Request $request, Admins $admins): RedirectResponse
    {
        $user = $request->user();
        $subject = $this->subject($request);
        abort_unless($this->invitations->mayInviteTo($user, $subject), 404);

        $data = $request->validateWithBag(self::BAG, [
            'invite_via' => ['required', Rule::in(['text', 'email', 'link', 'qr'])],
            'invite_name' => ['nullable', 'string', 'max:255'],
            'invite_choices' => ['nullable', 'array'],
            'invite_email' => ['exclude_unless:invite_via,email', 'required', 'email', 'max:255'],
            'invite_phone' => ['exclude_unless:invite_via,text', 'required', 'string', 'max:30', function (string $attribute, mixed $value, \Closure $fail): void {
                if (PhoneNumber::normalize((string) $value) === null) {
                    $fail(__('That does not look like a mobile number. Use 10 digits, or start with + and the country code.'));
                }
            }],
        ], [], ['invite_email' => __('email'), 'invite_phone' => __('mobile number'), 'invite_name' => __('name')]);

        $email = $data['invite_email'] ?? null;
        if ($subject === null && $email !== null && $admins->model()::query()->where('email', mb_strtolower($email))->exists()) {
            throw $this->error('invite_email', __('They already have an account.'));
        }

        try {
            $invitation = $this->invitations->invite($user, $subject, $data['invite_via'], [
                'name' => $data['invite_name'] ?? null,
                'email' => $email,
                'phone' => $data['invite_phone'] ?? null,
                'choices' => $data['invite_choices'] ?? [],
            ]);
        } catch (InvitationException $e) {
            throw $this->error('invite', $e->getMessage());
        }

        $said = match ($data['invite_via']) {
            'link' => __('The link is ready. Share it below.'),
            'qr' => __('The QR code is ready. Let them scan it with their phone camera.'),
            default => $this->describe($this->invitations->send($invitation)),
        };

        return $this->back($said)
            ->with('foundation_invitation', $invitation->getKey())
            ->with('foundation_invitation_qr', $data['invite_via'] === 'qr');
    }

    /** Send the same invitation again: nothing new is made or counted. */
    public function resend(Request $request, string $invitation): RedirectResponse
    {
        $model = $this->invitation($request, $invitation);

        return $this->back($this->describe($this->invitations->send($model)))->with('foundation_invitation', $model->getKey());
    }

    public function cancel(Request $request, string $invitation): RedirectResponse
    {
        $this->invitations->revoke($this->invitation($request, $invitation));

        return $this->back(__('Invitation cancelled. Its link no longer works.'));
    }

    /** Turn the reusable link on or off, or replace it. */
    public function code(Request $request): RedirectResponse
    {
        $subject = $this->subject($request);
        abort_unless($this->invitations->enabled() && $this->invitations->hasCode($subject)
            && $this->invitations->rules()->mayManageCode($request->user(), $subject), 404);

        $do = $request->validateWithBag(self::BAG, ['do' => ['required', Rule::in(['on', 'off', 'replace'])]])['do'];

        if ($do === 'replace') {
            $subject->regenerateJoinCode();

            return $this->back(__('The old link and code no longer work. Share the new ones.'));
        }

        $subject->setJoinsEnabled($do === 'on');

        return $this->back($do === 'on' ? __('The link for several people is on.') : __('The link for several people is off.'));
    }

    /** A usable invitation this person may handle: their own, one in the subject's list, or any for an admin. */
    private function invitation(Request $request, string $id): Invitation
    {
        $user = $request->user();
        $invitation = Invitation::query()->usable()->findOrFail($id);
        $subject = $this->subject($request);

        abort_unless($this->invitations->enabled() && (
            $this->invitations->manages($user)
            || ($invitation->inviter_id === (string) $user->getKey() && ! $invitation->isClaim())
            || ($subject !== null && $this->invitations->mayInviteTo($user, $subject)
                && $this->invitations->pending($user, $subject)->whereKey($invitation->getKey())->exists())
        ), 404);

        return $invitation;
    }

    private function subject(Request $request): ?Model
    {
        try {
            $sealed = json_decode(Crypt::decryptString((string) $request->input('subject')), true);
        } catch (DecryptException) {
            abort(404);
        }

        if ($sealed === null) {
            return null;
        }

        $class = Relation::getMorphedModel($sealed[0]) ?? $sealed[0];
        abort_unless(is_subclass_of($class, Model::class) && is_subclass_of($class, AcceptsInvitations::class), 404);

        return $class::query()->findOrFail($sealed[1]);
    }

    private function error(string $field, string $message): ValidationException
    {
        return ValidationException::withMessages([$field => $message])->errorBag(self::BAG);
    }

    private function back(string $said): RedirectResponse
    {
        return redirect()->back()->withFragment('invite-someone')->with('foundation_invite_status', $said);
    }

    /** @param  array{email: ?string, text: ?string}  $sent */
    private function describe(array $sent): string
    {
        return match (true) {
            $sent['text'] === 'waiting' => __('We texted them to ask if texts are OK. The invitation follows when they reply YES. Meanwhile you can share the link or QR code below.'),
            in_array('sent', $sent, true) => __('The invitation is on its way.'),
            $sent['email'] === 'failed' => __('The invitation is made, but the email could not be sent. Share the link below instead.'),
            $sent['text'] === 'failed' => __('The invitation is made, but that number cannot be texted from here. Share the link below instead.'),
            default => __('The invitation is made. Use "Text it" below to send it from your own phone.'),
        };
    }
}
