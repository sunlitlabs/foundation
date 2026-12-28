<?php

namespace Sunlit\Foundation\Ai\Providers;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Sunlit\Foundation\Ai\AiFile;
use Sunlit\Foundation\Ai\AiRequest;

/** https://ai.google.dev/api/interactions — the Interactions API, with server-side storage off. */
class Gemini extends Provider
{
    private const URL = 'https://generativelanguage.googleapis.com/v1beta';

    public function label(): string
    {
        return 'Google Gemini';
    }

    public function accepts(): array
    {
        return ['image/jpeg', 'image/png', 'image/webp', AiFile::PDF];
    }

    public function maxRequestBytes(): int
    {
        return 14 * 1024 * 1024; // 20 MB once encoded, the lower of the documented inline limits
    }

    public function send(string $key, string $model, AiRequest $request, ?array $schema, int $timeout): Response
    {
        $input = [];

        foreach ($request->files as $file) {
            $input[] = ['type' => $file->isPdf() ? 'document' : 'image', 'mime_type' => $file->mime, 'data' => $file->base64()];
        }

        $input[] = ['type' => 'text', 'text' => $request->prompt];

        return $this->client($key, $timeout)->post(self::URL.'/interactions', array_filter([
            'model' => $model,
            'system_instruction' => $request->instructions,
            'generation_config' => ['max_output_tokens' => $request->maxOutputTokens],
            'store' => false,
            'input' => $input,
            'response_format' => $schema ? ['type' => 'text', 'mime_type' => 'application/json', 'schema' => $schema] : null,
        ], fn ($value) => $value !== null));
    }

    public function lookup(string $key, string $model): Response
    {
        return $this->client($key, 20)->get(self::URL.'/models/'.rawurlencode($model));
    }

    public function read(Response $response): array
    {
        $status = $response->json('status');
        $usage = $response->json('usage');

        return [
            'text' => collect((array) $response->json('steps'))->where('type', 'model_output')
                ->flatMap(fn ($step) => (array) ($step['content'] ?? []))->where('type', 'text')->pluck('text')->implode(''),
            'problem' => $status === 'completed' ? null : (string) ($status ?? 'no status'),
            'input' => isset($usage['total_input_tokens']) ? (int) $usage['total_input_tokens'] : null,
            // Thinking is billed as output and counted apart.
            'output' => isset($usage['total_output_tokens']) ? (int) $usage['total_output_tokens'] + (int) ($usage['total_thought_tokens'] ?? 0) : null,
        ];
    }

    private function client(string $key, int $timeout): PendingRequest
    {
        return $this->http($timeout)->withHeaders(['x-goog-api-key' => $key]);
    }
}
