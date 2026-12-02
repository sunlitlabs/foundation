<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Support\Facades\Blade;

class NavBadgeTest extends TestCase
{
    public function test_it_shows_the_count_and_tells_screen_readers_what_it_means(): void
    {
        $html = Blade::render('<x-foundation::nav-badge :count="3" class="ms-auto" />');

        $this->assertStringContainsString('>3<', $html);
        $this->assertStringContainsString('3 need your attention', $html);
        $this->assertStringContainsString('ms-auto', $html);
        $this->assertStringContainsString('bg-red-600', $html);

        $this->assertStringContainsString('1 needs your attention', Blade::render('<x-foundation::nav-badge :count="1" />'));
        $this->assertStringContainsString('2 messages waiting', Blade::render('<x-foundation::nav-badge :count="2" label="2 messages waiting" />'));
    }

    public function test_it_shows_nothing_for_zero_missing_or_a_broken_counter(): void
    {
        $this->assertSame('', trim(Blade::render('<x-foundation::nav-badge :count="0" />')));
        $this->assertSame('', trim(Blade::render('<x-foundation::nav-badge />')));
        $this->assertSame('', trim(Blade::render('<x-foundation::nav-badge :count="null" />')));
        $this->assertSame('', trim(Blade::render('<x-foundation::nav-badge :count="fn () => throw new \RuntimeException(\'boom\')" />')));
    }

    public function test_a_closure_is_only_counted_when_the_badge_renders_and_big_counts_cap(): void
    {
        $this->assertStringContainsString('>99+<', Blade::render('<x-foundation::nav-badge :count="fn () => 250" />'));
        $this->assertStringContainsString('var(--foundation-accent', Blade::render('<x-foundation::nav-badge :count="4" tone="accent" />'));
        $this->assertStringContainsString('bg-white/15', Blade::render('<x-foundation::nav-badge :count="4" tone="neutral" />'));
    }
}
