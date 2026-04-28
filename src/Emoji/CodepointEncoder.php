<?php

declare(strict_types=1);

namespace Logophpile\Emoji;

/**
 * Encodes an emoji string into its constituent hex codepoint strings,
 * stripping U+FE0F variation selectors but preserving ZWJ (U+200D).
 */
class CodepointEncoder
{
    /**
     * @return list<string>
     */
    public static function encode(string $emoji, bool $uppercase = false): array
    {
        $codepoints = [];
        $i          = 0;
        $len        = strlen($emoji);

        while ($i < $len) {
            $byte = ord($emoji[$i]);

            if ($byte < 0x80) {
                $cp = $byte;
                $i++;
            } elseif ($byte < 0xE0) {
                $cp = (($byte & 0x1F) << 6) | (ord($emoji[$i + 1]) & 0x3F);
                $i += 2;
            } elseif ($byte < 0xF0) {
                $cp = (($byte & 0x0F) << 12)
                    | ((ord($emoji[$i + 1]) & 0x3F) << 6)
                    | (ord($emoji[$i + 2]) & 0x3F);
                $i += 3;
            } else {
                $cp = (($byte & 0x07) << 18)
                    | ((ord($emoji[$i + 1]) & 0x3F) << 12)
                    | ((ord($emoji[$i + 2]) & 0x3F) << 6)
                    | (ord($emoji[$i + 3]) & 0x3F);
                $i += 4;
            }

            // Strip variation selector U+FE0F
            if ($cp !== 0xFE0F) {
                $hex          = dechex($cp);
                $codepoints[] = $uppercase ? strtoupper($hex) : $hex;
            }
        }

        return $codepoints;
    }
}
