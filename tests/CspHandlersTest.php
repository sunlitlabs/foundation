<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Vite;

/** A strict script CSP blocks inline handlers (no nonce covers them), so views use data attributes. */
class CspHandlersTest extends TestCase
{
    public function test_no_view_uses_inline_event_handlers(): void
    {
        $views = realpath(__DIR__.'/../resources/views');
        $found = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($views, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (preg_match_all('/(?<=\s)on[a-z]+\s*=\s*["\']/i', file_get_contents($file->getPathname()), $matches)) {
                $found[substr($file->getPathname(), strlen($views) + 1)] = count($matches[0]);
            }
        }

        $this->assertSame([], $found);
    }

    public function test_package_pieces_load_the_script_once_with_the_nonce(): void
    {
        Vite::useCspNonce('abc123');

        $html = Blade::render('<x-foundation::page><x-foundation::share-link url="https://example.test/j" /></x-foundation::page>');

        $this->assertSame(1, substr_count($html, 'src="/foundation/actions.js?v='));
        $this->assertMatchesRegularExpression('~<script src="/foundation/actions\.js[^>]*nonce="abc123"~', $html);
        $this->assertStringContainsString('data-foundation-select-on-focus', $html);
    }

    public function test_the_package_serves_the_script(): void
    {
        $response = $this->get('/foundation/actions.js')->assertOk();

        $this->assertStringStartsWith('text/javascript', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('data-foundation-confirm', $response->getContent());
    }
}
