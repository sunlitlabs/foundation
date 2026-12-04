<?php

namespace Sunlit\Foundation\Sms\Concerns;

use Sunlit\Foundation\Sms\Jobs\SyncSwitchboardContact;
use Sunlit\Foundation\Sms\PhoneNumber;
use Sunlit\Foundation\Sms\SmsConsent;
use Sunlit\Foundation\Sms\SwitchboardSetup;

/**
 * For a notifiable model (usually User) with a phone column. Gives it its consent record,
 * whether it can be texted, and the route SmsChannel uses. Change the column by setting
 * a $smsPhoneColumn property on the model.
 */
trait ReceivesTexts
{
    /** The number this person had before an unsaved change, so Switchboard can forget it. */
    protected ?string $smsPreviousPhone = null;

    public static function bootReceivesTexts(): void
    {
        static::updating(function ($model): void {
            $column = property_exists($model, 'smsPhoneColumn') ? $model->smsPhoneColumn : 'phone';
            $model->smsPreviousPhone = $model->isDirty($column) ? $model->getOriginal($column) : null;
        });

        // Only when something Switchboard is told about changed, not on every save.
        static::saved(function ($model): void {
            $column = property_exists($model, 'smsPhoneColumn') ? $model->smsPhoneColumn : 'phone';

            if ($model->wasChanged([$column, 'name', 'email'])) {
                $model->syncSmsContact();
            }
        });
    }

    /**
     * With SMS_DRIVER=switchboard, tell Switchboard this person's name next to their number (once
     * they agreed to texts), and forget a number they replaced. Runs by itself when their name,
     * email or number is saved; call it after changing them some other way.
     */
    public function syncSmsContact(): void
    {
        if (! SwitchboardSetup::enabled()) {
            return;
        }

        $previous = $this->smsPreviousPhone;
        $this->smsPreviousPhone = null;
        $phone = PhoneNumber::normalize($this->routeNotificationForSms());

        if ($previous && PhoneNumber::normalize($previous) !== $phone) {
            SyncSwitchboardContact::dispatch(PhoneNumber::normalize($previous) ?? $previous, forget: true);
        }

        if ($phone && $this->wantsText()) {
            SyncSwitchboardContact::dispatch($phone);
        }
    }

    /**
     * Their text message consent, when they gave a phone number.
     */
    public function smsConsent(): ?SmsConsent
    {
        $phone = $this->routeNotificationForSms();

        return $phone ? SmsConsent::forPhone($phone) : null;
    }

    /**
     * Whether they confirmed texts (replied YES or tapped the link), so notices can be texted.
     */
    public function wantsText(): bool
    {
        return (bool) $this->smsConsent()?->isConfirmed();
    }

    public function routeNotificationForSms(): ?string
    {
        return $this->getAttribute(property_exists($this, 'smsPhoneColumn') ? $this->smsPhoneColumn : 'phone');
    }
}
