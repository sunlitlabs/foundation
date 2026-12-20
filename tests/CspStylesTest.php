<?php

namespace Sunlit\Foundation\Tests;

/**
 * A strict CSP (default-src 'self' plus a script nonce) blocks style attributes and <style>
 * elements, so the package's pages must use classes and same-origin stylesheets instead.
 */
class CspStylesTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('foundation.legal.routes', true);
    }

    public function test_no_view_uses_inline_styles(): void
    {
        $views = realpath(__DIR__.'/../resources/views');
        $found = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($views, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (preg_match_all('/<style\b|(?<=\s):?style\s*=/i', file_get_contents($file->getPathname()), $matches)) {
                $found[substr($file->getPathname(), strlen($views) + 1)] = count($matches[0]);
            }
        }

        $this->assertSame([], $found);
    }

    public function test_the_standalone_pages_link_a_stylesheet_the_package_serves(): void
    {
        $this->get('/privacy')->assertOk()->assertSee('href="/foundation/page.css?v=', false);

        foreach (['page' => '.foundation-password', 'admin' => '[x-cloak]', 'unsaved' => '.fu-dialog::backdrop'] as $name => $rule) {
            $response = $this->get('/foundation/'.$name.'.css')->assertOk();
            $this->assertStringStartsWith('text/css', $response->headers->get('Content-Type'));
            $this->assertStringContainsString($rule, $response->getContent());
        }

        $this->get('/foundation/other.css')->assertNotFound();
    }
}
