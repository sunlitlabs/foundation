<?php

namespace Sunlit\Foundation\Sms\Concerns;

use Sunlit\Foundation\Sms\SmsConsent;

/**
 * For a notifiable model (usually User) with a phone column. Gives it its consent record,
 * whether it can be texted, and the route SmsChannel uses. Change the column by setting
 * a $smsPhoneColumn property on the model.
 */
trait ReceivesTexts
{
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
