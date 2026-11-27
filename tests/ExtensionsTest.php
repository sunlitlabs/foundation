<?php

namespace Sunlit\Foundation\Tests;

use InvalidArgumentException;
use Sunlit\Foundation\Extensions\ExtensionHooks;
use Sunlit\Foundation\Extensions\HookRegistry;
use Sunlit\Foundation\Extensions\SettingDefinition;
use Sunlit\Foundation\Extensions\SettingType;

class ExtensionsTest extends TestCase
{
    public function test_filters_run_in_priority_order_and_only_where_enabled(): void
    {
        $hooks = new HookRegistry;
        $hooks->resolveEnabledUsing(fn (object $scope, string $key) => in_array($key, $scope->enabled, true));

        $hooks->listen('nav', fn ($items) => [...$items, 'core']);
        (new ExtensionHooks($hooks, 'garden'))->on('nav', fn ($items) => [...$items, 'garden'], 5);
        (new ExtensionHooks($hooks, 'barn'))->on('nav', fn ($items) => [...$items, 'barn']);

        $scope = (object) ['enabled' => ['garden']];

        $this->assertSame(['garden', 'core'], $hooks->filter('nav', [], $scope));
        $this->assertSame(['core'], $hooks->filter('nav', [], null));
        $this->assertTrue($hooks->hasListeners('nav'));
        $this->assertFalse($hooks->hasListeners('other'));
    }

    public function test_actions_receive_the_scope_and_arguments(): void
    {
        $hooks = new HookRegistry;
        $seen = [];
        $hooks->listen('saved', function ($scope, $what) use (&$seen) {
            $seen[] = [$scope->id, $what];
        });

        $hooks->action('saved', (object) ['id' => 7], 'bed');

        $this->assertSame([[7, 'bed']], $seen);
    }

    public function test_an_extension_listener_never_runs_without_a_resolver(): void
    {
        $hooks = new HookRegistry;
        (new ExtensionHooks($hooks, 'x'))->on('h', fn ($v) => 'changed');

        $this->assertSame('same', $hooks->filter('h', 'same', (object) []));
    }

    public function test_setting_definitions_cast_values(): void
    {
        $this->assertTrue(SettingDefinition::boolean('a', 'A')->cast('1'));
        $this->assertSame(4, SettingDefinition::integer('b', 'B')->cast('4'));
        $this->assertSame('x', SettingDefinition::text('c', 'C')->cast('x'));
        $this->assertSame('m', SettingDefinition::select('d', 'D', ['m' => 'M'], 'm')->cast('m'));
        $this->assertSame(SettingType::Select, SettingDefinition::select('d', 'D', ['m' => 'M'], 'm')->type);

        $this->expectException(InvalidArgumentException::class);
        SettingDefinition::select('d', 'D', ['m' => 'M'], 'm')->cast('nope');
    }
}
