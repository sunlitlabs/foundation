<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Sunlit\Foundation\Ai\Ai;
use Sunlit\Foundation\Ai\AiLimit;
use Sunlit\Foundation\Ai\AiSettings;
use Sunlit\Foundation\Ai\Exceptions\AiOverLimit;
use Sunlit\Foundation\Ai\Exceptions\AiRateLimited;

class AiLimitsTest extends AiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->choose();
    }

    private function answers(): void
    {
        Http::fake(['*' => Http::response($this->response('anthropic', 'OK'))]);
    }

    private function limits(array $limits): void
    {
        app(AiSettings::class)->setLimits($limits);
    }

    private function ask(mixed $person = null, mixed $tenant = null): string
    {
        return app(Ai::class)->ask('Hi', person: $person, tenant: $tenant)->text;
    }

    public function test_request_limits_apply_per_person_and_tenant_for_the_utc_month(): void
    {
        $this->answers();
        $this->travelTo('2026-12-31 23:30:00');
        $this->limits(['person_requests' => 1, 'tenant_requests' => 2]);

        $this->ask(1, 'household:1');
        $this->assertThrows(fn () => $this->ask(1, 'household:1'), AiOverLimit::class);
        $this->ask(2, 'household:1');
        $this->assertThrows(fn () => $this->ask(3, 'household:1'), AiOverLimit::class);
        $this->ask(3, 'household:2');

        $this->travelTo('2027-01-01 00:00:01');
        $this->ask(1, 'household:1');
        Http::assertSentCount(4);
    }

    public function test_an_app_can_give_a_tenant_its_own_limit(): void
    {
        $this->answers();
        $this->limits(['tenant_requests' => 1]);
        app(Ai::class)->tenantLimitUsing(fn ($tenant) => $tenant === 'paid' ? new AiLimit(requests: 2) : null);

        $this->ask(tenant: 'paid');
        $this->ask(tenant: 'paid');
        $this->assertThrows(fn () => $this->ask(tenant: 'paid'), AiOverLimit::class);
        $this->ask(tenant: 'free');
        $this->assertThrows(fn () => $this->ask(tenant: 'free'), AiOverLimit::class);
    }

    public function test_the_spending_cap_allows_for_the_possible_cost_and_sends_nothing_when_refused(): void
    {
        $this->answers();
        // 4096 output tokens of Sonnet alone could cost about $0.04, though a real call costs $0.004.
        $this->limits(['total_cost' => 0.03]);

        $this->assertThrows(fn () => $this->ask(), AiOverLimit::class);
        Http::assertNothingSent();

        $this->limits(['total_cost' => 0.05]);
        $this->ask();
        $this->assertSame(4000, (int) DB::table('foundation_ai_usage')->value('cost'), 'the estimate is replaced by the real cost');
    }

    public function test_a_call_still_running_holds_its_share_of_the_cap(): void
    {
        $this->limits(['total_cost' => 0.07]);
        $second = null;
        Http::fake(function () use (&$second) {
            try {
                $this->ask();
                $second = 'sent';
            } catch (AiOverLimit) {
                $second = 'refused';
            }

            return Http::response($this->response('anthropic', 'OK'));
        });

        $this->ask();

        $this->assertSame('refused', $second);
        Http::assertSentCount(1);
    }

    public function test_requests_a_minute_are_limited(): void
    {
        $this->answers();
        $this->limits(['person_per_minute' => 2, 'total_per_minute' => 3]);

        $this->ask(1);
        $this->ask(1);
        $this->assertThrows(fn () => $this->ask(1), AiRateLimited::class);
        $this->ask(2);
        $this->assertThrows(fn () => $this->ask(3), AiRateLimited::class);

        $this->travel(61)->seconds();
        $this->ask(1);
    }

    public function test_the_signed_in_user_is_the_person_when_none_is_given(): void
    {
        $this->answers();
        $user = $this->makeUser();
        $this->actingAs($user);

        $this->ask();

        $this->assertSame((string) $user->id, DB::table('foundation_ai_usage')->value('person'));
    }
}
