<?php

namespace Sunlit\Foundation\Ai;

use Closure;
use LogicException;
use PHPUnit\Framework\Assert;
use Sunlit\Foundation\Ai\Exceptions\AiBadReply;
use Sunlit\Foundation\Ai\Exceptions\AiException;
use Sunlit\Foundation\Ai\Exceptions\AiUnavailable;

/**
 * Ai for tests, from Ai::fake(). Queue what it answers: a string (text), an array (data, checked
 * against the asked schema), an AiReply, an exception or exception class to throw, or a closure
 * given the AiRequest that returns one of those. The last one keeps answering.
 */
class AiFake extends Ai
{
    /** @var list<mixed> */
    private array $replies = [];

    /** @var list<AiRequest> */
    private array $asked = [];

    private bool $isAvailable = true;

    public function reply(mixed $reply): static
    {
        $this->replies[] = $reply;

        return $this;
    }

    /** @param  class-string<AiException>|AiException  $exception */
    public function fail(string|AiException $exception): static
    {
        return $this->reply(is_string($exception) ? new $exception : $exception);
    }

    public function unavailable(): static
    {
        $this->isAvailable = false;

        return $this;
    }

    public function available(): bool
    {
        return $this->isAvailable;
    }

    public function providerLabel(): ?string
    {
        return $this->isAvailable ? 'Fake AI' : null;
    }

    public function testConnection(): ?string
    {
        return $this->isAvailable ? null : 'Unavailable.';
    }

    public function ask(string $prompt, array $files = [], ?array $schema = null, ?string $instructions = null, mixed $person = null, mixed $tenant = null, ?int $maxOutputTokens = null): AiReply
    {
        if (! $this->isAvailable) {
            throw new AiUnavailable;
        }

        $request = $this->prepare($prompt, $files, $schema, $instructions, $person, $tenant, $maxOutputTokens);
        $this->checkInput($request, ['image/jpeg', 'image/png', 'image/webp', 'image/gif', AiFile::PDF], PHP_INT_MAX, PHP_INT_MAX);
        $this->asked[] = $request;

        if ($this->replies === []) {
            throw new LogicException('Ai::fake() has no reply queued.');
        }

        $reply = count($this->replies) > 1 ? array_shift($this->replies) : $this->replies[0];
        $reply = $reply instanceof Closure ? $reply($request) : $reply;

        if ($reply instanceof AiException) {
            throw $reply;
        }

        if ($reply instanceof AiReply) {
            return $reply;
        }

        if (is_string($reply)) {
            return $schema === null ? new AiReply($reply) : throw new AiBadReply(detail: 'The fake answered with text where data was asked for.');
        }

        [$data, $mismatch] = $schema === null ? [$reply, null] : Schema::match($reply, $schema);

        if ($mismatch !== null) {
            throw new AiBadReply(detail: $mismatch);
        }

        return new AiReply((string) json_encode($reply), $data);
    }

    /** @param  (Closure(AiRequest): bool)|null  $match */
    public function assertAsked(?Closure $match = null): void
    {
        Assert::assertNotEmpty(array_filter($this->asked, $match ?? fn () => true), 'No matching AI request was made.');
    }

    public function assertNothingAsked(): void
    {
        Assert::assertSame([], $this->asked, 'An AI request was made.');
    }
}
