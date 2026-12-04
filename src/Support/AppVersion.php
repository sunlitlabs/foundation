<?php

namespace Sunlit\Foundation\Support;

use Composer\InstalledVersions;
use Throwable;

/**
 * Which build of the app (and of this package) is running, for the version readout and the
 * admin System page. The app version comes from, in order:
 *   1. foundation.version.app (APP_VERSION), set by a Docker build arg or the deploy, else the
 *      .version file in the app's root (a Docker build writes it from `git describe`, so a tag
 *      reads "v1.4.0" and anything after it "v1.4.0-3-g3f2a91c");
 *   2. the git checkout (branch and short commit), read from .git without running git;
 *   3. the commit Composer recorded for the root package when vendor/ was installed;
 *   4. when none of those exist (a Docker image built without a version), when the assets were
 *      built, so a new deploy still reads differently from the last one.
 */
final class AppVersion
{
    /** @var array{version: ?string, commit: ?string, branch: ?string, built: ?string}|null */
    private static ?array $app = null;

    /** @return array{version: ?string, commit: ?string, branch: ?string, built: ?string} */
    public static function app(): array
    {
        if (self::$app !== null) {
            return self::$app;
        }

        $configured = trim((string) config('foundation.version.app', ''));
        $configured = $configured !== '' ? $configured : self::fromFile(base_path('.version'));
        $git = self::fromGit(base_path());
        $commit = $git['commit'] ?? self::short(self::rootReference());

        return self::$app = [
            'version' => $configured !== '' ? $configured : null,
            'commit' => $commit,
            'branch' => $git['branch'] ?? null,
            'built' => self::builtAt(base_path()),
        ];
    }

    /** One short label for the app: "v1.2.0", "dev@3f2a91c", "3f2a91c", "built Dec 4 17:20" or "unknown". */
    public static function label(): string
    {
        $app = self::app();

        if ($app['version'] !== null) {
            return $app['version'];
        }

        if ($app['commit'] !== null) {
            return $app['branch'] !== null ? $app['branch'].'@'.$app['commit'] : $app['commit'];
        }

        return $app['built'] !== null ? 'built '.$app['built'] : 'unknown';
    }

    /** What a build wrote to a version file (one short line), or an empty string. */
    public static function fromFile(string $path): string
    {
        $text = trim((string) @file_get_contents($path));

        return $text !== '' && strlen($text) <= 100 && ! str_contains($text, "\n") ? $text : '';
    }

    /**
     * When the front-end assets were built (UTC, "Dec 4 17:20"): the modification time of Vite's
     * manifest, which a Docker image keeps from its build. Null without a build.
     */
    public static function builtAt(string $path): ?string
    {
        foreach (['public/build/manifest.json', 'public/build/.vite/manifest.json'] as $file) {
            $time = @filemtime($path.DIRECTORY_SEPARATOR.$file);

            if ($time) {
                return gmdate('M j H:i', $time);
            }
        }

        return null;
    }

    /** The installed sunlitlabs/foundation version, e.g. "v1.9.0" or "dev-main@3f2a91c". */
    public static function foundation(): string
    {
        try {
            if (! class_exists(InstalledVersions::class) || ! InstalledVersions::isInstalled('sunlitlabs/foundation')) {
                return 'unknown';
            }

            $pretty = (string) InstalledVersions::getPrettyVersion('sunlitlabs/foundation');

            if (str_starts_with($pretty, 'dev-') || str_ends_with($pretty, '-dev')) {
                $ref = self::short(InstalledVersions::getReference('sunlitlabs/foundation'));

                return $ref !== null ? $pretty.'@'.$ref : $pretty;
            }

            return $pretty;
        } catch (Throwable) {
            return 'unknown';
        }
    }

    /** Forget the cached answer (tests, long-running workers after a deploy). */
    public static function flush(): void
    {
        self::$app = null;
    }

    /**
     * Branch and commit of a git checkout, reading the files directly. Handles worktrees
     * (.git is a file) and packed refs. Null when there is no checkout (Docker images).
     *
     * @return array{commit: ?string, branch: ?string}|null
     */
    public static function fromGit(string $path): ?array
    {
        $dotGit = $path.DIRECTORY_SEPARATOR.'.git';

        if (is_file($dotGit) && preg_match('/^gitdir:\s*(.+)$/m', (string) @file_get_contents($dotGit), $m)) {
            $gitDir = trim($m[1]);
            $gitDir = self::isAbsolute($gitDir) ? $gitDir : $path.DIRECTORY_SEPARATOR.$gitDir;
        } elseif (is_dir($dotGit)) {
            $gitDir = $dotGit;
        } else {
            return null;
        }

        $head = trim((string) @file_get_contents($gitDir.'/HEAD'));

        if ($head === '') {
            return null;
        }

        if (! str_starts_with($head, 'ref:')) {
            return ['commit' => self::short($head), 'branch' => null];
        }

        $ref = trim(substr($head, 4));
        $common = is_file($gitDir.'/commondir') ? trim((string) @file_get_contents($gitDir.'/commondir')) : null;
        $commonDir = $common === null ? $gitDir : (self::isAbsolute($common) ? $common : $gitDir.'/'.$common);
        $branch = str_starts_with($ref, 'refs/heads/') ? substr($ref, 11) : $ref;

        foreach (array_unique([$gitDir, $commonDir]) as $dir) {
            if (is_file($dir.'/'.$ref)) {
                return ['commit' => self::short(trim((string) @file_get_contents($dir.'/'.$ref))), 'branch' => $branch];
            }
        }

        foreach (array_unique([$gitDir, $commonDir]) as $dir) {
            foreach (@file($dir.'/packed-refs', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
                if (str_ends_with($line, ' '.$ref)) {
                    return ['commit' => self::short(strtok($line, ' ') ?: null), 'branch' => $branch];
                }
            }
        }

        return ['commit' => null, 'branch' => $branch];
    }

    private static function rootReference(): ?string
    {
        try {
            return class_exists(InstalledVersions::class) ? (InstalledVersions::getRootPackage()['reference'] ?? null) : null;
        } catch (Throwable) {
            return null;
        }
    }

    private static function short(?string $sha): ?string
    {
        $sha = trim((string) $sha);

        return preg_match('/^[0-9a-f]{7,40}$/i', $sha) ? substr(strtolower($sha), 0, 7) : null;
    }

    private static function isAbsolute(string $path): bool
    {
        return str_starts_with($path, '/') || str_starts_with($path, '\\') || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1;
    }
}
