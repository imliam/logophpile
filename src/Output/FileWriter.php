<?php

declare(strict_types=1);

namespace Logophpile\Output;

/**
 * Writes output files (manifests, SVG files) to the icon output directory.
 */
class FileWriter
{
    public function __construct(private readonly string $outputDir) {}

    public function writeManifest(string $name, string $backgroundColor, string $themeColor): void
    {
        $manifest = [
            'name'             => $name,
            'short_name'       => $name,
            'icons'            => [
                ['src' => '/android-chrome-192x192.png', 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => '/android-chrome-512x512.png', 'sizes' => '512x512', 'type' => 'image/png'],
            ],
            'theme_color'      => $themeColor,
            'background_color' => $backgroundColor,
            'display'          => 'standalone',
        ];

        file_put_contents(
            $this->outputDir . '/site.webmanifest',
            json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL,
        );
    }

    public function writeBrowserConfig(string $backgroundColor): void
    {
        $xml = '<?xml version="1.0" encoding="utf-8"?>' . "\n"
             . '<browserconfig>' . "\n"
             . '  <msapplication>' . "\n"
             . '    <tile>' . "\n"
             . '      <square150x150logo src="/mstile-150x150.png"/>' . "\n"
             . '      <TileColor>' . $backgroundColor . '</TileColor>' . "\n"
             . '    </tile>' . "\n"
             . '  </msapplication>' . "\n"
             . '</browserconfig>' . "\n";

        file_put_contents($this->outputDir . '/browserconfig.xml', $xml);
    }

    /**
     * Write a vector SVG for an emoji logo using a <text> element (font fallback path).
     */
    public function writeSvgFromEmoji(string $emoji): void
    {
        $escaped = htmlspecialchars($emoji, ENT_XML1, 'UTF-8');
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100">' . "\n"
             . '  <text y=".9em" font-size="90">' . $escaped . '</text>' . "\n"
             . '</svg>' . "\n";

        file_put_contents($this->outputDir . '/logo.svg', $svg);
    }

    /**
     * Write a vector SVG for a text logo.
     */
    public function writeSvgFromText(string $text, string $font, string $color): void
    {
        $escaped   = htmlspecialchars($text, ENT_XML1, 'UTF-8');
        $fontAttr  = htmlspecialchars($font, ENT_XML1, 'UTF-8');
        $colorAttr = htmlspecialchars($color, ENT_XML1, 'UTF-8');

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100">' . "\n"
             . '  <text x="50" y="72" font-family="' . $fontAttr . '" font-size="55"'
             . ' text-anchor="middle" dominant-baseline="auto" fill="' . $colorAttr . '">'
             . $escaped . '</text>' . "\n"
             . '</svg>' . "\n";

        file_put_contents($this->outputDir . '/logo.svg', $svg);
    }
}
