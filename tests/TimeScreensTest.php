<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Support\Facades\Blade;
use Sunlit\Foundation\Support\Time;

class TimeScreensTest extends TestCase
{
    public function test_no_screen_formats_a_moment_by_hand(): void
    {
        $views = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__.'/../resources/views', \FilesystemIterator::SKIP_DOTS));
        // Durations ("Longest wait: 3 days") are the same in every zone.
        $durations = '/diffForHumans\((null|\$ticket->first_response_at), true\)/';

        foreach ($views as $view) {
            $this->assertDoesNotMatchRegularExpression(
                '/diffForHumans|toDayDateTimeString|toFormattedDateString|->format\(/',
                preg_replace($durations, '', file_get_contents($view->getPathname())),
                $view->getPathname(),
            );
        }
    }

    public function test_the_package_page_and_layout_load_the_script_once_after_the_content(): void
    {
        foreach ([
            '<x-foundation::page>CONTENT</x-foundation::page>',
            '<x-foundation::layout><x-foundation::page>CONTENT</x-foundation::page></x-foundation::layout>',
            '<x-foundation::layout>CONTENT</x-foundation::layout>',
        ] as $blade) {
            $html = Blade::render($blade);

            $this->assertSame(1, substr_count($html, 'FoundationTime.start();'), $blade);
            $this->assertGreaterThan(strpos($html, 'CONTENT'), strpos($html, 'FoundationTime.start();'), $blade);
        }
    }

    public function test_a_time_inside_a_sentence(): void
    {
        $at = '2026-12-19T14:30:00Z';

        $this->assertSame(
            'confirmed &lt;b&gt; '.Time::html($at, 'date'),
            (string) Time::sentence('confirmed <b> :date', $at, 'date'),
        );
        $this->assertSame('confirmed ', (string) Time::sentence('confirmed :date', null));
    }
}
