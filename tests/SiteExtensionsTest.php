<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Support\Facades\Route;
use Sunlit\Foundation\Extensions\Extension;
use Sunlit\Foundation\Extensions\ExtensionException;
use Sunlit\Foundation\Extensions\ExtensionHooks;
use Sunlit\Foundation\Extensions\HookRegistry;
use Sunlit\Foundation\Extensions\SettingDefinition;
use Sunlit\Foundation\Extensions\SettingType;
use Sunlit\Foundation\Extensions\SiteExtensionManager;

class SiteExtensionsTest extends TestCase
{
    private function manager(): SiteExtensionManager
    {
        return $this->app->make(SiteExtensionManager::class);
    }

    private function extension(string $key, array $dependencies = []): Extension
    {
        return new class($key, $dependencies) extends Extension
        {
            public int $enabledCalls = 0;

            public function __construct(private string $extensionKey, private array $deps) {}

            public function key(): string
            {
                return $this->extensionKey;
            }

            public function name(): string
            {
                return ucfirst($this->extensionKey);
            }

            public function dependencies(): array
            {
                return $this->deps;
            }

            public function settings(): array
            {
                return [new SettingDefinition('copies', 'Copies', SettingType::Integer, 1, 'admin')];
            }

            public function hooks(ExtensionHooks $hooks): void
            {
                $hooks->on('nav', fn (array $items) => [...$items, $this->extensionKey]);
            }

            public function enabled(): void
            {
                $this->enabledCalls++;
            }
        };
    }

    public function test_extensions_start_disabled_and_can_be_switched_on_and_off(): void
    {
        $manager = $this->manager();
        $documents = $this->extension('documents');
        $manager->register($documents);

        $this->assertFalse($manager->isEnabled('documents'));
        $this->assertSame([], $manager->enabled());

        $manager->enable('documents');

        $this->assertTrue($manager->isEnabled('documents'));
        $this->assertSame(['documents'], array_keys($manager->enabled()));
        $this->assertSame(1, $documents->enabledCalls);

        $manager->disable('documents');
        $this->assertFalse($manager->isEnabled('documents'));
        $this->assertFalse($manager->isEnabled('unknown'));
    }

    public function test_unscoped_hooks_run_only_for_enabled_extensions(): void
    {
        $manager = $this->manager();
        $manager->register($this->extension('documents'));
        $manager->register($this->extension('agent'));
        $hooks = $this->app->make(HookRegistry::class);
        $hooks->listen('nav', fn (array $items) => [...$items, 'core']);

        $manager->enable('agent');

        $this->assertSame(['agent', 'core'], $hooks->filter('nav', []));
    }

    public function test_dependencies_are_checked_both_ways(): void
    {
        $manager = $this->manager();
        $manager->register($this->extension('base'));
        $manager->register($this->extension('addon', ['base']));

        try {
            $manager->enable('addon');
            $this->fail('Enabled without its dependency.');
        } catch (ExtensionException) {
        }

        $manager->enable('base');
        $manager->enable('addon');

        $this->expectException(ExtensionException::class);
        $manager->disable('base');
    }

    public function test_settings_have_defaults_and_are_cast_and_kept_across_disabling(): void
    {
        $manager = $this->manager();
        $manager->register($this->extension('documents'));

        $this->assertSame(['copies' => 1], $manager->settings('documents'));

        $manager->enable('documents');
        $manager->updateSettings('documents', ['copies' => '3']);
        $manager->disable('documents');
        $manager->enable('documents');

        $this->assertSame(3, $manager->setting('documents', 'copies'));

        $this->expectException(ExtensionException::class);
        $manager->updateSettings('documents', ['nope' => 1]);
    }

    public function test_the_middleware_hides_routes_of_disabled_extensions(): void
    {
        $manager = $this->manager();
        $manager->register($this->extension('documents'));
        Route::get('/documents', fn () => 'ok')->middleware('foundation.extension:documents');

        $this->get('/documents')->assertNotFound();

        $manager->enable('documents');

        $this->get('/documents')->assertOk();
    }
}
