<?php

declare(strict_types=1);

use Logophpile\Output\FileWriter;

beforeEach(function () {
    $this->dir    = sys_get_temp_dir() . '/logophpile_test_' . uniqid();
    $this->writer = new FileWriter($this->dir);
    mkdir($this->dir);
});

afterEach(function () {
    foreach (glob($this->dir . '/*') ?: [] as $file) {
        unlink($file);
    }
    rmdir($this->dir);
});

// ── Manifest ────────────────────────────────────────────────────────────────

it('writes a valid JSON webmanifest', function () {
    $this->writer->writeManifest('My App', '#ffffff', '#1a1a2e');

    $path = $this->dir . '/site.webmanifest';
    expect(file_exists($path))->toBeTrue();

    $data = json_decode(file_get_contents($path), associative: true);
    expect($data)->not->toBeNull()
        ->and($data['name'])->toBe('My App')
        ->and($data['short_name'])->toBe('My App')
        ->and($data['background_color'])->toBe('#ffffff')
        ->and($data['theme_color'])->toBe('#1a1a2e')
        ->and($data['display'])->toBe('standalone');
});

it('manifest icons reference android-chrome PNGs', function () {
    $this->writer->writeManifest('App', '#fff', '#fff');

    $data  = json_decode(file_get_contents($this->dir . '/site.webmanifest'), associative: true);
    $sizes = array_column($data['icons'], 'sizes');

    expect($sizes)->toContain('192x192')->toContain('512x512');
});

// ── Browserconfig ────────────────────────────────────────────────────────────

it('writes valid browserconfig XML', function () {
    $this->writer->writeBrowserConfig('#aabbcc');

    $path = $this->dir . '/browserconfig.xml';
    expect(file_exists($path))->toBeTrue();

    $xml = simplexml_load_file($path);
    expect((string) $xml->msapplication->tile->TileColor)->toBe('#aabbcc');
});

it('browserconfig references the mstile image', function () {
    $this->writer->writeBrowserConfig('#ffffff');

    $xml  = simplexml_load_file($this->dir . '/browserconfig.xml');
    $logo = (string) $xml->msapplication->tile->square150x150logo['src'];
    expect($logo)->toBe('/mstile-150x150.png');
});

// ── SVG files ────────────────────────────────────────────────────────────────

it('writes an SVG for an emoji logo', function () {
    $this->writer->writeSvgFromEmoji('🦊');

    $path = $this->dir . '/logo.svg';
    expect(file_exists($path))->toBeTrue();

    $content = file_get_contents($path);
    expect($content)
        ->toContain('<svg')
        ->toContain('<text');
});

it('writes an SVG for a text logo with font and colour attributes', function () {
    $this->writer->writeSvgFromText('SK', 'Arial', '#ff0000');

    $content = file_get_contents($this->dir . '/logo.svg');
    expect($content)
        ->toContain('SK')
        ->toContain('Arial')
        ->toContain('#ff0000')
        ->toContain('font-family');
});

it('escapes special characters in the text SVG', function () {
    $this->writer->writeSvgFromText('<Me & You>', 'Arial', '#000');

    $content = file_get_contents($this->dir . '/logo.svg');
    expect($content)->toContain('&lt;Me &amp; You&gt;');
});
