<?php

namespace Sunlit\Foundation\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Sunlit\Foundation\Foundation;
use Sunlit\Foundation\Support\BoostGuidelines;

/**
 * Brings the app's Claude Code files up to date with the package:
 *   - the managed block in CLAUDE.md (everything outside it is the app's own), and the Laravel
 *     Boost sections it replaces, cut from the Boost block,
 *   - the shared skills in .claude/skills/<name>/ (overwritten: do not edit them in the app),
 *   - .mcp.json (adds the Laravel Boost server when Boost is installed; other servers are kept).
 *
 * Runs after every `composer update` (post-update-cmd), so a package update reaches every app.
 */
class SyncCommand extends Command
{
    public const START = '<!-- sunlitlabs/foundation:start (managed by `php artisan foundation:sync`; edit outside this block) -->';

    public const END = '<!-- sunlitlabs/foundation:end -->';

    protected $signature = 'foundation:sync {--check : Report out-of-date files and exit 1 instead of writing}';

    protected $description = 'Update the shared Claude Code guidelines, skills and MCP config from sunlitlabs/foundation';

    /** @var list<string> */
    private array $outdated = [];

    public function handle(Filesystem $files): int
    {
        $this->outdated = [];

        $this->syncClaudeMd($files);
        $this->syncSkills($files);
        $this->syncMcp($files);

        if ($this->option('check')) {
            if ($this->outdated === []) {
                $this->info('Foundation files are up to date.');

                return self::SUCCESS;
            }

            $this->error('Out of date: '.implode(', ', $this->outdated).'. Run php artisan foundation:sync.');

            return self::FAILURE;
        }

        $this->outdated === []
            ? $this->info('Foundation files are up to date.')
            : $this->info('Updated: '.implode(', ', $this->outdated));

        return self::SUCCESS;
    }

    private function syncClaudeMd(Filesystem $files): void
    {
        $path = base_path('CLAUDE.md');
        $block = self::START."\n".rtrim($files->get(Foundation::path('resources/claude/CLAUDE.md')))."\n".self::END;
        $current = $files->exists($path) ? BoostGuidelines::strip($files->get($path)) : '';

        $pattern = '/'.preg_quote('<!-- sunlitlabs/foundation:start', '/').'.*?'.preg_quote(self::END, '/').'/s';

        $updated = preg_match($pattern, $current)
            ? preg_replace_callback($pattern, fn () => $block, $current, 1)
            : rtrim($current).($current === '' ? '' : "\n\n").$block."\n";

        $this->write($files, $path, $updated, 'CLAUDE.md');
    }

    private function syncSkills(Filesystem $files): void
    {
        foreach ($files->directories(Foundation::path('resources/claude/skills')) as $dir) {
            $name = basename($dir);

            foreach ($files->allFiles($dir) as $file) {
                $target = base_path('.claude/skills/'.$name.'/'.$file->getRelativePathname());
                $this->write($files, $target, $file->getContents(), '.claude/skills/'.$name.'/'.str_replace('\\', '/', $file->getRelativePathname()));
            }
        }
    }

    private function syncMcp(Filesystem $files): void
    {
        if (! class_exists(\Laravel\Boost\BoostServiceProvider::class)) {
            return;
        }

        $path = base_path('.mcp.json');
        $config = $files->exists($path) ? (json_decode($files->get($path), true) ?: []) : [];

        if (isset($config['mcpServers']['laravel-boost'])) {
            return;
        }

        $config['mcpServers']['laravel-boost'] = ['command' => 'php', 'args' => ['artisan', 'boost:mcp']];

        $this->write($files, $path, json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n", '.mcp.json');
    }

    private function write(Filesystem $files, string $path, string $contents, string $label): void
    {
        // Compare ignoring line endings: Git on Windows may have converted them.
        $existing = $files->exists($path) ? str_replace("\r\n", "\n", $files->get($path)) : null;

        if ($existing === str_replace("\r\n", "\n", $contents)) {
            return;
        }

        $this->outdated[] = $label;

        if (! $this->option('check')) {
            $files->ensureDirectoryExists(dirname($path));
            $files->put($path, $contents);
        }
    }
}
