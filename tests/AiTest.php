<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Sunlit\Foundation\Ai\Ai;
use Sunlit\Foundation\Ai\AiFile;
use Sunlit\Foundation\Ai\AiSettings;
use Sunlit\Foundation\Ai\Exceptions\AiBadReply;
use Sunlit\Foundation\Ai\Exceptions\AiException;
use Sunlit\Foundation\Ai\Exceptions\AiProviderFailed;
use Sunlit\Foundation\Ai\Exceptions\AiRateLimited;
use Sunlit\Foundation\Ai\Exceptions\AiTooLarge;
use Sunlit\Foundation\Ai\Exceptions\AiUnavailable;
use Sunlit\Foundation\Ai\Exceptions\AiUnsupportedInput;

class AiTest extends AiTestCase
{
    public static function providers(): array
    {
        return [
            'anthropic' => ['anthropic', 'claude-sonnet-5-6', 'api.anthropic.com/v1/messages', 'x-api-key', 'key-anthropic-secret'],
            'openai' => ['openai', 'gpt-6.2-sol', 'api.openai.com/v1/responses', 'Authorization', 'Bearer key-openai-secret'],
            'gemini' => ['gemini', 'gemini-3.8-flash', 'generativelanguage.googleapis.com/v1beta/interactions', 'x-goog-api-key', 'key-gemini-secret'],
        ];
    }

    #[DataProvider('providers')]
    public function test_the_same_call_sends_text_image_and_pdf_and_returns_shaped_data(string $provider, string $model, string $url, string $header, string $secret): void
    {
        $this->choose($provider, $model);
        Http::fake([$url => Http::response($this->response($provider, '{"title":"Milk","count":2,"note":null}'))]);

        $reply = app(Ai::class)->ask('What is this?', files: [$this->image(), $this->pdf()], schema: self::SCHEMA, instructions: 'Be brief.');

        $this->assertSame(['title' => 'Milk', 'count' => 2], $reply->data, 'a null for an optional property is dropped');
        $this->assertSame([1000, 200], [$reply->inputTokens, $reply->outputTokens]);
        $this->assertGreaterThan(0, $reply->cost);

        Http::assertSent(function (Request $request) use ($provider, $model, $header, $secret): bool {
            $body = $request->data();
            $schema = match ($provider) {
                'anthropic' => $body['output_config']['format']['schema'],
                'openai' => $body['text']['format']['schema'],
                'gemini' => $body['response_format']['schema'],
            };
            $parts = match ($provider) {
                'anthropic' => array_column($body['messages'][0]['content'], 'type'),
                'openai' => array_column($body['input'][0]['content'], 'type'),
                'gemini' => array_column($body['input'], 'type'),
            };

            $this->assertSame(match ($provider) {
                'openai' => ['input_image', 'input_file', 'input_text'],
                default => ['image', 'document', 'text'],
            }, $parts);
            $this->assertStringContainsString(base64_encode($this->image()->contents), str_replace('\\/', '/', $request->body()));
            $this->assertSame(['title', 'count', 'note'], $schema['required']);
            $this->assertFalse($schema['additionalProperties']);
            $this->assertArrayNotHasKey('minimum', $schema['properties']['count']);
            $this->assertSame($model, $body['model']);
            if ($provider !== 'anthropic') {
                $this->assertFalse($body['store']);
            }

            return $request->header($header)[0] === $secret && ! str_contains($request->url(), 'secret');
        });

        $row = DB::table('foundation_ai_usage')->sole();
        $this->assertSame([1, 1, 1000, 200], [(int) $row->ok, (int) $row->billed, (int) $row->input_tokens, (int) $row->output_tokens]);
        $this->assertStringNotContainsString('Milk', (string) json_encode($row));
    }

    public function test_without_a_key_model_or_price_ai_is_unavailable_and_nothing_is_sent(): void
    {
        Http::fake();
        $ai = app(Ai::class);
        $this->assertFalse($ai->available());

        app(AiSettings::class)->choose('openai', 'gpt-6.2-sol');
        $this->assertFalse($ai->available(), 'no key');

        app(AiSettings::class)->setKey('openai', 'k');
        $this->assertTrue($ai->available());

        app(AiSettings::class)->choose('openai', 'some-new-model');
        $this->assertFalse($ai->available(), 'no price, so a spending limit could not hold');

        $this->assertThrows(fn () => $ai->ask('Hi'), AiUnavailable::class);

        config(['foundation.ai.enabled' => false]);
        $this->choose();
        $this->assertFalse($ai->available());
        Http::assertNothingSent();
    }

    public function test_files_that_cannot_be_read_or_are_too_big_are_refused_before_sending(): void
    {
        $this->choose('gemini', 'gemini-3.8-flash');
        Http::fake();
        $ai = app(Ai::class);

        $this->assertThrows(fn () => $ai->ask('Hi', files: [AiFile::fromContents('PK zip', 'a.pdf')]), AiUnsupportedInput::class);
        $this->assertThrows(fn () => $ai->ask('Hi', files: [AiFile::fromContents('GIF89a..', 'a.gif')]), AiUnsupportedInput::class);

        app(AiSettings::class)->setLimits(['max_file_mb' => 1]);
        $this->assertThrows(fn () => $ai->ask('Hi', files: [AiFile::fromContents('%PDF-'.str_repeat('x', 1_100_000))]), AiTooLarge::class);
        $this->assertThrows(fn () => $ai->ask(str_repeat('x', 200_001)), AiTooLarge::class);
        $this->assertThrows(fn () => $ai->ask('Hi', schema: ['type' => 'object', 'properties' => ['a' => ['oneOf' => []]]]), InvalidArgumentException::class);

        Http::assertNothingSent();
        $this->assertSame(0, DB::table('foundation_ai_usage')->count());
    }

    public static function failures(): array
    {
        return [
            'bad key' => [401, ['error' => ['message' => 'bad key-anthropic-secret']], AiProviderFailed::class],
            'rate limit' => [429, ['error' => ['type' => 'rate_limit_error']], AiRateLimited::class],
            'out of credit' => [429, ['error' => ['code' => 'insufficient_quota']], AiProviderFailed::class],
            'too large' => [413, [], AiTooLarge::class],
            'outage' => [529, [], AiProviderFailed::class],
        ];
    }

    #[DataProvider('failures')]
    public function test_provider_errors_have_their_own_exceptions_and_cost_nothing(int $status, array $body, string $class): void
    {
        $this->choose();
        Http::fake(['*' => Http::response($body, $status)]);

        try {
            app(Ai::class)->ask('Hi');
            $this->fail('expected '.$class);
        } catch (AiException $e) {
            $this->assertInstanceOf($class, $e);
            $this->assertStringNotContainsString('secret', $e->getMessage().$e->detail);
        }

        $row = DB::table('foundation_ai_usage')->sole();
        $this->assertSame([0, 0], [(int) $row->billed, (int) $row->cost]);
    }

    public function test_a_timeout_is_counted_and_a_refused_connection_is_not(): void
    {
        $this->choose();
        $errors = ['cURL error 28: Operation timed out', 'cURL error 7: Failed to connect'];
        Http::fake(function () use (&$errors) {
            throw new ConnectionException(array_shift($errors));
        });

        $this->assertThrows(fn () => app(Ai::class)->ask('Hi'), AiProviderFailed::class);
        $this->assertThrows(fn () => app(Ai::class)->ask('Hi'), AiProviderFailed::class);

        $this->assertSame([1, 0], DB::table('foundation_ai_usage')->orderBy('id')->pluck('billed')->map(fn ($v) => (int) $v)->all());
        $this->assertGreaterThan(0, (int) DB::table('foundation_ai_usage')->orderBy('id')->value('cost'));
    }

    public static function badReplies(): array
    {
        return [
            'not JSON' => ['anthropic', 'claude-sonnet-5-6', 'Sorry', []],
            'wrong shape' => ['openai', 'gpt-6.2-sol', '{"title":"Milk","count":0}', []],
            'cut off' => ['anthropic', 'claude-sonnet-5-6', '{}', ['stop_reason' => 'max_tokens']],
            'blocked' => ['gemini', 'gemini-3.8-flash', '{}', ['status' => 'failed']],
        ];
    }

    #[DataProvider('badReplies')]
    public function test_a_reply_that_cannot_be_used_is_an_error_and_still_counts(string $provider, string $model, string $text, array $change): void
    {
        $this->choose($provider, $model);
        Http::fake(['*' => Http::response(array_replace($this->response($provider, $text), $change))]);

        $this->assertThrows(fn () => app(Ai::class)->ask('Hi', schema: self::SCHEMA), AiBadReply::class);

        $row = DB::table('foundation_ai_usage')->sole();
        $this->assertSame([0, 1], [(int) $row->ok, (int) $row->billed]);
        $this->assertGreaterThan(0, (int) $row->cost);
    }
}
