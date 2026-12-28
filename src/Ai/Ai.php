<?php

namespace Sunlit\Foundation\Ai;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use InvalidArgumentException;
use SplFileInfo;
use Sunlit\Foundation\Ai\Exceptions\AiBadReply;
use Sunlit\Foundation\Ai\Exceptions\AiException;
use Sunlit\Foundation\Ai\Exceptions\AiProviderFailed;
use Sunlit\Foundation\Ai\Exceptions\AiRateLimited;
use Sunlit\Foundation\Ai\Exceptions\AiTooLarge;
use Sunlit\Foundation\Ai\Exceptions\AiUnavailable;
use Sunlit\Foundation\Ai\Exceptions\AiUnsupportedInput;

/**
 * AI requests for app code, whichever provider an admin chose (README "AI").
 *
 * ```php
 * $ai = app(Ai::class);
 * if ($ai->available()) {
 *     $reply = $ai->ask('What is on this receipt?', files: [AiFile::fromPath($photo)], schema: $schema, tenant: $household);
 *     $reply->data; // matches $schema
 * }
 * ```
 */
class Ai
{
    private ?Closure $tenantLimit = null;

    public function __construct(
        protected readonly AiSettings $settings,
        private readonly UsageLedger $ledger,
    ) {}

    /** Turned on, set up with a provider, key and model, and ready to be asked. */
    public function available(): bool
    {
        return $this->setup() !== null;
    }

    /** The active provider's name, for telling people where their data goes. */
    public function providerLabel(): ?string
    {
        return ($setup = $this->setup()) ? $this->settings->provider($setup['provider'])->label() : null;
    }

    /**
     * Give some tenants another monthly limit than the admin's, such as by plan. The callback gets
     * what was passed as `tenant`; returning null keeps the admin's limit.
     *
     * @param  Closure(mixed): ?AiLimit  $callback
     */
    public function tenantLimitUsing(Closure $callback): void
    {
        $this->tenantLimit = $callback;
    }

    /**
     * Ask the active provider one thing. Limits are checked before anything is sent. Don't call it
     * inside a database transaction: a rollback would take the usage record with it.
     *
     * @param  list<AiFile|SplFileInfo>  $files  images and PDFs
     * @param  array<string, mixed>|null  $schema  JSON Schema the reply must match (see Schema)
     * @param  Model|int|string|null  $person  who is asking; the signed-in user when left out
     * @param  Model|int|string|null  $tenant  what the request belongs to (household, campaign)
     *
     * @throws AiException
     */
    public function ask(string $prompt, array $files = [], ?array $schema = null, ?string $instructions = null, mixed $person = null, mixed $tenant = null, ?int $maxOutputTokens = null): AiReply
    {
        $setup = $this->setup() ?? throw new AiUnavailable;
        $provider = $this->settings->provider($setup['provider']);

        $request = $this->prepare($prompt, $files, $schema, $instructions, $person, $tenant, $maxOutputTokens);

        $this->checkInput($request, $provider->accepts(), $provider->maxRequestBytes(), $provider->maxImageBytes());

        $strict = $schema === null ? null : Schema::strict($schema);
        $tokens = $this->estimateTokens($request, $strict);
        $estimate = $this->cost($setup['price'], $tokens, $request->maxOutputTokens);

        $id = $this->ledger->reserve(
            $setup['provider'],
            $setup['model'],
            $this->personKey($request->person),
            $this->tenantKey($request->tenant),
            $request->tenant === null || $this->tenantLimit === null ? null : ($this->tenantLimit)($request->tenant),
            $estimate,
        );

        try {
            $response = $provider->send($setup['key'], $setup['model'], $request, $strict, (int) config('foundation.ai.timeout', 120));
        } catch (ConnectionException $e) {
            // Never connected is free. A timeout may well have been answered and billed.
            $sent = ! preg_match('/cURL error (5|6|7|35|60)\b/', $e->getMessage());
            $this->ledger->settle($id, ok: false, billed: $sent);

            throw $this->failed(new AiProviderFailed(detail: $sent ? 'The provider did not answer in time.' : 'The provider could not be reached.'));
        }

        if (! $response->successful()) {
            $this->ledger->settle($id, ok: false, billed: false);

            throw $this->failed($this->error($response, $setup['key']));
        }

        $read = $provider->read($response);
        $input = $read['input'];
        $output = $read['output'];
        $cost = $input === null || $output === null ? $estimate : $this->cost($setup['price'], $input, $output);
        $data = null;
        $problem = $read['problem'] !== null ? 'The answer was not finished: '.$read['problem'].'.' : null;

        if ($problem === null && $schema !== null) {
            $decoded = json_decode($read['text'], true);
            [$data, $mismatch] = is_array($decoded) ? Schema::match($decoded, $schema) : [null, 'it is not JSON'];
            $problem = $mismatch === null ? null : 'The answer did not match the asked shape: '.$mismatch.'.';
        } elseif ($problem === null && $read['text'] === '') {
            $problem = 'The answer was empty.';
        }

        $this->ledger->settle($id, ok: $problem === null, billed: true, input: $input, output: $output, cost: $cost);

        if ($problem !== null) {
            throw $this->failed(new AiBadReply(detail: $problem));
        }

        return new AiReply($read['text'], $data, $setup['provider'], $setup['model'], $input ?? 0, $output ?? 0, $cost / 1_000_000);
    }

    /**
     * Check the saved key and model against the provider without spending anything.
     * Null when they work, else what is wrong.
     */
    public function testConnection(): ?string
    {
        $setup = $this->setup();

        if ($setup === null) {
            return __('Choose a model and save its provider\'s key first.');
        }

        try {
            $response = $this->settings->provider($setup['provider'])->lookup($setup['key'], $setup['model']);
        } catch (ConnectionException) {
            return __('The provider could not be reached.');
        }

        return $response->successful() ? null : $this->error($response, $setup['key'])->detail;
    }

    /** Stand in for the provider in tests: no HTTP, no database, no limits. */
    public static function fake(mixed ...$replies): AiFake
    {
        $fake = app()->make(AiFake::class);

        foreach ($replies as $reply) {
            $fake->reply($reply);
        }

        app()->instance(self::class, $fake);

        return $fake;
    }

    /** @return array{provider: string, model: string, key: string, price: array<string, mixed>}|null */
    private function setup(): ?array
    {
        if (! AiSettings::enabled() || ! $this->settings->migrated()) {
            return null;
        }

        [$provider, $model] = $this->settings->active();

        if ($provider === null || $model === null || ($key = $this->settings->key($provider)) === null || ($price = $this->settings->price($provider, $model)) === null) {
            return null;
        }

        return compact('provider', 'model', 'key', 'price');
    }

    /**
     * @param  list<AiFile|SplFileInfo>  $files
     * @param  array<string, mixed>|null  $schema
     */
    protected function prepare(string $prompt, array $files, ?array $schema, ?string $instructions, mixed $person, mixed $tenant, ?int $maxOutputTokens): AiRequest
    {
        if ($schema !== null) {
            Schema::assertSupported($schema);
        }

        $files = array_map(fn ($file) => match (true) {
            $file instanceof AiFile => $file,
            $file instanceof SplFileInfo => AiFile::fromPath($file, method_exists($file, 'getClientOriginalName') ? $file->getClientOriginalName() : null),
            default => throw new InvalidArgumentException('AI files are AiFile or SplFileInfo (an uploaded file).'),
        }, array_values($files));

        return new AiRequest($prompt, $files, $schema, $instructions, $person ?? auth()->user(), $tenant, $maxOutputTokens ?? (int) config('foundation.ai.max_output_tokens', 4096));
    }

    /** @param  list<string>  $accepts */
    protected function checkInput(AiRequest $request, array $accepts, int $maxBytes, int $maxImageBytes): void
    {
        $text = mb_strlen($request->prompt) + mb_strlen((string) $request->instructions) + strlen((string) json_encode($request->schema));

        if ($text > (int) config('foundation.ai.limits.max_prompt_chars') || count($request->files) > (int) config('foundation.ai.limits.max_files')) {
            throw new AiTooLarge(detail: 'Too much text or too many files.');
        }

        $maxFile = (int) round((float) $this->settings->limit('max_file_mb') * 1024 * 1024);
        $maxBytes = min($maxBytes, (int) round((float) $this->settings->limit('max_request_mb') * 1024 * 1024));
        $total = 0;

        foreach ($request->files as $file) {
            if (! in_array($file->mime, $accepts, true)) {
                throw new AiUnsupportedInput(detail: 'A file of type '.$file->mime.'.');
            }

            $total += $file->size();

            if ($file->size() > ($file->isPdf() ? $maxFile : min($maxFile, $maxImageBytes)) || $total > $maxBytes) {
                throw new AiTooLarge(detail: 'The files are over the size limit.');
            }

            if ($file->visiblePages() > (int) config('foundation.ai.limits.max_pages')) {
                throw new AiTooLarge(detail: 'The PDF has too many pages.');
            }
        }
    }

    /**
     * More input tokens than the request can plausibly be: a byte of text is at most a token, and
     * images and PDF pages are counted generously. A PDF whose pages are hidden is judged by size.
     *
     * @param  array<string, mixed>|null  $schema
     */
    private function estimateTokens(AiRequest $request, ?array $schema): int
    {
        $tokens = 1000 + strlen($request->prompt) + strlen((string) $request->instructions) + ($schema ? strlen((string) json_encode($schema)) : 0);

        foreach ($request->files as $file) {
            $tokens += $file->isPdf()
                ? 5000 * min((int) config('foundation.ai.limits.max_pages'), max(1, $file->visiblePages(), (int) ceil($file->size() / 50_000)))
                : 10_000;
        }

        return $tokens;
    }

    /**
     * Millionths of a USD: a price per million tokens is the same number per token.
     *
     * @param  array<string, mixed>  $price
     */
    private function cost(array $price, int $input, int $output): int
    {
        [$in, $out] = [$price['input'], $price['output']];

        if (isset($price['over']) && $input > $price['over'][0]) {
            [, $in, $out] = $price['over'];
        }

        return (int) ceil($input * $in + $output * $out);
    }

    private function error(Response $response, string $key): AiException
    {
        $status = $response->status();
        $message = $response->json('error.message') ?? $response->json('message') ?? '';
        $message = mb_substr(str_replace($key, '[key]', is_string($message) ? $message : ''), 0, 300);
        $detail = trim("The provider answered $status. $message");
        $code = (string) ($response->json('error.details.error_code') ?? $response->json('error.code') ?? $response->json('error.type') ?? '');

        return match (true) {
            $status === 401 || $status === 403 => new AiProviderFailed(detail: "The provider refused the key. $detail"),
            $status === 404 => new AiProviderFailed(detail: "The provider does not know that model. $detail"),
            $status === 413 || str_contains($code, 'context_length') => new AiTooLarge(detail: $detail),
            // A 429 for an empty account or a spent budget won't pass by waiting.
            $status === 429 && preg_match('/quota|spend|balance|usage_limit/', $code) === 1 => new AiProviderFailed(detail: "The provider account is out of credit or quota. $detail"),
            $status === 429 => new AiRateLimited(detail: $detail),
            default => new AiProviderFailed(detail: $detail),
        };
    }

    private function failed(AiException $e): AiException
    {
        logger()->warning('AI request failed: '.$e->detail);

        return $e;
    }

    private function personKey(mixed $person): ?string
    {
        return $person === null ? null : (string) ($person instanceof Model ? $person->getKey() : $person);
    }

    private function tenantKey(mixed $tenant): ?string
    {
        return $tenant === null ? null : (string) ($tenant instanceof Model ? $tenant->getMorphClass().':'.$tenant->getKey() : $tenant);
    }
}
