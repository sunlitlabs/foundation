<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Sunlit\Foundation\Ai\Ai;
use Sunlit\Foundation\Ai\AiFile;
use Sunlit\Foundation\Ai\AiSettings;
use Sunlit\Foundation\Ai\Exceptions\AiBadReply;
use Sunlit\Foundation\Ai\Exceptions\AiOverLimit;
use Sunlit\Foundation\Ai\Exceptions\AiUnavailable;

class AiAdminTest extends AiTestCase
{
    public function test_an_admin_saves_a_key_and_model_and_the_key_is_never_shown_again(): void
    {
        $admin = $this->makeUser(['is_admin' => true]);
        $path = '/admin/system/ai-providers';

        $this->actingAs($this->makeUser())->get($path)->assertNotFound();
        $this->actingAs($admin)->get($path)->assertOk()->assertSee('Not set up')->assertSee('No monthly limit is set')->assertSee('AI providers');

        $this->actingAs($admin)->post($path, ['choice' => 'openai|gpt-6.2-sol', 'keys' => ['openai' => 'sk-very-secret']])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertStringNotContainsString('sk-very-secret', (string) DB::table('settings')->where('key', 'ai.key.openai')->value('value'));
        $this->assertTrue(app(Ai::class)->available());
        $this->actingAs($admin)->get($path)->assertOk()->assertSee('Ready')->assertSee('Saved here')->assertDontSee('sk-very-secret');

        // A blank key box keeps the key. Another model needs a price.
        $this->actingAs($admin)->post($path, ['choice' => 'openai|', 'other_model' => 'gpt-next', 'keys' => ['openai' => '']])->assertSessionHasErrors('input_price');
        $this->actingAs($admin)->post($path, ['choice' => 'openai|', 'other_model' => 'gpt-next', 'input_price' => 1, 'output_price' => 2])->assertSessionHasNoErrors();
        $this->assertSame(['openai', 'gpt-next'], app(AiSettings::class)->active());
        $this->assertTrue(app(Ai::class)->available());

        $this->actingAs($admin)->delete($path.'/keys/openai')->assertRedirect();
        $this->assertFalse(app(Ai::class)->available());
    }

    public function test_test_connection_looks_the_model_up_without_spending(): void
    {
        $this->choose();
        $admin = $this->makeUser(['is_admin' => true]);
        Http::fake(['api.anthropic.com/v1/models/claude-sonnet-5-6' => Http::sequence()->push(['id' => 'x'])->push(['error' => ['message' => 'no']], 401)]);

        $this->actingAs($admin)->post('/admin/system/ai-providers/test')->assertRedirect();
        $this->assertSame('success', session('foundation.toasts')[0]['tone']);

        session()->forget('foundation.toasts');
        $this->actingAs($admin)->post('/admin/system/ai-providers/test')->assertRedirect();
        $this->assertStringContainsString('refused the key', session('foundation.toasts')[0]['message']);
        $this->assertSame(0, DB::table('foundation_ai_usage')->count());
    }

    public function test_usage_is_shown_by_person_and_tenant_with_a_warning_near_the_cap(): void
    {
        $this->choose();
        Http::fake(['*' => Http::response($this->response('anthropic', 'OK', 10_000, 3000))]);
        $admin = $this->makeUser(['is_admin' => true, 'name' => 'Ada Admin']);
        $path = '/admin/system/ai-providers';

        app(Ai::class)->ask('Hi', person: $admin, tenant: 'household:7');

        $this->actingAs($admin)->post($path.'/limits', ['total_cost' => '1', 'person_requests' => '50'])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($admin)->get($path)->assertOk()->assertSee('Ada Admin')->assertSee('household:7')->assertSee('1 request')->assertSee('about $0.05')->assertDontSee('80% or more');

        app(AiSettings::class)->setLimits(['total_cost' => 0.06]);
        $this->actingAs($admin)->get($path)->assertSee('80% or more');
        $this->assertThrows(fn () => app(Ai::class)->ask('Hi'), AiOverLimit::class);
    }

    public function test_the_privacy_page_names_the_provider_only_while_ai_is_set_up(): void
    {
        $this->get('/privacy')->assertOk()->assertDontSee('Artificial intelligence');

        $this->choose('gemini', 'gemini-3.8-flash');
        $this->get('/privacy')->assertOk()->assertSee('Artificial intelligence')->assertSee('Google Gemini');
    }

    public function test_apps_can_fake_ai_in_their_tests(): void
    {
        $fake = Ai::fake(['title' => 'Milk', 'count' => 2]);

        $this->assertTrue(app(Ai::class)->available());
        $this->assertSame('Milk', app(Ai::class)->ask('Read it', files: [$this->image()], schema: self::SCHEMA)->data['title']);
        $fake->assertAsked(fn ($request) => $request->files[0]->mime === 'image/png');

        $fake = Ai::fake(['title' => 'Milk']);
        $this->assertThrows(fn () => app(Ai::class)->ask('Read it', schema: self::SCHEMA), AiBadReply::class);

        Ai::fake()->fail(AiOverLimit::class);
        $this->assertThrows(fn () => app(Ai::class)->ask('Read it'), AiOverLimit::class);

        $fake = Ai::fake()->unavailable();
        $this->assertFalse(app(Ai::class)->available());
        $this->assertThrows(fn () => app(Ai::class)->ask('Read it', files: [AiFile::fromContents('x')]), AiUnavailable::class);
        $fake->assertNothingAsked();
        Http::assertNothingSent();
    }
}
