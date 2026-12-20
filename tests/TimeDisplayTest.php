<?php

namespace Sunlit\Foundation\Tests;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Blade;
use InvalidArgumentException;
use Sunlit\Foundation\Support\Time;
use Sunlit\Foundation\Support\Timezone;

class TimeDisplayTest extends TestCase
{
    private const AT = '2026-12-19T14:30:00Z';

    protected function tearDown(): void
    {
        Timezone::end();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_formats_match_the_shared_fixture(): void
    {
        foreach (json_decode(file_get_contents(__DIR__.'/fixtures/time-format.json'), true) as $c) {
            $label = $c['at'].' '.$c['zone'];
            $this->assertSame($c['date'], Time::date($c['at'], $c['zone']), $label);
            $this->assertSame($c['time'], Time::time($c['at'], $c['zone']), $label);
            $this->assertSame($c['datetime'], Time::dateTime($c['at'], $c['zone']), $label);
            $this->assertSame($c['title'], Time::title($c['at'], $c['zone']), $label);
        }
    }

    public function test_the_browser_formats_match_too(): void
    {
        if (trim((string) shell_exec('command -v node')) === '') {
            $this->markTestSkipped('node is not installed');
        }

        exec('node '.escapeshellarg(__DIR__.'/fixtures/time-format.test.js').' 2>&1', $output, $status);
        $this->assertSame(0, $status, implode("\n", $output));
    }

    public function test_the_viewers_zone_is_the_default(): void
    {
        $this->assertSame('2:30 PM', Time::time(self::AT));

        Timezone::begin('America/Chicago');
        $this->assertSame('8:30 AM', Time::time(self::AT));

        $this->actingAs($this->makeUser(['timezone' => 'Asia/Tokyo']));
        $this->assertSame('11:30 PM', Time::time(self::AT));
        $this->assertSame('2:30 PM', Time::time(self::AT, 'UTC'));
    }

    public function test_every_kind_of_value_is_read_as_the_same_moment(): void
    {
        $local = CarbonImmutable::parse('2026-12-19 15:30:00', 'Europe/Paris');

        foreach ([self::AT, '2026-12-19 14:30:00', strtotime(self::AT), $local, $local->toDateTime()] as $value) {
            $this->assertSame('Dec 19, 2026, 2:30 PM', Time::dateTime($value));
        }
    }

    public function test_the_element_has_a_utc_datetime_and_an_exact_title(): void
    {
        Timezone::begin('Europe/Paris');
        $at = CarbonImmutable::parse('2026-12-19 09:30:00', 'America/New_York');

        $this->assertSame(
            '<time datetime="2026-12-19T14:30:00Z" title="Saturday, December 19, 2026 at 3:30 PM (UTC+01:00)" data-foundation-time="datetime" data-foundation-zone="browser">Dec 19, 2026, 3:30 PM</time>',
            Blade::render('<x-foundation::time :value="$at" />', ['at' => $at]),
        );
        foreach (['date' => 'Dec 19, 2026', 'time' => '3:30 PM'] as $format => $text) {
            $this->assertStringContainsString('data-foundation-time="'.$format.'" data-foundation-zone="browser">'.$text.'</time>', Blade::render('<x-foundation::time :value="$at" :format="$f" />', ['at' => $at, 'f' => $format]));
        }
    }

    public function test_the_browser_only_rewrites_times_without_a_saved_or_given_zone(): void
    {
        Timezone::begin(null);
        $this->assertStringContainsString('data-foundation-zone="browser"', Time::html(self::AT));
        $this->assertStringNotContainsString('data-foundation-zone', Time::html(self::AT, 'time', 'Asia/Tokyo'));

        $this->actingAs($this->makeUser(['timezone' => 'Asia/Tokyo']));
        $this->assertStringNotContainsString('data-foundation-zone', Time::html(self::AT));
    }

    public function test_relative_shows_words_and_the_exact_time_for_screen_readers(): void
    {
        CarbonImmutable::setTestNow('2026-12-19T14:35:00Z');

        $html = Blade::render('<x-foundation::time :value="$at" format="relative" class="text-sm" wire:key="t1" />', ['at' => self::AT]);

        $this->assertStringContainsString('class="text-sm" wire:key="t1"><span data-foundation-words>5 minutes ago</span>', $html);
        $this->assertStringContainsString('<span data-foundation-exact hidden>, Saturday, December 19, 2026 at 2:30 PM (UTC)</span></time>', $html);
        // A strict CSP blocks style attributes.
        $this->assertStringNotContainsString('style=', $html);
        $this->assertStringContainsString('title="Saturday, December 19, 2026 at 2:30 PM (UTC)"', $html);
    }

    public function test_the_directive(): void
    {
        $this->assertSame((string) Time::html(self::AT), Blade::render('@foundationTime($at)', ['at' => self::AT]));
        $this->assertSame((string) Time::html(self::AT, 'date', 'Asia/Tokyo'), Blade::render("@foundationTime(\$at, 'date', 'Asia/Tokyo')", ['at' => self::AT]));
    }

    public function test_null_renders_nothing(): void
    {
        $this->assertNull(Time::date(null));
        $this->assertNull(Time::time(null));
        $this->assertNull(Time::dateTime(''));
        $this->assertNull(Time::title(null));
        $this->assertSame('', Blade::render('<x-foundation::time :value="null" />'));
        $this->assertSame('', Blade::render('@foundationTime(null)'));
        $this->assertSame('Never', Blade::render('<x-foundation::time :value="null">Never</x-foundation::time>'));
    }

    public function test_an_unknown_format_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Time::html(self::AT, 'long');
    }

    public function test_the_script_component_is_self_contained(): void
    {
        $html = Blade::render('<x-foundation::time-script nonce="abc" />');

        $this->assertSame(2, substr_count($html, 'nonce="abc"'));
        $this->assertStringContainsString('foundation_tz', $html);
        $this->assertStringContainsString('FoundationTime.start();', $html);
        $this->assertSame(2, substr_count($html, '</script>'));
    }
}
