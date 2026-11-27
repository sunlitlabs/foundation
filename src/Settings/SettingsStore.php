<?php

namespace Sunlit\Foundation\Settings;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Install-wide key/value settings in one table, merged over config defaults.
 *
 * Reads are memoised per process and (optionally) in the Laravel cache; every write
 * clears both. Long-running loops (queue workers, monitors) call flush() to pick up
 * changes made in the UI. Before the table exists, reads return the defaults.
 */
class SettingsStore
{
    /** @var array<string, mixed>|null */
    private ?array $values = null;

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();

        return array_key_exists($key, $all) && $all[$key] !== null ? $all[$key] : $default;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->stored());
    }

    /** @return array<string, mixed> stored values over config defaults */
    public function all(): array
    {
        return array_replace((array) config('foundation.settings.defaults', []), $this->stored());
    }

    public function set(string $key, mixed $value): void
    {
        $this->many([$key => $value]);
    }

    /** @param array<string, mixed> $values */
    public function many(array $values): void
    {
        $keyColumn = $this->keyColumn();
        $valueColumn = $this->valueColumn();
        $now = now();

        foreach ($values as $key => $value) {
            $row = [$valueColumn => $this->encode($value)];

            if ($this->timestamps()) {
                $row['updated_at'] = $now;
            }

            $query = DB::table($this->table())->where($keyColumn, $key);

            if ($query->exists()) {
                $query->update($row);
            } else {
                DB::table($this->table())->insert([$keyColumn => $key] + $row + ($this->timestamps() ? ['created_at' => $now] : []));
            }
        }

        $this->flush();
    }

    public function forget(string $key): void
    {
        DB::table($this->table())->where($this->keyColumn(), $key)->delete();

        $this->flush();
    }

    /** Drop the memoised and cached values; the next read goes to the database. */
    public function flush(): void
    {
        $this->values = null;

        try {
            if ($cacheKey = $this->cacheKey()) {
                Cache::forget($cacheKey);
            }
        } catch (Throwable) {
        }
    }

    /** @return array<string, mixed> */
    private function stored(): array
    {
        if ($this->values !== null) {
            return $this->values;
        }

        try {
            $load = fn (): array => DB::table($this->table())->pluck($this->valueColumn(), $this->keyColumn())->all();
            $raw = ($cacheKey = $this->cacheKey()) ? Cache::rememberForever($cacheKey, $load) : $load();
        } catch (Throwable) {
            return []; // table not migrated yet (image build, first boot): defaults only, not memoised
        }

        return $this->values = array_map(fn ($v) => $this->decode($v), $raw);
    }

    private function encode(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if ($this->encoding() === 'json') {
            return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }

        return is_bool($value) ? ($value ? '1' : '0') : (string) $value;
    }

    private function decode(mixed $value): mixed
    {
        if ($value === null || $this->encoding() !== 'json') {
            return $value;
        }

        try {
            return json_decode((string) $value, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return $value; // a row written before the table was JSON: keep the raw string
        }
    }

    private function table(): string
    {
        return (string) config('foundation.settings.table', 'settings');
    }

    private function keyColumn(): string
    {
        return (string) config('foundation.settings.key_column', 'key');
    }

    private function valueColumn(): string
    {
        return (string) config('foundation.settings.value_column', 'value');
    }

    private function encoding(): string
    {
        return (string) config('foundation.settings.encoding', 'json');
    }

    private function timestamps(): bool
    {
        return (bool) config('foundation.settings.timestamps', true);
    }

    private function cacheKey(): ?string
    {
        $key = config('foundation.settings.cache_key');

        return $key ? (string) $key : null;
    }
}
