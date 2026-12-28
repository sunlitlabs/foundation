<?php

namespace Sunlit\Foundation\Ai\Providers;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Sunlit\Foundation\Ai\AiFile;
use Sunlit\Foundation\Ai\AiRequest;

/**
 * One brand of AI. A provider only shapes the request and reads the answer; limits, accounting
 * and errors are the same for all of them, in Ai.
 */
abstract class Provider
{
    abstract public function label(): string;

    /** @return list<string> mime types the provider reads */
    public function accepts(): array
    {
        return ['image/jpeg', 'image/png', 'image/webp', 'image/gif', AiFile::PDF];
    }

    /** The most file bytes (before encoding) the provider takes in one request. */
    abstract public function maxRequestBytes(): int;

    /** The most bytes one image may be. */
    public function maxImageBytes(): int
    {
        return $this->maxRequestBytes();
    }

    /** @param  array<string, mixed>|null  $schema  already in strict form */
    abstract public function send(string $key, string $model, AiRequest $request, ?array $schema, int $timeout): Response;

    /** A free call that shows the key works and the model exists. */
    abstract public function lookup(string $key, string $model): Response;

    /**
     * Read a successful response. $problem is why the text can't be used (cut off, refused),
     * token counts are null when the provider did not report them.
     *
     * @return array{text: string, problem: string|null, input: int|null, output: int|null}
     */
    abstract public function read(Response $response): array;

    protected function http(int $timeout): PendingRequest
    {
        // No retries (a retried request can be billed twice) and no redirects (the key is in a header).
        return Http::acceptJson()->timeout($timeout)->connectTimeout(10)->withoutRedirecting();
    }
}
