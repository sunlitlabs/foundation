<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Support\Facades\Route;
use Sunlit\Foundation\Support\Timezone;

class UserTimezoneTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        $router->get('/login', fn () => 'login')->name('login');
        Route::middleware('web')->get('/_tz', fn () => Timezone::current());
        Route::middleware('web')->get('/_tz-setting', fn () => \Illuminate\Support\Facades\Blade::render('<x-foundation::timezone-setting />'));
        Route::middleware('web')->get('/_tz-setting-nonce', fn () => \Illuminate\Support\Facades\Blade::render('<x-foundation::timezone-setting :nonce="$nonce" />', ['nonce' => 'abc123']));
    }

    protected function defineDatabaseMigrations(): void
    {
        parent::defineDatabaseMigrations();

        \Illuminate\Support\Facades\Schema::create('notifications', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    private function withTz(?string $cookie)
    {
        return $cookie === null ? $this : $this->withUnencryptedCookie(Timezone::COOKIE, $cookie);
    }

    public function test_the_setting_puts_a_passed_nonce_on_its_script(): void
    {
        $html = $this->get('/_tz-setting-nonce')->assertOk()->getContent();

        $this->assertStringContainsString('<script  nonce="abc123" >', $html);
        $this->assertSame(1, substr_count($html, 'nonce='), 'The nonce belongs on the script, not the form.');
    }

    public function test_console_is_utc_even_with_a_signed_in_user_and_cookie(): void
    {
        $this->actingAs($this->makeUser(['timezone' => 'Asia/Tokyo']));

        $this->assertSame('UTC', Timezone::current());
    }

    public function test_saved_zone_beats_the_browser_cookie(): void
    {
        $this->actingAs($this->makeUser(['timezone' => 'Asia/Tokyo']));

        $this->withTz('America/Chicago')->get('/_tz')->assertSee('Asia/Tokyo');
    }

    public function test_user_without_a_saved_zone_follows_the_browser(): void
    {
        $this->actingAs($this->makeUser());

        $this->withTz('America/Chicago')->get('/_tz')->assertSee('America/Chicago');
    }

    public function test_logged_out_uses_the_cookie_and_the_first_request_is_utc(): void
    {
        $this->get('/_tz')->assertSee('UTC');
        $this->withTz('Europe/Paris')->get('/_tz')->assertSee('Europe/Paris');
    }

    public function test_invalid_cookie_values_are_rejected(): void
    {
        foreach (['Mars/Base', 'utc ', '<script>', '../etc/passwd', '+05:00', ''] as $bad) {
            $this->withTz($bad)->get('/_tz')->assertSee('UTC');
        }
    }

    public function test_an_unusable_saved_zone_falls_through(): void
    {
        $user = $this->makeUser();
        \DB::table('users')->where('id', $user->id)->update(['timezone' => 'Nope/Nowhere']);
        $this->actingAs($user->fresh());

        $this->assertNull($user->fresh()->timezone());
        $this->withTz('Europe/Paris')->get('/_tz')->assertSee('Europe/Paris');
    }

    public function test_the_zone_does_not_leak_between_requests(): void
    {
        $this->withTz('Europe/Paris')->get('/_tz')->assertSee('Europe/Paris');

        $this->assertSame('UTC', Timezone::current());
    }

    public function test_setting_a_zone_validates(): void
    {
        $user = $this->makeUser();
        $user->timezone = 'America/Chicago';
        $this->assertSame('America/Chicago', $user->timezone());
        $user->timezone = '';
        $this->assertNull($user->timezone());

        $this->expectException(\InvalidArgumentException::class);
        $user->timezone = 'Mars/Base';
    }

    public function test_reading_the_attribute_when_the_column_was_not_loaded_gives_null(): void
    {
        $created = User::create(['name' => 'New', 'email' => 'new@example.com', 'password' => 'x']);
        $partial = User::query()->select('id')->find($created->id);

        foreach ([new User, $created, $partial] as $user) {
            $this->assertNull($user->timezone);
            $this->assertNull($user->timezone());
        }

        $this->assertSame('Asia/Tokyo', $this->makeUser(['timezone' => 'Asia/Tokyo'])->fresh()->timezone);
    }

    public function test_the_search_box_does_not_count_as_an_unsaved_change(): void
    {
        $this->actingAs($this->makeUser());

        $html = $this->get('/_tz-setting')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<input type="search"[^>]*\sdata-unsaved-ignore[\s>]/', $html);
    }

    public function test_choices_are_grouped_and_include_utc(): void
    {
        $this->assertContains('America/Chicago', Timezone::grouped()['America']);
        $this->assertTrue(Timezone::valid('UTC'));
        $this->assertSame('UTC-06:00', Timezone::offset('America/Regina'));
    }

    public function test_the_setting_component_saves_a_zone_and_back_to_browser_mode(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->put(route('foundation.timezone.update'), ['timezone' => 'Asia/Tokyo'])->assertRedirect();
        $this->assertSame('Asia/Tokyo', $user->fresh()->timezone());

        $this->actingAs($user)->put(route('foundation.timezone.update'), ['timezone' => ''])->assertRedirect();
        $this->assertNull($user->fresh()->timezone());
    }

    public function test_the_setting_component_refuses_a_bad_zone_and_guests(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->put(route('foundation.timezone.update'), ['timezone' => 'Mars/Base'])->assertSessionHasErrors('timezone');
        $this->assertNull($user->fresh()->timezone());

        auth()->logout();
        $this->put(route('foundation.timezone.update'), ['timezone' => 'UTC'])->assertRedirect();
        $this->assertNull($user->fresh()->timezone());
    }

    public function test_the_setting_renders_choices_labels_and_the_zone_in_effect(): void
    {
        $this->actingAs($this->makeUser(['timezone' => 'Asia/Tokyo']));

        $this->get('/_tz-setting')
            ->assertSee("Use my browser&#039;s setting", false)
            ->assertSee('<optgroup label="Europe">', false)
            ->assertSee('value="Asia/Tokyo" selected', false)
            ->assertSee('In effect: Asia/Tokyo (UTC+09:00)', false)
            ->assertSee('<label for="timezone-', false);
    }

    public function test_the_detect_snippet_sets_the_cookie_with_lax_and_a_year(): void
    {
        $html = \Illuminate\Support\Facades\Blade::render('<x-foundation::timezone-detect />');

        $this->assertStringContainsString('foundation_tz', $html);
        $this->assertStringContainsString('SameSite=Lax', $html);
        $this->assertStringContainsString('max-age=31536000', $html);
        $this->assertStringContainsString('Intl.DateTimeFormat().resolvedOptions().timeZone', $html);
    }

    public function test_legacy_browser_names_map_to_the_canonical_zone(): void
    {
        $this->withTz('Asia/Calcutta')->get('/_tz')->assertContent('Asia/Kolkata');
        $this->withTz('Europe/Kiev')->get('/_tz')->assertContent('Europe/Kyiv');
        $this->withTz('Asia/Saigon')->get('/_tz')->assertContent('Asia/Ho_Chi_Minh');
    }

    public function test_abbreviations_and_offsets_in_the_cookie_are_rejected(): void
    {
        foreach (['+05:00', 'EST', 'GMT+5', 'Mars/Base'] as $junk) {
            $this->withTz($junk)->get('/_tz')->assertContent('UTC');
        }
    }

    public function test_utc_forces_the_zone_inside_a_request(): void
    {
        $this->actingAs($this->makeUser(['timezone' => 'Asia/Tokyo']));
        $this->withTz('Europe/Paris');
        Route::middleware('web')->get('/_tz-forced', fn () => Timezone::current().'|'.Timezone::utc(fn () => Timezone::current()).'|'.Timezone::current());

        $this->get('/_tz-forced')->assertContent('Asia/Tokyo|UTC|Asia/Tokyo');
    }
}
