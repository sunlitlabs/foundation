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
    /** Each component with the number of its tags that carry the nonce. */
    private const COMPONENTS = ['unsaved-changes' => 2, 'feedback' => 1];

    public function test_the_scripts_take_the_vite_nonce_or_a_passed_one(): void
    {
        $this->actingAs($this->person());
        Vite::useCspNonce('abc123');

        foreach (self::COMPONENTS as $name => $tags) {
            foreach (['' => 'abc123', ' nonce="other"' => 'other'] as $attribute => $nonce) {
                $html = $this->render("<x-foundation::{$name}{$attribute} />");

                $this->assertMatchesRegularExpression('/<script[^>]* nonce="'.$nonce.'"/', $html, $name);
                $this->assertSame($tags, substr_count($html, 'nonce="'), $name);
                $this->assertStringNotContainsString('@verbatim', $html);
            }
        }
    }

    public function test_without_a_nonce_no_attribute_is_written(): void
    {
        $this->actingAs($this->person());

        foreach (array_keys(self::COMPONENTS) as $name) {
            $html = $this->render("<x-foundation::{$name} />");

            $this->assertStringContainsString('<script', $html);
            $this->assertStringNotContainsString('nonce="', $html, $name);
        }
    }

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

    /** Each render starts over, so @once lets the script out again. */
    private function render(string $blade): string
    {
        app('view')->flushState();

        return Blade::render($blade);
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
