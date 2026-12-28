<?php

namespace Sunlit\Foundation\Ai;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Sunlit\Foundation\Ai\Providers\Anthropic;
use Sunlit\Foundation\Ai\Providers\Gemini;
use Sunlit\Foundation\Ai\Providers\OpenAi;
use Sunlit\Foundation\Ai\Providers\Provider;
use Sunlit\Foundation\Settings\SettingsStore;
use Throwable;

/**
 * What an admin saved on Admin → AI providers, in the settings table: the keys (encrypted), the
 * one active provider and model, prices for models not on the list, and the limits.
 */
class AiSettings
{
    public const PROVIDERS = ['anthropic' => Anthropic::class, 'openai' => OpenAi::class, 'gemini' => Gemini::class];

    /** Limits an admin may set, with their config fallbacks under foundation.ai.limits. */
    public const LIMITS = ['total_cost', 'person_requests', 'person_cost', 'tenant_requests', 'tenant_cost', 'person_per_minute', 'total_per_minute', 'max_file_mb', 'max_request_mb'];

    public static function enabled(): bool
    {
        return (bool) config('foundation.ai.enabled');
    }

    /** Whether there is somewhere to keep settings and usage. */
    public function migrated(): bool
    {
        try {
            return Schema::hasTable((string) config('foundation.settings.table', 'settings')) && Schema::hasTable('foundation_ai_usage');
        } catch (Throwable) {
            return false;
        }
    }

    public function provider(string $name): Provider
    {
        return app(self::PROVIDERS[$name]);
    }

    /** @return array{0: string|null, 1: string|null} the active provider and model */
    public function active(): array
    {
        $active = $this->read('ai.active');
        $provider = $active['provider'] ?? null;

        return isset(self::PROVIDERS[$provider]) ? [$provider, $active['model'] ?? null] : [null, null];
    }

    public function choose(string $provider, string $model): void
    {
        $this->write('ai.active', compact('provider', 'model'));
    }

    public function key(string $provider): ?string
    {
        $stored = $this->store()->get('ai.key.'.$provider);

        if (! is_string($stored) || $stored === '') {
            return null;
        }

        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException) {
            return null; // the app key changed: treat as not set
        }
    }

    public function setKey(string $provider, ?string $key): void
    {
        $key === null
            ? $this->store()->forget('ai.key.'.$provider)
            : $this->store()->set('ai.key.'.$provider, Crypt::encryptString($key));
    }

    /** @return array<string, array{label: string, input: float|int, output: float|int, over?: array<int, float|int>}> */
    public function suggested(string $provider): array
    {
        return (array) config('foundation.ai.models.'.$provider, []);
    }

    /**
     * USD per million tokens: what an admin entered, else the listed price. Null when unknown,
     * and then the model is not used (a cost limit could not hold).
     *
     * @return array{input: float, output: float, over?: array<int, float|int>}|null
     */
    public function price(string $provider, string $model): ?array
    {
        $own = $this->read('ai.prices')[$provider.'|'.$model] ?? null;
        $price = $own ?? ($this->suggested($provider)[$model] ?? null);

        return isset($price['input'], $price['output']) && $price['input'] > 0 && $price['output'] > 0 ? $price : null;
    }

    /** @return array{input: float, output: float}|null */
    public function ownPrice(string $provider, string $model): ?array
    {
        return $this->read('ai.prices')[$provider.'|'.$model] ?? null;
    }

    public function setPrice(string $provider, string $model, ?float $input, ?float $output): void
    {
        $prices = $this->read('ai.prices');

        if ($input === null || $output === null) {
            unset($prices[$provider.'|'.$model]);
        } else {
            $prices[$provider.'|'.$model] = compact('input', 'output');
        }

        $this->write('ai.prices', $prices);
    }

    public function limit(string $name): int|float|null
    {
        $saved = $this->read('ai.limits');

        return $saved[$name] ?? config('foundation.ai.limits.'.$name);
    }

    /** @param  array<string, int|float|null>  $limits  null goes back to the default */
    public function setLimits(array $limits): void
    {
        $this->write('ai.limits', array_filter(array_intersect_key($limits, array_flip(self::LIMITS)), fn ($v) => $v !== null));
    }

    private function store(): SettingsStore
    {
        return app(SettingsStore::class);
    }

    /** @return array<string, mixed> */
    private function read(string $key): array
    {
        $value = $this->store()->get($key);

        // Kept as a JSON string so it works whatever the app's settings encoding is.
        return is_string($value) ? (array) json_decode($value, true) : [];
    }

    /** @param  array<string, mixed>  $value */
    private function write(string $key, array $value): void
    {
        $this->store()->set($key, json_encode($value));
    }
}
