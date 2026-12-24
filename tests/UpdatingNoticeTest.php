<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;

/** The "Updating, reconnecting" notice on open pages, and the page shown while the container boots. */
class UpdatingNoticeTest extends TestCase
{
    private const PAGE = '<html><body><p>Hi</p></body></html>';

    protected function defineRoutes($router): void
    {
        $router->middleware('web')->group(function () {
            Route::get('_page', fn () => response(self::PAGE));
            Route::get('_data', fn () => ['html' => self::PAGE]);
            Route::get('_download', fn () => response(self::PAGE, 200, ['Content-Disposition' => 'attachment; filename=a.html']));
        });
    }

    public function test_every_web_page_gets_the_script_and_it_is_served(): void
    {
        Vite::useCspNonce('abc123');

        $html = $this->get('_page')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<script id="foundation-updating-script" src="/foundation/updating\.js\?v=\w+" data-navigate-once data-health="/up" data-message="Updating, reconnecting…" nonce="abc123"></script></body>#u', $html);
        $this->assertStringContainsString('/foundation/updating.css?v=', $html);
        $this->get('foundation/updating.js')->assertOk()->assertHeader('Content-Type', 'text/javascript; charset=UTF-8');
        $this->get('foundation/updating.css')->assertOk();
        $this->get('foundation/actions.js')->assertOk();
    }

    public function test_other_responses_are_left_alone(): void
    {
        $this->get('_data')->assertOk()->assertExactJson(['html' => self::PAGE]);
        $this->assertSame(self::PAGE, $this->get('_download')->getContent());

        config(['foundation.updating.enabled' => false]);
        $this->assertSame(self::PAGE, $this->get('_page')->getContent());
    }

    public function test_the_script_behaves_in_the_browser(): void
    {
        exec('command -v node', $out, $code);
        if ($code !== 0) {
            $this->markTestSkipped('node is not installed');
        }

        exec('node '.escapeshellarg(__DIR__.'/fixtures/updating.test.js').' 2>&1', $output, $status);
        $this->assertSame(0, $status, implode("\n", $output));
    }

    public function test_the_entrypoint_holds_the_port_from_the_first_step_until_it_serves(): void
    {
        [$status, $calls] = $this->boot('fdn_boot; fdn_serve');

        $this->assertSame(0, $status);
        $this->assertSame(['holding', 'artisan migrate', 'released', 'serving'], $calls);
    }

    public function test_an_entrypoint_without_fdn_boot_holds_it_too(): void
    {
        [, $calls] = $this->boot('fdn_prepare_storage; fdn_migrate; fdn_serve');

        $this->assertSame(['holding', 'artisan migrate', 'released', 'serving'], $calls);
    }

    public function test_a_failed_migration_still_stops_the_entrypoint(): void
    {
        [$status, $calls] = $this->boot('fdn_boot; fdn_serve', 'MIGRATE_STATUS=3');

        $this->assertSame(3, $status);
        $this->assertNotContains('serving', $calls);
    }

    public function test_the_holding_page_can_be_turned_off(): void
    {
        [, $calls] = $this->boot('fdn_boot; fdn_serve', 'FDN_UPDATING_PAGE=0');

        $this->assertSame(['artisan migrate', 'serving'], $calls);
    }

    /**
     * Run entrypoint steps with stand-ins for php and frankenphp that record what they were asked.
     *
     * @return array{int, list<string>}
     */
    private function boot(string $steps, string $env = ''): array
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('needs a POSIX shell');
        }

        $dir = sys_get_temp_dir().'/fdn-boot-'.uniqid();
        mkdir($dir.'/bin', 0777, true);
        // The holding server logs when it is up and when it is told to stop; the boot waits for the first.
        file_put_contents($dir.'/bin/frankenphp', <<<'SH'
            #!/bin/sh
            case "$*" in
                *updating*)
                    trap 'echo released >> "$CALLS"; kill $! 2>/dev/null; exit 0' TERM
                    echo holding >> "$CALLS"
                    sleep 20 & wait ;;
                *) echo serving >> "$CALLS" ;;
            esac
            SH);
        file_put_contents($dir.'/bin/php', <<<'SH'
            #!/bin/sh
            [ "$1" = artisan ] || { echo base64:key; exit 0; }
            while [ "${FDN_UPDATING_PAGE:-1}" = 1 ] && ! grep -q holding "$CALLS" 2>/dev/null; do sleep 0.1; done
            echo "artisan $2" >> "$CALLS"
            exit "${MIGRATE_STATUS:-0}"
            SH);
        chmod($dir.'/bin/frankenphp', 0755);
        chmod($dir.'/bin/php', 0755);

        $docker = dirname(__DIR__).'/docker';
        // The trap stands in for the container stopping, which takes the holding server with it.
        $script = "set -eu; . '{$docker}/lib.sh'; trap fdn_updating_stop EXIT; {$steps}";

        exec('env -u APP_KEY '.$env.' PATH='.escapeshellarg($dir.'/bin').':"$PATH" CALLS='.escapeshellarg($dir.'/calls')
            .' APP_DATA_DIR='.escapeshellarg($dir).' LARAVEL_STORAGE_PATH='.escapeshellarg($dir.'/storage')
            .' DB_CONNECTION=mysql FDN_DIR='.escapeshellarg($docker).' sh -c '.escapeshellarg($script).' >/dev/null 2>&1', $output, $status);

        $calls = is_file($dir.'/calls') ? file($dir.'/calls', FILE_IGNORE_NEW_LINES) : [];
        exec('rm -rf '.escapeshellarg($dir));

        return [$status, $calls];
    }
}
