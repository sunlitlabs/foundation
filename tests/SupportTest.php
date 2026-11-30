<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Support\Facades\Artisan;
use Sunlit\Foundation\Doctor\Doctor;
use Sunlit\Foundation\Doctor\Result;
use Sunlit\Foundation\Foundation;
use Sunlit\Foundation\Registration\RegistrationMode;

class SupportTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        $router->get('/page', fn () => 'page')->middleware('foundation.headers');
        $router->get('/own-csp', fn () => response('x')->header('Content-Security-Policy', "default-src 'none'"))->middleware('foundation.headers');
    }

    public function test_security_headers_are_added_without_replacing_a_route_policy(): void
    {
        config(['foundation.headers.csp' => "default-src 'self'"]);

        $this->get('/page')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'same-origin')
            ->assertHeader('Content-Security-Policy', "default-src 'self'");

        $this->get('/own-csp')->assertHeader('Content-Security-Policy', "default-src 'none'");
    }

    public function test_no_csp_is_sent_unless_configured(): void
    {
        $this->get('/page')->assertHeaderMissing('Content-Security-Policy');
    }

    public function test_an_https_app_url_is_used_for_links_behind_a_plain_http_proxy(): void
    {
        config(['app.url' => 'https://app.example.test']);
        \Sunlit\Foundation\Support\PublicUrl::apply();

        // The request arrives as plain http (a proxy without TRUSTED_PROXIES).
        $this->get('http://203.0.113.5/');
        $this->assertSame('https://app.example.test/build/app.css', asset('build/app.css'));
        $this->assertSame('ok', \Sunlit\Foundation\Support\PublicUrl::check()->status);

        config(['foundation.url.force_app_url' => false]);
        $this->assertSame('warn', \Sunlit\Foundation\Support\PublicUrl::check()->status);
    }

    public function test_proxy_lists_are_parsed(): void
    {
        $this->assertNull(Foundation::proxies(''));
        $this->assertSame('*', Foundation::proxies(' * '));
        $this->assertSame(['10.0.0.0/8', '192.0.2.1'], Foundation::proxies('10.0.0.0/8, 192.0.2.1,'));
    }

    public function test_registration_defaults_to_invite_only(): void
    {
        $this->assertSame(RegistrationMode::InviteOnly, RegistrationMode::default());
        $this->assertSame('Invite only', RegistrationMode::from('invite')->label());
    }

    public function test_doctor_runs_built_in_and_app_checks(): void
    {
        $doctor = app(Doctor::class);
        $doctor->check('Custom ok', fn () => true);
        $doctor->check('Custom warn', fn () => 'careful');
        $doctor->check('Custom throws', fn () => throw new \RuntimeException('boom'));

        $results = $doctor->run();

        $this->assertSame(Result::OK, $results['Application key']->status);
        $this->assertSame(Result::OK, $results['Database']->status);
        $this->assertSame(Result::OK, $results['Custom ok']->status);
        $this->assertSame('careful', $results['Custom warn']->message);
        $this->assertSame(Result::FAIL, $results['Custom throws']->status);
        $this->assertSame(Result::WARN, $results['Setup complete']->status);
    }

    public function test_doctor_command_fails_on_a_failed_check(): void
    {
        app(Doctor::class)->check('Broken', fn () => false);

        $this->assertSame(1, Artisan::call('foundation:doctor'));
        $this->assertStringContainsString('Broken', Artisan::output());
    }
}
