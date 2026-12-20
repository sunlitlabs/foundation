<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Vite;

/**
 * Under a strict CSP (script-src/style-src 'nonce-…') every inline <script> and <style> a package
 * screen prints must carry the request's nonce, or the browser drops it.
 */
class CspNonceTest extends FeedbackTestCase
{
    public function test_the_unsaved_changes_and_feedback_scripts_carry_the_nonce(): void
    {
        $this->actingAs($this->person());
        Vite::useCspNonce('abc123');

        $this->assertEveryTagHasNonce(Blade::render('<x-foundation::unsaved-changes />'));
        $this->assertEveryTagHasNonce(Blade::render('<x-foundation::feedback />'));
    }

    public function test_the_package_layout_and_admin_shell_carry_the_nonce(): void
    {
        $this->actingAs($this->boss());
        Vite::useCspNonce('abc123');

        $this->assertEveryTagHasNonce(Blade::render('<x-foundation::layout><p>Hi</p></x-foundation::layout>'));
        $this->assertEveryTagHasNonce(Blade::render('<x-foundation::admin.shell><p>Hi</p></x-foundation::admin.shell>'));
    }

    public function test_no_nonce_attribute_is_printed_when_the_app_uses_none(): void
    {
        $this->actingAs($this->person());

        $html = Blade::render('<x-foundation::layout><x-foundation::unsaved-changes /><x-foundation::feedback /></x-foundation::layout>');

        $this->assertStringNotContainsString('nonce=', $html);
    }

    /** Catches a new tag in any view, the claim page's included. */
    public function test_every_script_and_style_tag_in_the_views_takes_a_nonce(): void
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__.'/../resources/views', \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            // Comments and the scripts' own text may name tags.
            $source = preg_replace('/\{\{--.*?--\}\}|@verbatim.*?@endverbatim/s', '', file_get_contents($file->getPathname()));
            preg_match_all('/<(?:script|style)\b[^\n]*/', $source, $tags);

            foreach ($tags[0] as $tag) {
                $this->assertStringContainsString('nonce=', $tag, $file->getFilename());
            }
        }
    }

    private function assertEveryTagHasNonce(string $html): void
    {
        // Script bodies are dropped first: they may mention tags in strings and comments.
        preg_match_all('/<(script|style)\b([^>]*)>.*?<\/\1>/s', $html, $tags);

        $this->assertNotEmpty($tags[0]);

        foreach ($tags[2] as $i => $attributes) {
            $this->assertStringContainsString('nonce="abc123"', $attributes, substr($tags[0][$i], 0, 200));
        }
    }
}
