<?php

namespace Sunlit\Foundation\Invitations;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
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
        $site = app(Registration::class)->name();
        $claim = $this->invitation->isClaim();

        $mail = (new MailMessage)
            ->subject($claim ? __('Your :site account', ['site' => $site]) : __('You are invited to :site', ['site' => $site]))
            ->line(app(Invitations::class)->words($this->invitation))
            ->action($claim ? __('Choose your password') : __('Accept the invitation'), $this->invitation->url());

        if ($this->invitation->expires_at) {
            $mail->line(__('The link works once, until :date.', ['date' => $this->invitation->expires_at->toFormattedDateString()]));
        }

        return $mail;
    }
}
