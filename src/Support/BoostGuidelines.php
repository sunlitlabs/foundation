<?php

namespace Sunlit\Foundation\Support;

/**
 * The Laravel Boost guideline sections the foundation block replaces. They are generic, repeat
 * the block or only fit a developer's machine, and Claude re-reads CLAUDE.md on every turn.
 * The rules worth keeping are restated, shorter, in resources/claude/CLAUDE.md.
 */
class BoostGuidelines
{
    public const REPLACED = [
        'foundation', 'boost', 'php', 'herd', 'deployments', 'tests',
        'laravel/core', 'livewire/core', 'volt/core', 'pint/core', 'phpunit/core',
    ];

    /**
     * The sections to drop for this app. One the app overrides in .ai/guidelines is its own text: kept.
     *
     * @return list<string>
     */
    public static function excluded(): array
    {
        if (! config('foundation.claude.trim_boost', true)) {
            return [];
        }

        return array_values(array_filter(self::REPLACED, fn (string $key): bool => ! file_exists(base_path(".ai/guidelines/{$key}.md"))
            && ! file_exists(base_path(".ai/guidelines/{$key}.blade.php"))));
    }

    /**
     * Cuts those sections out of the Boost block already in CLAUDE.md, so the cut arrives with
     * composer update, which does not run boost:update.
     */
    public static function strip(string $markdown): string
    {
        $excluded = self::excluded();

        return preg_replace_callback(
            '/(<laravel-boost-guidelines>)(.*?)(<\/laravel-boost-guidelines>)/s',
            function (array $block) use ($excluded): string {
                $parts = preg_split('/^(?==== \S+ rules ===\r?$)/m', $block[2]);
                $kept = array_filter($parts, fn (string $part): bool => ! preg_match('/^=== (\S+) rules ===/', $part, $m)
                    || ! in_array($m[1], $excluded, true));

                if (count($kept) === count($parts)) {
                    return $block[0];
                }

                $body = trim(implode('', $kept));

                return $block[1]."\n".($body === '' ? '' : $body."\n\n").$block[3];
            },
            $markdown,
        ) ?? $markdown;
    }
}
