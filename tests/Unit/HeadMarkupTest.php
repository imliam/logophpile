<?php

declare(strict_types=1);

use Logophpile\Output\HeadMarkup;

it('returns exactly 7 lines', function () {
    expect(HeadMarkup::lines('#ffffff', '#1a1a2e'))->toHaveCount(7);
});

it('contains the apple-touch-icon link', function () {
    expect(HeadMarkup::lines('#ffffff', '#ffffff'))
        ->toContain('<link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">');
});

it('contains 32x32 and 16x16 favicon links', function () {
    $lines = HeadMarkup::lines('#ffffff', '#ffffff');

    expect($lines)
        ->toContain('<link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">')
        ->toContain('<link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">');
});

it('contains the webmanifest link', function () {
    expect(HeadMarkup::lines('#ffffff', '#ffffff'))
        ->toContain('<link rel="manifest" href="/site.webmanifest">');
});

it('injects the background colour into the msapplication tile meta tag', function () {
    $lines = HeadMarkup::lines('#aabbcc', '#ffffff');

    expect($lines)->toContain('<meta name="msapplication-TileColor" content="#aabbcc">');
});

it('injects the theme colour into the theme-color meta tag', function () {
    $lines = HeadMarkup::lines('#ffffff', '#7c3aed');

    expect($lines)->toContain('<meta name="theme-color" content="#7c3aed">');
});

it('uses independent background and theme colours', function () {
    $lines = HeadMarkup::lines('#1a1a2e', '#7c3aed');

    expect($lines)
        ->toContain('<meta name="msapplication-TileColor" content="#1a1a2e">')
        ->toContain('<meta name="theme-color" content="#7c3aed">');
});
