<?php

declare(strict_types=1);

use Logophpile\Emoji\CodepointEncoder;

it('encodes a single emoji to lowercase hex', function () {
    expect(CodepointEncoder::encode('🦊'))->toBe(['1f98a']);
});

it('encodes uppercase when requested', function () {
    expect(CodepointEncoder::encode('🦊', uppercase: true))->toBe(['1F98A']);
});

it('strips the U+FE0F variation selector', function () {
    // ❤️ is U+2764 U+FE0F - FE0F should be stripped
    expect(CodepointEncoder::encode('❤️'))->toBe(['2764']);
});

it('encodes a skin-tone sequence', function () {
    // 👋🏽 is U+1F44B U+1F3FD
    expect(CodepointEncoder::encode('👋🏽'))->toBe(['1f44b', '1f3fd']);
});

it('preserves ZWJ in a ZWJ sequence', function () {
    // 👨‍💻 is U+1F468 U+200D U+1F4BB
    expect(CodepointEncoder::encode('👨‍💻'))->toBe(['1f468', '200d', '1f4bb']);
});

it('encodes ASCII characters', function () {
    expect(CodepointEncoder::encode('A'))->toBe(['41']);
});
