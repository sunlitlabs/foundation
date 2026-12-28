<?php

namespace Sunlit\Foundation\Ai;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Sunlit\Foundation\Ai\Exceptions\AiOverLimit;
use Sunlit\Foundation\Ai\Exceptions\AiRateLimited;

/**
 * The usage record, and the gate in front of the provider. A request's possible cost is set
 * aside before it is sent and replaced by the real one afterwards, so calls running at the same
 * time can't all fit under a limit that only one of them fits. Costs are in millionths of a USD.
 * No prompt, file or reply is ever stored.
 */
class UsageLedger
{
    private const TABLE = 'foundation_ai_usage';

    public function __construct(private readonly AiSettings $settings) {}

    public function reserve(string $provider, string $model, ?string $person, ?string $tenant, ?AiLimit $tenantLimit, int $estimate): int
    {
        return DB::transaction(function () use ($provider, $model, $person, $tenant, $tenantLimit, $estimate): int {
            // Writing one row first makes every other reservation wait until this one commits.
            DB::table('foundation_ai_gate')->where('id', 1)->increment('ticks');

            $now = now('UTC');
            $month = $now->format('Y-m');

            $this->checkRate($now->copy()->subMinute()->format('Y-m-d H:i:s'), $person);

            $this->check('install', $this->billed($month), new AiLimit(null, $this->settings->limit('total_cost')), $estimate);

            if ($person !== null) {
                $limit = new AiLimit($this->int('person_requests'), $this->settings->limit('person_cost'));
                $this->check('person', $this->billed($month)->where('person', $person), $limit, $estimate);
            }

            if ($tenant !== null) {
                $limit = $tenantLimit ?? new AiLimit($this->int('tenant_requests'), $this->settings->limit('tenant_cost'));
                $this->check('tenant', $this->billed($month)->where('tenant', $tenant), $limit, $estimate);
            }

            return (int) DB::table(self::TABLE)->insertGetId([
                'month' => $month,
                'provider' => $provider,
                'model' => $model,
                'person' => $person,
                'tenant' => $tenant,
                'billed' => true,
                'ok' => false,
                'cost' => $estimate,
                'created_at' => $now->format('Y-m-d H:i:s'),
            ]);
        }, 5);
    }

    /** Replace the estimate with what happened. An unbilled failure costs and counts nothing. */
    public function settle(int $id, bool $ok, bool $billed, ?int $input = null, ?int $output = null, ?int $cost = null): void
    {
        DB::table(self::TABLE)->where('id', $id)->update(array_filter([
            'ok' => $ok,
            'billed' => $billed,
            'input_tokens' => $input,
            'output_tokens' => $output,
            'cost' => $billed ? $cost : 0,
        ], fn ($value) => $value !== null));
    }

    /** @return array{requests: int, cost: float} */
    public function total(string $month): array
    {
        return [
            'requests' => $this->billed($month)->count(),
            'cost' => $this->billed($month)->sum('cost') / 1_000_000,
        ];
    }

    /**
     * @param  'person'|'tenant'  $column
     * @return list<array{key: string, requests: int, cost: float}> the biggest spenders first
     */
    public function by(string $column, string $month, int $limit = 50): array
    {
        return $this->billed($month)->whereNotNull($column)
            ->groupBy($column)
            ->selectRaw("$column as subject, count(*) as requests, sum(cost) as spent")
            ->orderByDesc('spent')->limit($limit)->get()
            ->map(fn ($row) => ['key' => (string) $row->subject, 'requests' => (int) $row->requests, 'cost' => $row->spent / 1_000_000])
            ->all();
    }

    private function billed(string $month): Builder
    {
        return DB::table(self::TABLE)->where('month', $month)->where('billed', true);
    }

    private function int(string $name): ?int
    {
        $value = $this->settings->limit($name);

        return $value === null ? null : (int) $value;
    }

    private function checkRate(string $since, ?string $person): void
    {
        $recent = fn () => DB::table(self::TABLE)->where('created_at', '>', $since);
        $total = $this->int('total_per_minute');
        $each = $this->int('person_per_minute');

        if (($total !== null && $recent()->count() >= $total) || ($person !== null && $each !== null && $recent()->where('person', $person)->count() >= $each)) {
            throw new AiRateLimited(detail: 'This app\'s own requests-per-minute limit.');
        }
    }

    private function check(string $who, Builder $spent, AiLimit $limit, int $estimate): void
    {
        if ($limit->requests !== null && (clone $spent)->count() >= $limit->requests) {
            throw new AiOverLimit(detail: "The $who request limit for this month.");
        }

        if ($limit->cost !== null && (clone $spent)->sum('cost') + $estimate > (int) round($limit->cost * 1_000_000)) {
            throw new AiOverLimit(detail: "The $who spending limit for this month.");
        }
    }
}
