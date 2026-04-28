<?php

declare(strict_types=1);

namespace Logophpile\Emoji;

/**
 * Fetches an emoji SVG from a CDN set.
 *
 * @throws \RuntimeException on network failure or unrecognised response.
 */
class SvgFetcher
{
    public function fetch(string $emoji, string $set): string
    {
        $url = UrlBuilder::build($emoji, $set);

        $ctx = stream_context_create([
            'http' => [
                'timeout'         => 10,
                'follow_location' => true,
                'user_agent'      => 'Logophpile/1.0.0',
            ],
        ]);

        $svg = @file_get_contents($url, false, $ctx);

        if ($svg === false || !str_contains($svg, '<svg')) {
            throw new \RuntimeException(
                "Could not fetch {$set} SVG for '{$emoji}'." . PHP_EOL . PHP_EOL .
                "Tried: {$url}" . PHP_EOL . PHP_EOL .
                "Possible causes:" . PHP_EOL .
                "  - No internet connection" . PHP_EOL .
                "  - Emoji not in the {$set} set (try --set=twemoji or a different emoji)" . PHP_EOL . PHP_EOL .
                "To use a local font instead (offline):" . PHP_EOL .
                "    logophpile {$emoji} --font=/path/to/NotoColorEmoji.ttf"
            );
        }

        return $svg;
    }
}
