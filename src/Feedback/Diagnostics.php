<?php

namespace Sunlit\Foundation\Feedback;

use Illuminate\Support\Str;

/**
 * The technical details a problem report carries, as the browser sent them, cleaned up before they are
 * kept: only the fields we ask for, capped in size and number, with anything that looks like a secret
 * taken out. Nothing the person typed into a form is ever collected, only what the page did.
 */
final class Diagnostics
{
    private const SENSITIVE_QUERY = '/token|key|secret|pass|auth|sig|code|session|credential|otp|pin/i';

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    public static function clean(array $raw): array
    {
        $env = (array) ($raw['env'] ?? []);
        $page = (array) ($raw['page'] ?? []);

        return array_filter([
            'env' => array_filter([
                'user_agent' => self::text($env['user_agent'] ?? null, 300),
                'platform' => self::text($env['platform'] ?? null, 60),
                'language' => self::text($env['language'] ?? null, 20),
                'timezone' => self::text($env['timezone'] ?? null, 60),
                'screen' => self::text($env['screen'] ?? null, 20),
                'viewport' => self::text($env['viewport'] ?? null, 20),
                'pixel_ratio' => isset($env['pixel_ratio']) ? round((float) $env['pixel_ratio'], 2) : null,
                'touch' => isset($env['touch']) ? (bool) $env['touch'] : null,
                'online' => isset($env['online']) ? (bool) $env['online'] : null,
                'dark_mode' => isset($env['dark_mode']) ? (bool) $env['dark_mode'] : null,
                'installed_app' => isset($env['installed_app']) ? (bool) $env['installed_app'] : null,
                'connection' => self::text($env['connection'] ?? null, 20),
            ], fn ($value) => $value !== null && $value !== ''),
            'page' => array_filter([
                'url' => self::url($page['url'] ?? null),
                'title' => self::text($page['title'] ?? null, 120),
                'referrer' => self::url($page['referrer'] ?? null),
                'loaded_ms' => isset($page['loaded_ms']) ? max(0, (int) $page['loaded_ms']) : null,
            ], fn ($value) => $value !== null && $value !== ''),
            'errors' => self::list($raw['errors'] ?? [], 20, fn (array $e) => array_filter([
                'message' => self::text($e['message'] ?? null, 300),
                'source' => self::text(self::url($e['source'] ?? null), 200),
                'line' => isset($e['line']) ? (int) $e['line'] : null,
                'seconds_ago' => isset($e['seconds_ago']) ? max(0, (int) $e['seconds_ago']) : null,
            ], fn ($value) => $value !== null && $value !== '')),
            'requests' => self::list($raw['requests'] ?? [], 20, fn (array $r) => array_filter([
                'method' => self::text(strtoupper((string) ($r['method'] ?? 'GET')), 8),
                'path' => self::text(self::url($r['path'] ?? null), 200),
                'status' => isset($r['status']) ? (int) $r['status'] : null,
                'ms' => isset($r['ms']) ? max(0, (int) $r['ms']) : null,
                'seconds_ago' => isset($r['seconds_ago']) ? max(0, (int) $r['seconds_ago']) : null,
            ], fn ($value) => $value !== null && $value !== '')),
            'steps' => self::list($raw['steps'] ?? [], 25, fn (array $s) => array_filter([
                'kind' => in_array($s['kind'] ?? null, ['click', 'navigate'], true) ? $s['kind'] : null,
                'label' => self::text($s['label'] ?? null, 80),
                'seconds_ago' => isset($s['seconds_ago']) ? max(0, (int) $s['seconds_ago']) : null,
            ], fn ($value) => $value !== null && $value !== '')),
        ], fn ($value) => $value !== [] && $value !== null);
    }

    /** A page address without the fragment, and with the value of anything that looks secret hidden. */
    public static function url(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $value = Str::before(trim($value), '#');
        [$base, $query] = array_pad(explode('?', $value, 2), 2, null);

        if ($query !== null && $query !== '') {
            $pairs = [];

            foreach (explode('&', $query) as $pair) {
                if ($pair === '') {
                    continue;
                }

                [$name, $given] = array_pad(explode('=', $pair, 2), 2, '');
                $pairs[] = $name.'='.(preg_match(self::SENSITIVE_QUERY, urldecode($name)) ? '[hidden]' : $given);
            }

            $base .= '?'.implode('&', $pairs);
        }

        return Str::limit(self::scrub($base), 500, '');
    }

    /** Plain text, trimmed, capped and with emails and long token-like strings taken out. */
    public static function text(mixed $value, int $max): ?string
    {
        if (! is_scalar($value) || (string) $value === '') {
            return null;
        }

        return Str::limit(self::scrub(trim((string) $value)), $max, '…');
    }

    private static function scrub(string $text): string
    {
        $text = preg_replace('/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/', '[email]', $text) ?? $text;

        return preg_replace('/\b[A-Za-z0-9_\-]{32,}\b/', '[hidden]', $text) ?? $text;
    }

    /**
     * @param  mixed  $items
     * @param  callable(array): array  $each
     * @return list<array<string, mixed>>
     */
    private static function list(mixed $items, int $max, callable $each): array
    {
        if (! is_array($items)) {
            return [];
        }

        return array_values(array_filter(
            array_map(fn ($item) => is_array($item) ? $each($item) : [], array_slice(array_values($items), -$max)),
            fn ($item) => $item !== [],
        ));
    }
}
