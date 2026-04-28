<?php

declare(strict_types=1);

use Logophpile\Emoji\UrlBuilder;

it('builds a twemoji URL with lowercase hex joined by hyphens', function () {
    expect(UrlBuilder::build('🦊', 'twemoji'))
        ->toBe('https://cdn.jsdelivr.net/gh/jdecked/twemoji@latest/assets/svg/1f98a.svg');
});

it('builds an openmoji URL with uppercase hex', function () {
    expect(UrlBuilder::build('🦊', 'openmoji'))
        ->toBe('https://cdn.jsdelivr.net/gh/hfg-gmuend/openmoji@latest/color/svg/1F98A.svg');
});

it('builds a noto URL with lowercase hex joined by underscores and emoji_u prefix', function () {
    expect(UrlBuilder::build('🦊', 'noto'))
        ->toBe('https://cdn.jsdelivr.net/gh/googlefonts/noto-emoji@main/svg/emoji_u1f98a.svg');
});

it('handles multi-codepoint emoji (skin tone) for twemoji', function () {
    // 👋🏽 → 1f44b-1f3fd.svg
    expect(UrlBuilder::build('👋🏽', 'twemoji'))
        ->toBe('https://cdn.jsdelivr.net/gh/jdecked/twemoji@latest/assets/svg/1f44b-1f3fd.svg');
});

it('strips variation selector FE0F from the URL', function () {
    // ❤️ should produce 2764.svg, not 2764-fe0f.svg
    expect(UrlBuilder::build('❤️', 'twemoji'))
        ->toBe('https://cdn.jsdelivr.net/gh/jdecked/twemoji@latest/assets/svg/2764.svg');
});

it('throws InvalidArgumentException for an unknown set', function () {
    expect(fn () => UrlBuilder::build('🦊', 'unknown'))
        ->toThrow(\InvalidArgumentException::class);
});
