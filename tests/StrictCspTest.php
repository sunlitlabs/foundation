<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Vite;

/** What a CSP without 'unsafe-inline' needs from the package's own markup. */
class StrictCspTest extends TestCase
{
    public function test_no_view_has_a_style_attribute_or_a_style_block_without_a_nonce(): void
    {
        $views = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__.'/../resources/views', \FilesystemIterator::SKIP_DOTS));
        $bad = [];

        foreach ($views as $view) {
            // Mail is read in mail apps, which need inline styles and have no CSP of ours.
            if (str_contains($view->getPathname(), '/mail/')) {
                continue;
            }
            if (preg_match('/\sstyle="|<style>/', file_get_contents($view->getPathname()))) {
                $bad[] = $view->getFilename();
            }
        }

        $this->assertSame([], $bad);
    }

    public function test_a_relative_time_has_no_style_attribute_under_a_csp_nonce(): void
    {
        $render = fn () => Blade::render('<x-foundation::time :value="now()->subMinutes(5)" format="relative" />');

        $this->assertStringContainsString('class="sr-only select-none" style="position:absolute;', $render());

        Vite::useCspNonce('abc');

        $this->assertStringContainsString('class="sr-only select-none">, ', $render());
        $this->assertStringNotContainsString('style=', $render());
    }
}
