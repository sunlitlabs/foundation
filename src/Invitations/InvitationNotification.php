<?php

namespace Sunlit\Foundation\Invitations;

use Illuminate\Mail\Markdown;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;
use Sunlit\Foundation\Invitations\Contracts\AcceptsInvitations;
use Sunlit\Foundation\Invitations\Models\Invitation;
use Sunlit\Foundation\Registration\Registration;

/** The invitation email. */
class InvitationNotification extends Notification
{
    public function __construct(public readonly Invitation $invitation) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $claim = $this->invitation->isClaim();
        $lines = [app(Invitations::class)->words($this->invitation)];
        $action = $claim ? __('Choose your password') : __('Accept the invitation');
        $url = $this->invitation->url();

        $after = $this->invitation->expires_at
            ? [__('The link works once, until :date.', ['date' => $this->invitation->expires_at->toFormattedDateString()])]
            : [];

        // The HTML is the usual markdown mail. The plain text is written here: Laravel's own
        // plain-text layout opens with a bare "App: http://..." line that is not part of the message.
        return (new MailMessage)
            ->subject($this->subject())
            ->view([
                'html' => fn (array $data) => app(Markdown::class)->render('foundation::mail.invitation', array_merge($data, ['lines' => $lines, 'action' => $action, 'url' => $url, 'after' => $after])),
                'text' => fn () => new HtmlString(implode("\n\n", [...$lines, $action.': '.$url, ...$after])),
            ]);
    }

    /** "Ada invited you to Acme on Dispatch" when both are known, else the plainer wording. */
    public function subject(): string
    {
        $site = app(Registration::class)->name();

        if ($this->invitation->isClaim()) {
            return __('Your :site account', ['site' => $site]);
        }

        $subject = $this->invitation->subject;
        $where = $subject instanceof AcceptsInvitations ? $subject->invitationLabel() : null;
        $from = $this->invitation->inviter?->name;

        if ($from !== null && $where !== null) {
            return __(':from invited you to :where on :site', ['from' => $from, 'where' => $where, 'site' => $site]);
        }

        return __('You are invited to :site', ['site' => $site]);
    }
}
