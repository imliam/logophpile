<?php

declare(strict_types=1);

namespace Logophpile\Emoji;

/**
 * Fetches and caches the Unicode fully-qualified emoji list.
 * Cache lives at ~/.cache/logophpile/emoji.php.
 * Returns [] on network failure so callers can fall back to plain text input.
 */
class DataLoader
{
    public function load(): array
    {
        $cacheDir  = rtrim($_SERVER['HOME'] ?? sys_get_temp_dir(), '/') . '/.cache/logophpile';
        $cachePath = $cacheDir . '/emoji.php';

        if (file_exists($cachePath)) {
            return require $cachePath;
        }

        $data = \Laravel\Prompts\spin(
            callback: function () use ($cacheDir, $cachePath): array {
                $url = 'https://unicode.org/Public/emoji/latest/emoji-test.txt';
                $ctx = stream_context_create([
                    'http' => [
                        'timeout'    => 15,
                        'user_agent' => 'Logophpile/1.0.0',
                    ],
                ]);
                $raw = @file_get_contents($url, false, $ctx);

                if ($raw === false || $raw === '') {
                    return [];
                }

                $emojis = [];
                foreach (explode("\n", $raw) as $line) {
                    // Match: <codepoints> ; fully-qualified # <emoji> E<ver> <name>
                    if (!preg_match('/; fully-qualified\s+#\s+(\S+)\s+E[\d.]+\s+(.+)$/u', $line, $m)) {
                        continue;
                    }
                    $emojis[$m[1]] = $m[1] . '  ' . $m[2];
                }

                if ($emojis === []) {
                    return [];
                }

                @mkdir($cacheDir, 0755, true);
                file_put_contents($cachePath, '<?php return ' . var_export($emojis, true) . ';' . PHP_EOL);

                return $emojis;
            },
            message: 'Fetching emoji list...',
        );

        return $data;
    }
}
