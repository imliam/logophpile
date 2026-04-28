<?php

declare(strict_types=1);

namespace Logophpile\Emoji;

/**
 * Builds CDN URLs for emoji SVGs from supported sets.
 *
 * Twemoji:  lowercase hex, '-' joined  (e.g. 1f98a.svg)
 * OpenMoji: uppercase hex, '-' joined  (e.g. 1F98A.svg)
 * Noto:     lowercase hex, '_' joined, 'emoji_u' prefix (e.g. emoji_u1f98a.svg)
 */
class UrlBuilder
{
    public static function build(string $emoji, string $set): string
    {
        $lower = CodepointEncoder::encode($emoji, uppercase: false);
        $upper = CodepointEncoder::encode($emoji, uppercase: true);

        return match ($set) {
            'twemoji'  => 'https://cdn.jsdelivr.net/gh/jdecked/twemoji@latest/assets/svg/'
                . implode('-', $lower) . '.svg',
            'openmoji' => 'https://cdn.jsdelivr.net/gh/hfg-gmuend/openmoji@latest/color/svg/'
                . implode('-', $upper) . '.svg',
            'noto'     => 'https://cdn.jsdelivr.net/gh/googlefonts/noto-emoji@main/svg/emoji_u'
                . implode('_', $lower) . '.svg',
            default    => throw new \InvalidArgumentException(
                "Unknown emoji set '{$set}'. Valid sets: twemoji, openmoji, noto",
            ),
        };
    }
}
