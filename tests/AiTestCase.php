<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Support\Facades\Http;
use Sunlit\Foundation\Ai\AiFile;
use Sunlit\Foundation\Ai\AiSettings;

abstract class AiTestCase extends TestCase
{
    protected const SCHEMA = [
        'type' => 'object',
        'properties' => [
            'title' => ['type' => 'string', 'maxLength' => 40],
            'count' => ['type' => 'integer', 'minimum' => 1],
            'note' => ['type' => 'string'],
        ],
        'required' => ['title', 'count'],
    ];

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('foundation.ai.enabled', true);
        $app['config']->set('foundation.admin.routes', true);
        $app['config']->set('foundation.legal.routes', true);
        $app['config']->set('auth.providers.users.model', User::class);
    }

    protected function defineDatabaseMigrations(): void
    {
        parent::defineDatabaseMigrations();
        $this->loadMigrationsFrom(__DIR__.'/../database/ai');
    }

    protected function defineRoutes($router): void
    {
        $router->get('/login', fn () => 'login')->name('login');
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    protected function choose(string $provider = 'anthropic', string $model = 'claude-sonnet-5-6'): void
    {
        $settings = app(AiSettings::class);
        $settings->setKey($provider, "key-$provider-secret");
        $settings->choose($provider, $model);
    }

    protected function image(): AiFile
    {
        return AiFile::fromContents("\x89PNG\r\n\x1a\nfake-image", 'photo.png');
    }

    protected function pdf(): AiFile
    {
        return AiFile::fromContents("%PDF-1.7\n1 0 obj << /Type /Page >>\n%%EOF", 'letter.pdf');
    }

    /** A successful reply in each provider's own shape. */
    protected function response(string $provider, string $text, int $in = 1000, int $out = 200): array
    {
        return match ($provider) {
            'anthropic' => ['content' => [['type' => 'thinking', 'thinking' => ''], ['type' => 'text', 'text' => $text]], 'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => $in, 'output_tokens' => $out]],
            'openai' => ['status' => 'completed', 'output' => [['type' => 'reasoning'], ['type' => 'message', 'content' => [['type' => 'output_text', 'text' => $text]]]], 'usage' => ['input_tokens' => $in, 'output_tokens' => $out]],
            'gemini' => ['status' => 'completed', 'steps' => [['type' => 'thought'], ['type' => 'model_output', 'content' => [['type' => 'text', 'text' => $text]]]], 'usage' => ['total_input_tokens' => $in, 'total_output_tokens' => $out - 50, 'total_thought_tokens' => 50]],
        };
    }
}
