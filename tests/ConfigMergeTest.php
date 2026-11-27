<?php

namespace Sunlit\Foundation\Tests;

use Sunlit\Foundation\FoundationServiceProvider;

class ConfigMergeTest extends TestCase
{
    public function test_app_config_merges_deeply_and_lists_replace(): void
    {
        $merged = FoundationServiceProvider::mergeDeep(
            ['admin' => ['column' => 'is_admin', 'gate' => 'admin'], 'setup' => ['except' => ['up', 'build/*']], 'settings' => ['defaults' => []]],
            ['admin' => ['column' => 'is_super_admin'], 'setup' => ['except' => ['up']], 'settings' => ['defaults' => ['title' => 'Lab']]],
        );

        $this->assertSame(['column' => 'is_super_admin', 'gate' => 'admin'], $merged['admin']);
        $this->assertSame(['up'], $merged['setup']['except']);
        $this->assertSame(['title' => 'Lab'], $merged['settings']['defaults']);
    }

    public function test_package_defaults_are_loaded(): void
    {
        $this->assertSame('is_admin', config('foundation.admin.column'));
        $this->assertSame(404, config('foundation.admin.deny_status'));
    }
}
