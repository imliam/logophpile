<?php

declare(strict_types=1);

namespace Logophpile\ImageMagick;

/**
 * Lists fonts available to ImageMagick on the current system.
 */
class FontLister
{
    public function __construct(private readonly string $convert) {}

    /**
     * Returns font name => display label, sorted by name.
     * Returns [] if no fonts can be discovered.
     */
    public function list(): array
    {
        // Try ImageMagick's own font registry first
        $raw = shell_exec($this->convert . ' -list font 2>/dev/null');

        if ($raw !== null && $raw !== '') {
            preg_match_all('/^\s*Font:\s*(.+)$/m', $raw, $matches);
            $fonts = array_unique(array_map('trim', $matches[1] ?? []));
            $fonts = array_filter($fonts, fn ($f) => $f !== '' && !str_starts_with($f, '@'));

            if (count($fonts) > 0) {
                sort($fonts);
                return array_combine($fonts, $fonts);
            }
        }

        // Fall back to scanning common font directories per OS
        $home = rtrim($_SERVER['HOME'] ?? '', '/');
        $dirs = match (PHP_OS_FAMILY) {
            'Darwin'  => [
                '/System/Library/Fonts',
                '/System/Library/Fonts/Supplemental',
                '/Library/Fonts',
                $home . '/Library/Fonts',
            ],
            'Windows' => [
                ($_SERVER['SystemRoot'] ?? 'C:\\Windows') . '\\Fonts',
                ($home ?: 'C:\\Users\\Public') . '\\AppData\\Local\\Microsoft\\Windows\\Fonts',
            ],
            default   => [
                '/usr/share/fonts',
                '/usr/local/share/fonts',
                $home . '/.fonts',
                $home . '/.local/share/fonts',
            ],
        };

        $fonts = [];
        foreach ($dirs as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            $iter = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(
                $dir,
                \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::FOLLOW_SYMLINKS,
            ));
            foreach ($iter as $file) {
                if (!in_array(strtolower($file->getExtension()), ['ttf', 'otf'], strict: true)) {
                    continue;
                }
                $name         = $file->getBasename('.' . $file->getExtension());
                $label        = str_replace(['_', '-'], ' ', $name);
                $fonts[$file->getPathname()] = $label;
            }
        }

        if ($fonts === []) {
            return [];
        }

        asort($fonts);
        return $fonts;
    }
}
