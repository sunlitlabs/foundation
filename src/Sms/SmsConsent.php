<?php

namespace Sunlit\Foundation\Sms;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * One phone number's permission to receive texts, with the evidence: where and how it was given,
 * the words the person agreed to, and a dated log of every request, confirmation and opt-out.
 *
 * @property int $id
 * @property string $phone
 * @property ConsentStatus $status
 * @property ConsentSource $source
 * @property ?string $owner_type
 * @property ?int $owner_id
 * @property ?int $requested_by_id
 * @property ?string $token
 * @property ?string $consent_text
 * @property ?string $ip
 * @property ?string $user_agent
 * @property ?Carbon $requested_at
 * @property ?Carbon $confirmed_at
 * @property ?Carbon $opted_out_at
 * @property ?string $confirmed_via
 * @property list<array{at: string, event: string, via?: string}> $log
 */
class SmsConsent extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['token'];

    public function getTable(): string
    {
        return (string) config('foundation.sms.table', 'sms_consents');
    }

    protected function casts(): array
    {
        return [
            'status' => ConsentStatus::class,
            'source' => ConsentSource::class,
            'requested_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'opted_out_at' => 'datetime',
            'log' => 'array',
        ];
    }

    /** The account or record the number belongs to (a user, a staff member...), if any. */
    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    public function isConfirmed(): bool
    {
        return $this->status === ConsentStatus::Confirmed;
    }

    public function isPending(): bool
    {
        return $this->status === ConsentStatus::Pending;
    }

    public function isOptedOut(): bool
    {
        return $this->status === ConsentStatus::OptedOut;
    }

    public static function forPhone(?string $phone): ?self
    {
        $phone = PhoneNumber::normalize($phone);

        return $phone ? static::query()->where('phone', $phone)->first() : null;
    }

    /** Add a dated entry to the evidence log (not saved). */
    /**
     * Whether they opted out by texting STOP (rather than switching texts off in the app). Only
     * texting START to the number turns texts back on then, whatever the app's checkbox says.
     */
    public function optedOutByText(): bool
    {
        return $this->isOptedOut() && (collect($this->log ?? [])->last(fn (array $entry) => ($entry['event'] ?? null) === 'opted out')['via'] ?? null) === 'sms';
    }

    public function record(string $event, ?string $via = null): static
    {
        $this->log = [...($this->log ?? []), array_filter(['at' => \Sunlit\Foundation\Support\Utc::iso(now()), 'event' => $event, 'via' => $via])];

        return $this;
    }
}
