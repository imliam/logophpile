<?php

declare(strict_types=1);

namespace Logophpile\ImageMagick;

/**
 * Locates the ImageMagick binary on the current system.
 *
 * @throws \RuntimeException if ImageMagick is not installed.
 */
class Finder
{
    public function find(): string
    {
        foreach (['magick', 'convert'] as $binary) {
            $path = trim((string) shell_exec("which {$binary} 2>/dev/null"));
            if ($path === '') {
                continue;
            }
            $version = (string) shell_exec("{$binary} --version 2>/dev/null");
            if (str_contains($version, 'ImageMagick')) {
                return $binary;
            }
        }

        $instructions = match (PHP_OS_FAMILY) {
            'Darwin' => 'brew install imagemagick',
            'Linux'  => "sudo apt install imagemagick\n    # or: sudo dnf install imagemagick",
            default  => 'https://imagemagick.org/script/download.php',
        };

        throw new \RuntimeException(
            "ImageMagick is not installed." . PHP_EOL . PHP_EOL .
            "Install it with:" . PHP_EOL . PHP_EOL .
            "    {$instructions}"
        );
    }
}
