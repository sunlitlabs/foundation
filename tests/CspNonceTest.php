<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Vite;

class CspNonceTest extends FeedbackTestCase
{
    private const COMPONENTS = ['unsaved-changes', 'feedback'];

    public function test_the_scripts_take_the_vite_nonce_or_a_passed_one(): void
    {
        $this->actingAs($this->person());
        Vite::useCspNonce('abc123');

        foreach (self::COMPONENTS as $name) {
            foreach (['' => 'abc123', ' nonce="other"' => 'other'] as $attribute => $nonce) {
                $html = $this->render("<x-foundation::{$name}{$attribute} />");

                $this->assertMatchesRegularExpression('/<script[^>]* nonce="'.$nonce.'"/', $html, $name);
                $this->assertSame(1, substr_count($html, 'nonce="'), $name);
                $this->assertStringNotContainsString('@verbatim', $html);
            }
        }
    }

    public function test_without_a_nonce_no_attribute_is_written(): void
    {
        $this->actingAs($this->person());

        foreach (self::COMPONENTS as $name) {
            $html = $this->render("<x-foundation::{$name} />");

            $this->assertStringContainsString('<script', $html);
            $this->assertStringNotContainsString('nonce="', $html, $name);
        }
    }

    /** Each render starts over, so @once lets the script out again. */
    private function render(string $blade): string
    {
        app('view')->flushState();

        return Blade::render($blade);
    }
}
