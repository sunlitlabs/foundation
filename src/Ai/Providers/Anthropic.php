<?php

namespace Sunlit\Foundation\Ai\Providers;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Sunlit\Foundation\Ai\AiRequest;

/** https://platform.claude.com/docs — the Messages API. */
class Anthropic extends Provider
{
    private const URL = 'https://api.anthropic.com/v1';

    public function label(): string
    {
        return 'Anthropic';
    }

    public function maxRequestBytes(): int
    {
        return 90 * 1024 * 1024; // the API takes 128 MB of base64
    }

    public function maxImageBytes(): int
    {
        return 7 * 1024 * 1024; // 10 MB of base64
    }

    public function send(string $key, string $model, AiRequest $request, ?array $schema, int $timeout): Response
    {
        $content = [];

        foreach ($request->files as $file) {
            $content[] = [
                'type' => $file->isPdf() ? 'document' : 'image',
                'source' => ['type' => 'base64', 'media_type' => $file->mime, 'data' => $file->base64()],
            ];
        }

        $content[] = ['type' => 'text', 'text' => $request->prompt];

        return $this->client($key, $timeout)->post(self::URL.'/messages', array_filter([
            'model' => $model,
            'max_tokens' => $request->maxOutputTokens,
            'system' => $request->instructions,
            'messages' => [['role' => 'user', 'content' => $content]],
            'output_config' => $schema ? ['format' => ['type' => 'json_schema', 'schema' => $schema]] : null,
        ], fn ($value) => $value !== null));
    }

    public function lookup(string $key, string $model): Response
    {
        return $this->client($key, 20)->get(self::URL.'/models/'.rawurlencode($model));
    }

    public function read(Response $response): array
    {
        $usage = $response->json('usage');
        $stop = $response->json('stop_reason');

        return [
            // Thinking blocks come first on current models; only the text is the answer.
            'text' => collect((array) $response->json('content'))->where('type', 'text')->pluck('text')->implode(''),
            'problem' => in_array($stop, ['end_turn', 'stop_sequence'], true) ? null : (string) ($stop ?? 'no stop reason'),
            'input' => isset($usage['input_tokens']) ? (int) $usage['input_tokens'] + (int) ($usage['cache_creation_input_tokens'] ?? 0) + (int) ($usage['cache_read_input_tokens'] ?? 0) : null,
            'output' => isset($usage['output_tokens']) ? (int) $usage['output_tokens'] : null,
        ];
    }

    private function client(string $key, int $timeout): PendingRequest
    {
        return $this->http($timeout)->withHeaders(['x-api-key' => $key, 'anthropic-version' => '2026-10-21']);
    }
}
