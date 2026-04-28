<?php

declare(strict_types=1);

namespace Logophpile\ImageMagick;

/**
 * Wraps ImageMagick operations for rendering and resizing icons.
 *
 * @throws \RuntimeException on ImageMagick command failure.
 */
class Renderer
{
    public const int MASTER_SIZE = 512;

    public function __construct(private readonly string $convert) {}

    /**
     * Rasterize an SVG to a MASTER_SIZE × MASTER_SIZE PNG with padding applied.
     * Rewrites the SVG at 4× master size first so ImageMagick renders at high-res
     * and we downscale - always sharp regardless of the SVG's natural viewport.
     */
    public function renderMasterFromSvg(
        string $svgPath,
        string $outputPath,
        string $background,
        int $padding,
    ): void {
        $size        = self::MASTER_SIZE;
        $paddingPx   = (int) round($size * $padding / 100);
        $effectivePx = $size - 2 * $paddingPx;
        $bg          = $background === 'none' ? 'none' : $background;
        $oversizePx  = $size * 4;

        $svgContent = file_get_contents($svgPath);
        $svgContent = preg_replace('/(<svg\b[^>]*?)\s+width="[^"]*"/i', '$1', $svgContent, 1);
        $svgContent = preg_replace('/(<svg\b[^>]*?)\s+height="[^"]*"/i', '$1', $svgContent, 1);
        $svgContent = preg_replace(
            '/(<svg\b)/i',
            '<svg width="' . $oversizePx . '" height="' . $oversizePx . '"',
            $svgContent,
            1,
        );

        $tmpSvg = tempnam(sys_get_temp_dir(), 'logophpile_hi_') . '.svg';
        file_put_contents($tmpSvg, $svgContent);

        try {
            $this->run(sprintf(
                '%s -background %s %s -resize %dx%d -gravity center -background %s -extent %dx%d %s',
                $this->convert,
                escapeshellarg($bg),
                escapeshellarg($tmpSvg),
                $effectivePx,
                $effectivePx,
                escapeshellarg($bg),
                $size,
                $size,
                escapeshellarg($outputPath),
            ));
        } finally {
            @unlink($tmpSvg);
        }
    }

    /**
     * Render an emoji using a local font file (offline mode).
     */
    public function renderMasterNative(
        string $emoji,
        string $font,
        string $outputPath,
        string $background,
        int $padding,
    ): void {
        $size        = self::MASTER_SIZE;
        $paddingPx   = (int) round($size * $padding / 100);
        $effectivePx = $size - 2 * $paddingPx;
        $bg          = $background === 'none' ? 'none' : $background;

        $tmp = tempnam(sys_get_temp_dir(), 'logophpile_') . '.png';

        try {
            $this->run(sprintf(
                '%s -background none -font %s -pointsize %d label:%s %s',
                $this->convert,
                escapeshellarg($font),
                $effectivePx,
                escapeshellarg($emoji),
                escapeshellarg($tmp),
            ));

            $this->run(sprintf(
                '%s %s -resize %dx%d -gravity center -background %s -extent %dx%d %s',
                $this->convert,
                escapeshellarg($tmp),
                $effectivePx,
                $effectivePx,
                escapeshellarg($bg),
                $size,
                $size,
                escapeshellarg($outputPath),
            ));
        } finally {
            @unlink($tmp);
        }
    }

    /**
     * Render text onto a canvas then place it on the background with padding.
     * Uses ImageMagick's label: pseudo-format which auto-fits text to the canvas.
     */
    public function renderMasterFromText(
        string $text,
        string $font,
        string $color,
        string $outputPath,
        string $background,
        int $padding,
    ): void {
        $size        = self::MASTER_SIZE;
        $paddingPx   = (int) round($size * $padding / 100);
        $effectivePx = $size - 2 * $paddingPx;
        $bg          = $background === 'none' ? 'none' : $background;

        $this->run(sprintf(
            '%s -size %dx%d -background none -fill %s -font %s -gravity center label:%s'
            . ' -gravity center -background %s -extent %dx%d %s',
            $this->convert,
            $effectivePx,
            $effectivePx,
            escapeshellarg($color),
            escapeshellarg($font),
            escapeshellarg($text),
            escapeshellarg($bg),
            $size,
            $size,
            escapeshellarg($outputPath),
        ));
    }

    /**
     * Clip the master PNG to a shape by compositing a grayscale mask as its alpha channel.
     * 'rounded' uses Apple-style corner radius (~22.5% of side length).
     */
    public function applyShapeMask(string $masterPng, string $shape): void
    {
        if ($shape === 'square') {
            return;
        }

        $size    = self::MASTER_SIZE;
        $center  = (int) ($size / 2);
        $radius  = (int) round($size * 0.225);
        $maskPng = tempnam(sys_get_temp_dir(), 'logophpile_mask_') . '.png';

        try {
            if ($shape === 'squircle') {
                $svgMask = tempnam(sys_get_temp_dir(), 'logophpile_mask_') . '.svg';
                file_put_contents($svgMask, $this->squircleSvgMask($size));
                try {
                    $this->run(sprintf(
                        '%s -background none %s %s',
                        $this->convert,
                        escapeshellarg($svgMask),
                        escapeshellarg($maskPng),
                    ));
                } finally {
                    @unlink($svgMask);
                }
            } else {
                $draw = match ($shape) {
                    'circle'  => sprintf('circle %d,%d %d,0', $center, $center, $center),
                    'rounded' => sprintf('roundrectangle 0,0 %d,%d %d,%d', $size - 1, $size - 1, $radius, $radius),
                };

                $this->run(sprintf(
                    '%s -size %dx%d xc:none -fill white -draw %s %s',
                    $this->convert,
                    $size,
                    $size,
                    escapeshellarg($draw),
                    escapeshellarg($maskPng),
                ));
            }

            $this->run(sprintf(
                '%s %s -alpha set %s -compose DstIn -composite %s',
                $this->convert,
                escapeshellarg($masterPng),
                escapeshellarg($maskPng),
                escapeshellarg($masterPng),
            ));
        } finally {
            @unlink($maskPng);
        }
    }

    /**
     * Resize a PNG from source to an exact square, centering on a transparent canvas.
     */
    public function resizeFrom(string $src, string $dest, int $size): void
    {
        $this->run(sprintf(
            '%s %s -resize %dx%d -gravity center -background none -extent %dx%d %s',
            $this->convert,
            escapeshellarg($src),
            $size,
            $size,
            $size,
            $size,
            escapeshellarg($dest),
        ));
    }

    /**
     * Combine multiple PNGs into a single multi-resolution .ico file.
     */
    public function buildIco(array $pngPaths, string $outputPath): void
    {
        $inputs = implode(' ', array_map('escapeshellarg', $pngPaths));
        $this->run(sprintf('%s %s %s', $this->convert, $inputs, escapeshellarg($outputPath)));
    }

    /**
     * Returns filename => size (px) for all plain raster outputs.
     *
     * @return array<string, int>
     */
    public static function rasterTargets(): array
    {
        return [
            'favicon-16x16.png'          => 16,
            'favicon-32x32.png'          => 32,
            'apple-touch-icon.png'       => 180,
            'android-chrome-192x192.png' => 192,
            'android-chrome-512x512.png' => 512,
            'mstile-150x150.png'         => 150,
        ];
    }

    /**
     * Generate a white superellipse (n=5) on a transparent SVG canvas for use as a shape mask.
     * n=5 matches the iOS app icon squircle aesthetic.
     */
    private function squircleSvgMask(int $size, float $n = 5.0): string
    {
        $r      = $size / 2;
        $steps  = 256;
        $points = [];

        for ($i = 0; $i < $steps; $i++) {
            $t        = 2 * M_PI * $i / $steps;
            $cos      = cos($t);
            $sin      = sin($t);
            $x        = $r + $r * ($cos >= 0 ? 1 : -1) * pow(abs($cos), 2 / $n);
            $y        = $r + $r * ($sin >= 0 ? 1 : -1) * pow(abs($sin), 2 / $n);
            $points[] = round($x, 3) . ',' . round($y, 3);
        }

        $path = 'M ' . $points[0] . ' L ' . implode(' L ', array_slice($points, 1)) . ' Z';

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="%d" height="%d">'
            . '<path d="%s" fill="white"/>'
            . '</svg>',
            $size,
            $size,
            $path,
        );
    }

    /**
     * @throws \RuntimeException on non-zero exit code.
     */
    private function run(string $command): void
    {
        exec($command . ' 2>&1', $output, $exitCode);

        if ($exitCode !== 0) {
            $detail = implode(PHP_EOL . '  ', $output);
            throw new \RuntimeException(
                "Command failed:" . PHP_EOL . PHP_EOL .
                "  {$command}" . PHP_EOL . PHP_EOL .
                "  {$detail}"
            );
        }
    }
}
