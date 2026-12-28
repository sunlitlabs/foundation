<?php

namespace Sunlit\Foundation\Ai;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Throwable;

/** What the Admin page shows about use: this and last month, and who used it. */
class AiUsage
{
    /** Warn at this share of the install-wide spending limit. */
    private const WARN = 0.8;

    public function __construct(private readonly AiSettings $settings, private readonly UsageLedger $ledger) {}

    public function nearCap(): bool
    {
        if (! AiSettings::enabled() || ! $this->settings->migrated() || ($cap = $this->settings->limit('total_cost')) === null) {
            return false;
        }

        return $this->ledger->total(now('UTC')->format('Y-m'))['cost'] >= $cap * self::WARN;
    }

    /** @return list<array{month: string, label: string, requests: int, cost: float, people: list<array<string, mixed>>, tenants: list<array<string, mixed>>}> */
    public function months(): array
    {
        $now = now('UTC')->startOfMonth();

        return array_map(function ($start) {
            $month = $start->format('Y-m');

            return ['month' => $month, 'label' => $start->translatedFormat('F Y')] + $this->ledger->total($month) + [
                'people' => array_map(fn ($row) => $row + ['name' => $this->personName($row['key'])], $this->ledger->by('person', $month)),
                'tenants' => array_map(fn ($row) => $row + ['name' => $this->tenantName($row['key'])], $this->ledger->by('tenant', $month)),
            ];
        }, [$now, $now->copy()->subMonth()]);
    }

    private function personName(string $key): string
    {
        $class = config('foundation.admin.user_model') ?: config('auth.providers.'.config('auth.guards.web.provider', 'users').'.model');

        return $this->nameOf($class, $key) ?? $key;
    }

    private function tenantName(string $key): string
    {
        [$type, $id] = array_pad(explode(':', $key, 2), 2, null);

        return $id === null ? $key : ($this->nameOf(Relation::getMorphedModel($type) ?? $type, $id) ?? $key);
    }

    private function nameOf(?string $class, string $id): ?string
    {
        if ($class === null || ! is_subclass_of($class, Model::class)) {
            return null;
        }

        try {
            $model = $class::query()->find($id);
        } catch (Throwable) {
            return null;
        }

        $name = $model?->getAttribute('name') ?? $model?->getAttribute('title') ?? $model?->getAttribute('email');

        return is_string($name) ? $name : null;
    }
}
