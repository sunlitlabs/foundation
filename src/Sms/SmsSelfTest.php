<?php

namespace Sunlit\Foundation\Sms;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * The bookkeeping behind System > Texting: an admin sends a test text to a number that agreed, asks
 * its owner to reply TEST, and the page shows when the reply came back. It also remembers the last
 * time the provider called the app (a reply or a consent change), so "is anything arriving at all?"
 * has an answer. Kept in the cache, for a few hours at most; nothing here is consent evidence.
 */
final class SmsSelfTest
{
    public const KEYWORD = 'TEST';

    /** Marks the test text, so the reply can be recognised (and the listener ended) wherever it comes back. */
    public const REFERENCE = 'foundation.selftest';

    private const HOURS = 3;

    /**
     * What a provider that routes replies (Switchboard) should listen for after the test text: only the
     * word TEST, and only as long as the test is remembered. Not every reply for days.
     *
     * @return array<string, mixed>
     */
    public static function listenSpec(): array
    {
        return ['type' => 'keyword', 'keyword' => self::KEYWORD, 'expiry' => 'at', 'ttl_seconds' => self::HOURS * 3600];
    }

    public static function begin(string $phone): void
    {
        Cache::put(self::key($phone), ['sent_at' => \Sunlit\Foundation\Support\Utc::iso(now()), 'replied_at' => null], now()->addHours(self::HOURS));
    }

    /** @return array{sent_at: string, replied_at: ?string}|null */
    public static function state(string $phone): ?array
    {
        $state = Cache::get(self::key($phone));

        return is_array($state) ? $state : null;
    }

    /**
     * A reply of TEST from a number being tested: remember it and answer. Null for anything else,
     * so a stray TEST from someone who was never tested stays unclaimed.
     */
    public static function claims(InboundMessage $message, SmsConsent $consent): ?string
    {
        $state = self::state($consent->phone);

        if ($state === null) {
            return null;
        }

        Cache::put(self::key($consent->phone), ['replied_at' => \Sunlit\Foundation\Support\Utc::iso(now())] + $state, now()->addHours(self::HOURS));

        return app(Sms::class)->message('selftest_reply');
    }

    /** The provider called the app: a "text" (a reply) or an "event" (a consent change). */
    public static function received(string $kind): void
    {
        Cache::put('foundation.sms.last_inbound', ['at' => \Sunlit\Foundation\Support\Utc::iso(now()), 'kind' => $kind], now()->addDays(30));
    }

    /** @return array{at: Carbon, kind: string}|null */
    public static function lastReceived(): ?array
    {
        $last = Cache::get('foundation.sms.last_inbound');

        return is_array($last) ? ['at' => Carbon::parse($last['at']), 'kind' => (string) $last['kind']] : null;
    }

    private static function key(string $phone): string
    {
        return 'foundation.sms.selftest.'.$phone;
    }
}
