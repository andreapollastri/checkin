<?php

namespace App\Branding;

/**
 * The arithmetic behind a brand colour: one hex value in, the shades a readable interface needs out
 * (WCAG 2 contrast). Nothing here trusts its input: only #rgb and #rrggbb pass.
 */
final class Color
{
    /**
     * A colour as #rrggbb, lower case, or null when it is not one.
     */
    public static function normalize(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^#?([0-9a-f]{3}|[0-9a-f]{6})$/i', trim($value), $matches) !== 1) {
            return null;
        }

        $hex = strtolower($matches[1]);

        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        return '#'.$hex;
    }

    /**
     * @return array{int, int, int}
     */
    public static function rgb(string $hex): array
    {
        $hex = ltrim(self::normalize($hex) ?? '#000000', '#');

        return [(int) hexdec(substr($hex, 0, 2)), (int) hexdec(substr($hex, 2, 2)), (int) hexdec(substr($hex, 4, 2))];
    }

    /**
     * The colour with that much of another one in it (0: itself, 1: the other).
     */
    public static function mix(string $hex, string $with, float $amount): string
    {
        $amount = max(0.0, min(1.0, $amount));
        [$r, $g, $b] = self::rgb($hex);
        [$r2, $g2, $b2] = self::rgb($with);

        return sprintf(
            '#%02x%02x%02x',
            (int) round($r + ($r2 - $r) * $amount),
            (int) round($g + ($g2 - $g) * $amount),
            (int) round($b + ($b2 - $b) * $amount),
        );
    }

    /**
     * Relative luminance (WCAG 2).
     */
    public static function luminance(string $hex): float
    {
        $channels = array_map(function (int $channel): float {
            $value = $channel / 255;

            return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, self::rgb($hex));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    /**
     * The contrast ratio between two colours, from 1 (the same) to 21 (black on white).
     */
    public static function contrast(string $one, string $other): float
    {
        $a = self::luminance($one);
        $b = self::luminance($other);

        return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    }

    /**
     * The colour moved towards another one, a step at a time, until it reads on the background.
     */
    public static function readable(string $hex, string $background, string $towards, float $ratio = 4.5): string
    {
        $color = self::normalize($hex) ?? '#000000';

        for ($step = 1; $step <= 20 && self::contrast($color, $background) < $ratio; $step++) {
            $color = self::mix($hex, $towards, $step / 20);
        }

        return $color;
    }

    /**
     * What to write on the colour: white, or a very dark shade of it when white would not read.
     */
    public static function foreground(string $hex): string
    {
        return self::contrast($hex, '#ffffff') >= 3.0 ? '#ffffff' : self::mix($hex, '#000000', 0.88);
    }
}
