<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Filesystem\Filesystem;
use Sunlit\Foundation\Console\SyncCommand;
use Sunlit\Foundation\Support\BoostGuidelines;

class CommandsTest extends TestCase
{
    private string $base;

    protected function setUp(): void
    {
        parent::setUp();

        $this->base = sys_get_temp_dir().DIRECTORY_SEPARATOR.'foundation-'.uniqid();
        (new Filesystem)->ensureDirectoryExists($this->base.'/config');
        file_put_contents($this->base.'/composer.json', json_encode(['name' => 'acme/app', 'scripts' => ['post-update-cmd' => ['@php artisan vendor:publish --tag=laravel-assets --ansi --force']]]));
        $this->app->setBasePath($this->base);
        $this->app->useConfigPath($this->base.'/config');
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->base);

        parent::tearDown();
    }

    public function test_sync_adds_a_managed_block_and_keeps_the_apps_own_text(): void
    {
        file_put_contents($this->base.'/CLAUDE.md', "# My app\n\nApp rules.\n");

        $this->artisan('foundation:sync')->assertSuccessful();

        $claude = file_get_contents($this->base.'/CLAUDE.md');
        $this->assertStringStartsWith("# My app\n\nApp rules.\n", $claude);
        $this->assertStringContainsString(SyncCommand::END, $claude);
        $this->assertStringContainsString('Sunlit Labs baseline', $claude);
        $this->assertFileExists($this->base.'/.claude/skills/feature-tracker/SKILL.md');
        $this->assertFileExists($this->base.'/.claude/skills/sunlit-foundation/SKILL.md');
        $this->assertFileExists($this->base.'/.claude/skills/shared-services/SKILL.md');

        // A second run replaces the block in place instead of appending another.
        file_put_contents($this->base.'/CLAUDE.md', $claude."\nMore app rules.\n");
        $this->artisan('foundation:sync')->assertSuccessful();
        $again = file_get_contents($this->base.'/CLAUDE.md');
        $this->assertSame(1, substr_count($again, SyncCommand::END));
        $this->assertStringEndsWith("More app rules.\n", $again);
    }

    public function test_sync_cuts_the_replaced_boost_sections_and_keeps_the_rest(): void
    {
        $boost = "<laravel-boost-guidelines>\n=== foundation rules ===\n\nGeneric.\n\n=== inertia-react/core rules ===\n\nInertia.\n\n=== pint/core rules ===\n\nPint.\n\n</laravel-boost-guidelines>";
        file_put_contents($this->base.'/CLAUDE.md', $boost."\n\n# App\n\n=== php rules ===\nMine.\n");

        $this->artisan('foundation:sync')->assertSuccessful();

        $claude = file_get_contents($this->base.'/CLAUDE.md');
        $this->assertStringStartsWith("<laravel-boost-guidelines>\n=== inertia-react/core rules ===\n\nInertia.\n\n</laravel-boost-guidelines>\n\n# App\n\n=== php rules ===\nMine.\n", $claude);
        $this->assertFileExists($this->base.'/.claude/skills/windows-dev-machine/SKILL.md');
        $this->artisan('foundation:sync --check')->assertSuccessful();
    }

    public function test_an_app_can_keep_boost_sections(): void
    {
        $boost = "<laravel-boost-guidelines>\n=== php rules ===\n\nPHP.\n\n=== pint/core rules ===\n\nPint.\n\n</laravel-boost-guidelines>";
        (new Filesystem)->ensureDirectoryExists($this->base.'/.ai/guidelines/pint');
        file_put_contents($this->base.'/.ai/guidelines/pint/core.md', 'Pint.');

        $this->assertStringContainsString('=== pint/core rules ===', BoostGuidelines::strip($boost));
        $this->assertStringNotContainsString('=== php rules ===', BoostGuidelines::strip($boost));

        config(['foundation.claude.trim_boost' => false]);
        $this->assertSame($boost, BoostGuidelines::strip($boost));
    }

    public function test_boost_is_told_to_exclude_the_replaced_sections(): void
    {
        $this->assertContains('pint/core', config('boost.guidelines.exclude'));
    }

    public function test_sync_check_reports_without_writing(): void
    {
        $this->artisan('foundation:sync --check')->assertFailed();
        $this->assertFileDoesNotExist($this->base.'/CLAUDE.md');

        $this->artisan('foundation:sync')->assertSuccessful();
        $this->artisan('foundation:sync --check')->assertSuccessful();
    }

    public function test_install_wires_config_composer_hook_dependabot_and_docker_once(): void
    {
        $this->artisan('foundation:install --docker --name=demo')->assertSuccessful();
        $this->assertFileDoesNotExist($this->base.'/config/foundation.php');

        $this->artisan('foundation:install --config')->assertSuccessful();
        $this->assertFileExists($this->base.'/config/foundation.php');
        $this->assertFileExists($this->base.'/.github/dependabot.yml');
        $this->assertStringContainsString('demo-entrypoint', file_get_contents($this->base.'/deploy/Dockerfile'));
        $this->assertStringContainsString('FDN_NAME=demo', file_get_contents($this->base.'/deploy/entrypoint.sh'));
        $this->assertStringContainsString('demo-data:/data', file_get_contents($this->base.'/docker-compose.yml'));

        $scripts = json_decode(file_get_contents($this->base.'/composer.json'), true)['scripts']['post-update-cmd'];
        $this->assertSame('@php artisan vendor:publish --tag=laravel-assets --ansi --force', $scripts[0]);
        $this->assertContains('@php artisan foundation:sync --ansi', $scripts);

        // Running again changes nothing and never overwrites.
        file_put_contents($this->base.'/deploy/Dockerfile', 'custom');
        $this->artisan('foundation:install --docker --name=demo')->assertSuccessful();
        $this->assertSame('custom', file_get_contents($this->base.'/deploy/Dockerfile'));
        $this->assertSame(1, substr_count(file_get_contents($this->base.'/composer.json'), 'foundation:sync'));
    }
}
