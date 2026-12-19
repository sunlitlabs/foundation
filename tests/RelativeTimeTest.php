<?php

namespace Sunlit\Foundation\Tests;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sunlit\Foundation\Support\RelativeTime;

class RelativeTimeTest extends TestCase
{
    private const NOW = '2026-12-19T12:00:00Z';

    /** Each band's edges, hand-written: just under, at, and over, in seconds. */
    public static function boundaries(): array
    {
        $h = 3600;
        $d = 86400;

        return [
            [0, 'just now'], [44, 'just now'],
            [45, 'a minute'], [89, 'a minute'],
            [90, '2 minutes'], [149, '2 minutes'], [150, '3 minutes'], [2699, '45 minutes'],
            [2700, 'about an hour'], [5399, 'about an hour'],
            [5400, 'about 2 hours'], [$h * 21 + 1799, 'about 21 hours'], [$h * 21 + 1800, 'about 22 hours'], [$h * 22 - 1, 'about 22 hours'],
            [$h * 22, 'about 1 day'], [$h * 48 - 1, 'about 1 day'],
            [$h * 48, 'about 2 days'], [$d * 7 - 1, 'about 6 days'],
            [$d * 7, 'about 1 week'], [$d * 14 - 1, 'about 1 week'], [$d * 14, 'about 2 weeks'], [$d * 30 - 1, 'about 4 weeks'],
            [$d * 30, 'about 1 month'], [$d * 60 - 1, 'about 1 month'], [$d * 60, 'about 2 months'], [$d * 365 - 1, 'about 11 months'],
            [$d * 365, 'over a year'], [$d * 5000, 'over a year'],
        ];
    }

    #[DataProvider('boundaries')]
    public function test_boundaries_in_both_directions(int $seconds, string $words): void
    {
        $now = CarbonImmutable::parse(self::NOW);
        $just = $seconds < 45;

        $this->assertSame($just ? $words : "$words ago", RelativeTime::describe($now->subSeconds($seconds), $now));
        $this->assertSame($just ? $words : "in $words", RelativeTime::describe($now->addSeconds($seconds), $now));
    }

    public function test_accepts_carbon_strings_and_timestamps_alike(): void
    {
        $now = CarbonImmutable::parse(self::NOW);
        $when = $now->subMinutes(5);

        foreach ([$when, $when->toDateTime(), Carbon::instance($when->toDateTime()), $when->toIso8601String(), '2026-12-19 11:55:00', $when->getTimestamp()] as $input) {
            $this->assertSame('5 minutes ago', RelativeTime::describe($input, $now));
        }
        $this->assertSame('5 minutes ago', RelativeTime::describe($when, self::NOW));
        $this->assertSame('5 minutes ago', RelativeTime::describe($when, $now->getTimestamp()));
    }

    public function test_the_zone_of_either_value_does_not_matter(): void
    {
        $this->assertSame('about 2 hours ago', RelativeTime::describe('2026-12-19T06:00:00-06:00', '2026-12-19T16:00:00+02:00'));
    }

    public function test_now_defaults_to_the_current_time(): void
    {
        $this->assertSame('just now', RelativeTime::describe(CarbonImmutable::now()));
        $this->assertSame('2 minutes ago', RelativeTime::describe(CarbonImmutable::now()->subMinutes(2)));
    }

    public function test_fractional_seconds_are_dropped(): void
    {
        $this->assertSame('just now', RelativeTime::describe('2026-12-19T11:59:16.900Z', self::NOW));
        $this->assertSame('a minute ago', RelativeTime::describe('2026-12-19T11:59:15.100Z', self::NOW));
    }

    public function test_the_shared_fixture_matches(): void
    {
        $fixture = json_decode(file_get_contents(__DIR__.'/fixtures/relative-time.json'), true);
        $this->assertGreaterThan(50, count($fixture['cases']));

        foreach ($fixture['cases'] as $case) {
            $this->assertSame($case['expected'], RelativeTime::describe($case['when'], $fixture['now']), $case['when']);
        }
    }

    public function test_the_browser_version_gives_the_same_answers(): void
    {
        exec('command -v node', $out, $code);
        if ($code !== 0) {
            $this->markTestSkipped('node is not installed');
        }

        exec('node '.escapeshellarg(__DIR__.'/fixtures/relative-time.test.js').' 2>&1', $output, $status);
        $this->assertSame(0, $status, implode("\n", $output));
    }
}
