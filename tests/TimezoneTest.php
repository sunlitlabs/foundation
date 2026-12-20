<?php

namespace Sunlit\Foundation\Tests;

use Carbon\CarbonImmutable;
use Sunlit\Foundation\Doctor\Doctor;
use Sunlit\Foundation\Doctor\Result;

class TimezoneTest extends TestCase
{
    public function test_doctor_is_ok_when_the_app_timezone_is_utc(): void
    {
        config(['app.timezone' => 'UTC']);

        $this->assertSame(Result::OK, app(Doctor::class)->run()['Time zone is UTC']->status);
    }

    public function test_doctor_warns_when_the_app_timezone_is_not_utc(): void
    {
        config(['app.timezone' => 'America/Chicago']);

        $result = app(Doctor::class)->run()['Time zone is UTC'];

        $this->assertSame(Result::WARN, $result->status);
        $this->assertStringContainsString('America/Chicago', $result->message);
    }

    public function test_published_times_are_utc_with_z_whatever_the_zone(): void
    {
        $time = CarbonImmutable::parse('2026-12-19 08:30:00', 'America/Chicago');

        $this->assertSame('2026-12-19T14:30:00Z', \Sunlit\Foundation\Support\Utc::iso($time));
    }
}
