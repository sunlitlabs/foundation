<?php

namespace Sunlit\Foundation\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use RuntimeException;

/**
 * QR codes as inline SVG, for invite and join links people scan with their phone camera.
 * Needs bacon/bacon-qr-code (suggested, not required, so apps without QR codes stay lean).
 */
final class QrCode
{
    public static function svg(string $text, int $size = 240, int $margin = 2): string
    {
        if (! class_exists(Writer::class)) {
            throw new RuntimeException('QrCode needs bacon/bacon-qr-code: composer require bacon/bacon-qr-code');
        }

        $svg = (new Writer(new ImageRenderer(new RendererStyle($size, $margin), new SvgImageBackEnd)))->writeString($text);

        // Drop the XML declaration so the SVG can sit inside HTML.
        return trim((string) preg_replace('/^<\?xml[^>]*\?>/', '', $svg));
    }
}
