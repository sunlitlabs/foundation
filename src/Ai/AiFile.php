<?php

namespace Sunlit\Foundation\Ai;

use InvalidArgumentException;
use SplFileInfo;

/**
 * An image or PDF to send with a request. The type is read from the content, never from the
 * name or what a browser said it was.
 */
final class AiFile
{
    public const PDF = 'application/pdf';

    private function __construct(
        public readonly string $contents,
        public readonly string $mime,
        public readonly string $name,
    ) {}

    public static function fromContents(string $contents, string $name = 'file'): self
    {
        return new self($contents, self::detect($contents), basename($name));
    }

    /** A path, or an uploaded file (Symfony's UploadedFile is an SplFileInfo). */
    public static function fromPath(string|SplFileInfo $file, ?string $name = null): self
    {
        $path = $file instanceof SplFileInfo ? $file->getPathname() : $file;
        $contents = is_file($path) ? file_get_contents($path) : false;

        if ($contents === false) {
            throw new InvalidArgumentException('The file to send to AI could not be read.');
        }

        return self::fromContents($contents, $name ?? basename($path));
    }

    public function isPdf(): bool
    {
        return $this->mime === self::PDF;
    }

    public function size(): int
    {
        return strlen($this->contents);
    }

    public function base64(): string
    {
        return base64_encode($this->contents);
    }

    /**
     * Pages of a PDF as far as they can be seen without parsing it. Zero when the page tree is
     * compressed out of sight.
     */
    public function visiblePages(): int
    {
        if (! $this->isPdf()) {
            return 0;
        }

        $pages = (int) preg_match_all('#/Type\s*/Page(?![a-zA-Z])#', $this->contents);
        preg_match_all('#/Type\s*/Pages\b[^>]{0,400}?/Count\s+(\d+)#', $this->contents, $counts);

        return max($pages, ...array_map('intval', $counts[1] ?: [0]));
    }

    private static function detect(string $contents): string
    {
        return match (true) {
            str_starts_with($contents, '%PDF-') => self::PDF,
            str_starts_with($contents, "\xFF\xD8\xFF") => 'image/jpeg',
            str_starts_with($contents, "\x89PNG\r\n\x1a\n") => 'image/png',
            str_starts_with($contents, 'GIF87a'), str_starts_with($contents, 'GIF89a') => 'image/gif',
            str_starts_with($contents, 'RIFF') && substr($contents, 8, 4) === 'WEBP' => 'image/webp',
            default => 'application/octet-stream',
        };
    }
}
