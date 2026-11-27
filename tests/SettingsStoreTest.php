<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Sunlit\Foundation\Settings\SettingsStore;

class SettingsStoreTest extends TestCase
{
    private function store(): SettingsStore
    {
        return app(SettingsStore::class);
    }

    public function test_values_keep_their_types_with_json_encoding(): void
    {
        $this->store()->set('flags', ['a' => true, 'n' => 3]);
        $this->store()->set('on', false);

        $fresh = new SettingsStore;

        $this->assertSame(['a' => true, 'n' => 3], $fresh->get('flags'));
        $this->assertFalse($fresh->get('on'));
        $this->assertTrue($fresh->has('on'));
    }

    public function test_defaults_come_from_config_and_stored_values_win(): void
    {
        config(['foundation.settings.defaults' => ['title' => 'App', 'interval' => 30]]);

        $this->assertSame('App', $this->store()->get('title'));

        $this->store()->set('title', 'Lab');

        $this->assertSame('Lab', $this->store()->get('title'));
        $this->assertSame(30, $this->store()->get('interval'));
        $this->assertSame('fallback', $this->store()->get('nope', 'fallback'));
    }

    public function test_raw_encoding_stores_plain_strings(): void
    {
        config(['foundation.settings.encoding' => 'raw']);

        $this->store()->many(['key' => 'abc', 'icons' => false]);

        $this->assertSame('abc', DB::table('settings')->where('key', 'key')->value('value'));
        $this->assertSame('0', $this->store()->get('icons'));
    }

    public function test_writes_update_existing_rows_and_forget_removes_them(): void
    {
        $this->store()->set('a', 1);
        $this->store()->set('a', 2);

        $this->assertSame(1, DB::table('settings')->count());
        $this->assertSame(2, $this->store()->get('a'));

        $this->store()->forget('a');

        $this->assertNull($this->store()->get('a'));
    }

    public function test_reads_are_cached_until_a_write_or_flush(): void
    {
        $this->store()->set('a', 1);
        $this->assertSame(1, $this->store()->get('a'));

        DB::table('settings')->where('key', 'a')->update(['value' => '5']);
        $this->assertSame(1, $this->store()->get('a'));

        $this->store()->flush();
        $this->assertSame(5, $this->store()->get('a'));
    }

    public function test_a_table_without_timestamps_works(): void
    {
        Schema::create('plain_settings', function ($table) {
            $table->string('name')->primary();
            $table->string('val')->nullable();
        });
        config(['foundation.settings' => [
            'table' => 'plain_settings', 'key_column' => 'name', 'value_column' => 'val',
            'encoding' => 'raw', 'timestamps' => false, 'cache_key' => null, 'defaults' => [],
        ]]);

        $this->store()->set('x', 'y');

        $this->assertSame('y', (new SettingsStore)->get('x'));
    }

    public function test_a_missing_table_falls_back_to_defaults(): void
    {
        config(['foundation.settings.table' => 'does_not_exist', 'foundation.settings.defaults' => ['a' => 1]]);

        $this->assertSame(1, (new SettingsStore)->get('a'));
    }

    public function test_rows_written_before_json_encoding_still_read(): void
    {
        DB::table('settings')->insert(['key' => 'legacy', 'value' => 'plain text']);

        $this->assertSame('plain text', $this->store()->get('legacy'));
    }
}
