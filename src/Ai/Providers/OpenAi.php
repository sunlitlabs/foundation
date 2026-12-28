<?php

namespace Sunlit\Foundation\Ai\Providers;

use Illuminate\Http\Client\Response;
use Sunlit\Foundation\Ai\AiRequest;

/** https://developers.openai.com/api/docs — the Responses API, with server-side storage off. */
class OpenAi extends Provider
{
    private const URL = 'https://api.openai.com/v1';

    public function label(): string
    {
        return 'OpenAI';
    }

    public function maxRequestBytes(): int
    {
        return 50 * 1024 * 1024;
    }

    public function send(string $key, string $model, AiRequest $request, ?array $schema, int $timeout): Response
    {
        $content = [];

        foreach ($request->files as $file) {
            $data = 'data:'.$file->mime.';base64,'.$file->base64();
            $content[] = $file->isPdf()
                ? ['type' => 'input_file', 'filename' => preg_replace('/\.pdf$/i', '', $file->name).'.pdf', 'file_data' => $data]
                : ['type' => 'input_image', 'image_url' => $data];
        }

        $content[] = ['type' => 'input_text', 'text' => $request->prompt];

        return $this->http($timeout)->withToken($key)->post(self::URL.'/responses', array_filter([
            'model' => $model,
            'instructions' => $request->instructions,
            'max_output_tokens' => $request->maxOutputTokens,
            'store' => false,
            'input' => [['role' => 'user', 'content' => $content]],
            'text' => $schema ? ['format' => ['type' => 'json_schema', 'name' => 'reply', 'strict' => true, 'schema' => $schema]] : null,
        ], fn ($value) => $value !== null));
    }

    public function lookup(string $key, string $model): Response
    {
        return $this->http(20)->withToken($key)->get(self::URL.'/models/'.rawurlencode($model));
    }

    public function read(Response $response): array
    {
        $parts = collect((array) $response->json('output'))->where('type', 'message')->flatMap(fn ($item) => (array) ($item['content'] ?? []));
        $status = $response->json('status');
        $usage = $response->json('usage');

        return [
            'text' => $parts->where('type', 'output_text')->pluck('text')->implode(''),
            'problem' => match (true) {
                $status !== 'completed' => (string) ($response->json('incomplete_details.reason') ?? $status ?? 'no status'),
                $parts->contains('type', 'refusal') => 'refusal',
                default => null,
            },
            'input' => isset($usage['input_tokens']) ? (int) $usage['input_tokens'] : null,
            'output' => isset($usage['output_tokens']) ? (int) $usage['output_tokens'] : null, // includes reasoning
        ];
    }
}
