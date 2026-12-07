<?php

namespace Sunlit\Foundation\Feedback;

use Illuminate\Notifications\Messages\MailMessage;
use Sunlit\Foundation\Notifications\AppNotification;

/**
 * One notification for everything feedback says to people: a new ticket (to the team), a reply or a
 * status change (to the person), an assignment or a mention (to a teammate). The kind is the switch
 * a person can turn off on the notification page.
 *
 * It is stored for the in-app list and pushed to devices like every foundation notification, and
 * e-mailed too when this is addressed to the person who wrote the ticket and the app sends real mail.
 */
class FeedbackNotification extends AppNotification
{
    public const NEW_TICKET = 'feedback_new';

    public const ACTIVITY = 'feedback_activity';

    public const ASSIGNED = 'feedback_assigned';

    public const MENTION = 'feedback_mention';

    public const REPLY = 'feedback_reply';

    public const STATUS = 'feedback_status';

    public function __construct(
        private readonly string $feedbackKind,
        private readonly string $heading,
        private readonly string $text,
        private readonly string $link,
        private readonly bool $mail = false,
    ) {}

    /**
     * What each kind is called on the notification page.
     *
     * @return array<string, string>
     */
    public static function kinds(): array
    {
        return [
            self::NEW_TICKET => 'New tickets for the team',
            self::ACTIVITY => 'Replies on tickets I handle',
            self::ASSIGNED => 'Tickets assigned to me',
            self::MENTION => 'When a teammate mentions me in a note',
            self::REPLY => 'Answers to my reports, ideas and questions',
            self::STATUS => 'Updates on ideas and reports I follow',
        ];
    }

    public function kind(): string
    {
        return $this->feedbackKind;
    }

    public function title(): string
    {
        return $this->heading;
    }

    public function body(): string
    {
        return $this->text;
    }

    public function url(): string
    {
        return $this->link;
    }

    protected function channels(object $notifiable): array
    {
        $channels = parent::channels($notifiable);

        if ($this->mail && $this->wantsMail($notifiable)) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->heading)
            ->line($this->text)
            ->action(__('Open it'), $this->link);
    }

    private function wantsMail(object $notifiable): bool
    {
        if (blank($notifiable->email ?? null)) {
            return false;
        }

        $setting = config('foundation.feedback.notify.mail');

        return $setting ?? ! in_array(config('mail.default'), ['log', 'array', null], true);
    }
}
