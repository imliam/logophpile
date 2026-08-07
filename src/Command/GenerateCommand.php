<?php

declare(strict_types=1);

namespace Logophpile\Command;

use Laravel\Prompts;
use Logophpile\Emoji\DataLoader;
use Logophpile\Emoji\SvgFetcher;
use Logophpile\ImageMagick\Finder;
use Logophpile\ImageMagick\FontLister;
use Logophpile\ImageMagick\Renderer;
use Logophpile\Output\FileWriter;
use Logophpile\Output\HeadMarkup;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'generate', description: 'Generate a complete icon set from an emoji or text')]
class GenerateCommand extends Command
{
    /**
     * Holds the manifest/tile background colour when set interactively.
     * In interactive transparent mode the icon background is 'none' but the
     * manifest still needs a real hex colour.
     */
    private string $manifestBackground = '#ffffff';

    protected function configure(): void
    {
        $this
            ->addArgument('emoji', InputArgument::OPTIONAL, 'Emoji, or path to an SVG file, to use as the logo')
            ->addOption('text', null, InputOption::VALUE_REQUIRED, 'Render text instead of an emoji (e.g. initials)')
            ->addOption('svg', null, InputOption::VALUE_REQUIRED, 'Path to an SVG file to use as the logo')
            ->addOption('color', null, InputOption::VALUE_REQUIRED, 'Text fill colour for --text mode', '#000000')
            ->addOption('output', null, InputOption::VALUE_REQUIRED, 'Output directory')
            ->addOption('background', null, InputOption::VALUE_REQUIRED, 'Icon background colour (default: none = transparent)')
            ->addOption('shape', null, InputOption::VALUE_REQUIRED, 'Icon shape: square, rounded, squircle, circle', 'square')
            ->addOption('set', null, InputOption::VALUE_REQUIRED, 'Emoji set: twemoji, openmoji, noto', 'twemoji')
            ->addOption('padding', null, InputOption::VALUE_REQUIRED, 'Padding percentage 0–40', '10')
            ->addOption('font', null, InputOption::VALUE_REQUIRED, 'Font name or path (enables offline mode)')
            ->addOption('name', null, InputOption::VALUE_REQUIRED, 'App name for site.webmanifest', 'App')
            ->addOption('theme', null, InputOption::VALUE_REQUIRED, 'Brand/theme colour for webmanifest and meta tag');
    }

    protected function interact(InputInterface $input, OutputInterface $output): void
    {
        // Skip wizard when the user already provided emoji, --text, or --svg
        if (
            $input->getArgument('emoji') !== null
            || $input->getOption('text') !== null
            || $input->getOption('svg') !== null
        ) {
            return;
        }

        $convert = (new Finder())->find();

        $sourceType = Prompts\select(
            label: 'Logo source',
            options: [
                'emoji' => 'Emoji',
                'text'  => 'Text  - initials, a word, or short phrase',
                'svg'   => 'SVG   - an existing SVG file',
            ],
            default: 'emoji',
        );

        if ($sourceType === 'svg') {
            $input->setOption('svg', Prompts\text(
                label: 'Path to the SVG file',
                placeholder: './logo.svg',
                required: 'Please enter a path to an SVG file.',
                validate: fn (string $v) => is_file($v) ? null : "File not found: {$v}",
            ));
        } elseif ($sourceType === 'emoji') {
            $emojiData = (new DataLoader())->load();
            $fetcher   = new SvgFetcher();
            $setLabels = [
                'twemoji'  => 'Twemoji',
                'openmoji' => 'OpenMoji',
                'noto'     => 'Noto',
            ];

            $emoji     = null;
            $set       = null;
            $available = false;

            do {
                if ($emoji === null) {
                    if ($emojiData !== []) {
                        $emoji = Prompts\search(
                            label: 'Search for an emoji',
                            placeholder: 'fire, smile, heart...',
                            options: function (string $query) use ($emojiData): array {
                                if (trim($query) === '') {
                                    return [];
                                }
                                $lower = strtolower($query);
                                // Tier 0: name is exactly the query
                                // Tier 1: name starts with query followed by a space (first word matches)
                                // Tier 2: any word in the name exactly equals the query
                                // Tier 3: name starts with query (prefix, e.g. "fireplace")
                                // Tier 4: name contains query anywhere (e.g. "heart on fire")
                                $tiers = [[], [], [], [], []];

                                foreach ($emojiData as $char => $label) {
                                    $name = strtolower(explode('  ', $label, 2)[1] ?? '');

                                    if ($name === $lower) {
                                        $tiers[0][$char] = $label;
                                    } elseif (str_starts_with($name, $lower . ' ')) {
                                        $tiers[1][$char] = $label;
                                    } elseif (in_array($lower, explode(' ', $name), strict: true)) {
                                        $tiers[2][$char] = $label;
                                    } elseif (str_starts_with($name, $lower)) {
                                        $tiers[3][$char] = $label;
                                    } elseif (str_contains($name, $lower)) {
                                        $tiers[4][$char] = $label;
                                    }
                                }

                                $results = [];
                                foreach ($tiers as $tier) {
                                    foreach ($tier as $char => $label) {
                                        $results[$char] = $label;
                                        if (count($results) >= 50) {
                                            return $results;
                                        }
                                    }
                                }

                                return $results;
                            },
                            scroll: 10,
                            hint: 'Type a name to search, then select',
                        );
                    } else {
                        $emoji = Prompts\text(
                            label: 'Which emoji would you like to use?',
                            placeholder: '🔥',
                            required: 'Please enter an emoji.',
                        );
                    }
                }

                $set = Prompts\select(
                    label: 'Emoji set',
                    options: [
                        'twemoji'  => 'Twemoji  - jdecked fork (recommended)',
                        'openmoji' => 'OpenMoji - HfG Gmünd',
                        'noto'     => 'Noto     - Google',
                    ],
                    default: 'twemoji',
                );

                $available = Prompts\spin(
                    callback: fn () => $fetcher->checkAvailability($emoji, $set),
                    message: "Checking availability in {$setLabels[$set]}...",
                );

                if (!$available) {
                    Prompts\warning("{$emoji} is not available in the {$setLabels[$set]} set.");
                    $action = Prompts\select(
                        label: 'What would you like to do?',
                        options: [
                            'set'      => 'Try a different emoji set',
                            'emoji'    => 'Choose a different emoji',
                            'continue' => 'Continue anyway',
                        ],
                    );

                    if ($action === 'continue') {
                        break;
                    }

                    if ($action === 'emoji') {
                        $emoji = null;
                    }
                }
            } while (!$available);

            $input->setArgument('emoji', $emoji);
            $input->setOption('set', $set);
        } else {
            $logoText = Prompts\text(
                label: 'Logo text',
                placeholder: 'SK',
                hint: 'Initials, a word, or a short phrase',
                required: 'Please enter some text.',
            );
            $input->setOption('text', $logoText);

            $fonts = (new FontLister($convert))->list();

            if ($fonts !== []) {
                $font = Prompts\search(
                    label: 'Choose a font',
                    placeholder: 'Arial, Helvetica...',
                    options: function (string $query) use ($fonts): array {
                        if (trim($query) === '') {
                            return array_slice($fonts, 0, 30, preserve_keys: true);
                        }
                        $lower = strtolower($query);
                        // Tier 0: exact match, Tier 1: starts with query, Tier 2: contains query
                        $tiers = [[], [], []];

                        foreach ($fonts as $name => $label) {
                            $lowerName = strtolower($name);

                            if ($lowerName === $lower) {
                                $tiers[0][$name] = $label;
                            } elseif (str_starts_with($lowerName, $lower)) {
                                $tiers[1][$name] = $label;
                            } elseif (str_contains($lowerName, $lower)) {
                                $tiers[2][$name] = $label;
                            }
                        }

                        $results = [];
                        foreach ($tiers as $tier) {
                            foreach ($tier as $name => $label) {
                                $results[$name] = $label;
                                if (count($results) >= 50) {
                                    return $results;
                                }
                            }
                        }

                        return $results;
                    },
                    scroll: 10,
                    hint: 'Type to filter',
                );
            } else {
                $font = Prompts\text(
                    label: 'Font name or path',
                    placeholder: 'Arial',
                    hint: 'Font name known to ImageMagick, or a .ttf/.otf file path',
                    required: 'Please enter a font.',
                );
            }

            $input->setOption('font', $font);
            $input->setOption('color', Prompts\text(
                label: 'Text colour',
                default: '#000000',
                validate: fn (string $v) => preg_match('/^#[0-9a-fA-F]{3,6}$/', $v) ? null : 'Enter a valid hex colour (e.g. #1a2b3c)',
            ));
        }

        $input->setOption('name', Prompts\text(
            label: 'App name',
            default: 'App',
            placeholder: 'My App',
        ));

        $transparent = Prompts\confirm(
            label: 'Transparent background in icon?',
            default: true,
        );

        $backgroundColor = Prompts\text(
            label: 'Background colour',
            default: '#ffffff',
            hint: $transparent
                ? 'Transparent in the icon, but used for the tile and manifest'
                : 'Used for the icon background, tile, and manifest',
            validate: fn (string $v) => preg_match('/^#[0-9a-fA-F]{3,6}$/', $v) ? null : 'Enter a valid hex colour (e.g. #1a2b3c)',
        );

        $this->manifestBackground = $backgroundColor;
        $input->setOption('background', $transparent ? 'none' : $backgroundColor);

        if (!$transparent) {
            $input->setOption('shape', Prompts\select(
                label: 'Icon shape',
                options: [
                    'square'   => 'Square',
                    'rounded'  => 'Rounded corners',
                    'squircle' => 'Squircle (superellipse, iOS-style)',
                    'circle'   => 'Circle',
                ],
                default: 'square',
            ));
        }

        $input->setOption('theme', Prompts\text(
            label: 'Brand / theme colour',
            default: '#ffffff',
            hint: 'Used for the webmanifest theme_color and meta theme-color',
            validate: fn (string $v) => preg_match('/^#[0-9a-fA-F]{3,6}$/', $v) ? null : 'Enter a valid hex colour (e.g. #1a2b3c)',
        ));

        if ($input->getOption('output') === null) {
            $input->setOption('output', Prompts\text(
                label: 'Output directory',
                default: $this->defaultOutputDir(),
            ));
        }
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        // ── Resolve source type ──────────────────────────────────────────────
        $emoji = $input->getArgument('emoji');
        $text  = $input->getOption('text');
        $svg   = $input->getOption('svg');
        $font  = $input->getOption('font');

        // Allow an SVG file to be passed positionally, e.g. `logophpile ./logo.svg`
        if ($svg === null && $emoji !== null && $this->looksLikeSvgPath($emoji)) {
            $svg   = $emoji;
            $emoji = null;
        }

        if ($svg !== null) {
            $sourceType = 'svg';
            if (!is_file($svg)) {
                $io->error("SVG file not found: {$svg}");
                return Command::FAILURE;
            }
        } elseif ($text !== null) {
            $sourceType = 'text';
            if ($font === null) {
                $io->error('--font is required in text mode. E.g. --font=Arial or --font=/path/to/font.ttf');
                return Command::FAILURE;
            }
        } elseif ($emoji !== null) {
            $sourceType = 'emoji';
        } else {
            $io->error(
                'No emoji, text, or SVG provided.' . PHP_EOL .
                'Usage: logophpile <emoji> [options]' . PHP_EOL .
                '       logophpile ./logo.svg [options]' . PHP_EOL .
                '       logophpile --text=SK --font=Arial [options]' . PHP_EOL .
                'Run without arguments to launch interactive mode.'
            );
            return Command::FAILURE;
        }

        // ── Validate options ─────────────────────────────────────────────────
        $shape = $input->getOption('shape');
        if (!in_array($shape, ['square', 'rounded', 'squircle', 'circle'], strict: true)) {
            $io->error("Unknown shape '{$shape}'. Valid shapes: square, rounded, squircle, circle");
            return Command::FAILURE;
        }

        $set = $input->getOption('set');
        if ($sourceType === 'emoji' && $font === null && !in_array($set, ['twemoji', 'openmoji', 'noto'], strict: true)) {
            $io->error("Unknown emoji set '{$set}'. Valid sets: twemoji, openmoji, noto");
            return Command::FAILURE;
        }

        $padding = max(0, min(40, (int) $input->getOption('padding')));
        $appName = $input->getOption('name');
        $color   = $input->getOption('color');

        // ── Resolve paths and colours ────────────────────────────────────────
        $outputDir      = rtrim($input->getOption('output') ?? $this->defaultOutputDir(), '/\\');
        $iconBackground = $input->getOption('background') ?? 'none';

        // In interactive mode $this->manifestBackground is set from the wizard.
        // In non-interactive mode it defaults to '#ffffff', which matches the
        // original behaviour of deriving it from --background when not 'none'.
        $manifestBackground = ($iconBackground === 'none')
            ? $this->manifestBackground
            : $iconBackground;

        $themeColor = $input->getOption('theme') ?? $manifestBackground;

        // ── Create output directory ──────────────────────────────────────────
        if (!is_dir($outputDir) && !mkdir($outputDir, 0755, true)) {
            $io->error("Cannot create output directory: {$outputDir}");
            return Command::FAILURE;
        }

        // ── Find ImageMagick ─────────────────────────────────────────────────
        try {
            $convert = (new Finder())->find();
        } catch (\RuntimeException $e) {
            $io->error($e->getMessage());
            return Command::FAILURE;
        }

        $renderer = new Renderer($convert);
        $writer   = new FileWriter($outputDir);
        $label    = match ($sourceType) {
            'text'  => $text,
            'svg'   => basename($svg),
            default => $emoji,
        };

        $io->writeln("<options=bold>Logophpile</> - generating icons for {$label}");
        $io->newLine();

        $masterPng = tempnam(sys_get_temp_dir(), 'logophpile_') . '.png';

        try {
            if ($sourceType === 'svg') {
                // Copy the source SVG in as logo.svg, then rasterize from it.
                $destSvg = "{$outputDir}/logo.svg";
                if (realpath($svg) !== realpath($destSvg) && !@copy($svg, $destSvg)) {
                    throw new \RuntimeException("Cannot copy SVG to {$destSvg}");
                }
                $renderer->renderMasterFromSvg($destSvg, $masterPng, $iconBackground, $padding);
            } elseif ($sourceType === 'text') {
                $renderer->renderMasterFromText($text, $font, $color, $masterPng, $iconBackground, $padding);
                $writer->writeSvgFromText($text, $font, $color);
            } elseif ($font !== null) {
                // Emoji via local font file (offline mode)
                $renderer->renderMasterNative($emoji, $font, $masterPng, $iconBackground, $padding);
                $writer->writeSvgFromEmoji($emoji);
            } else {
                // Emoji from CDN set
                $svgContent = (new SvgFetcher())->fetch($emoji, $set);
                file_put_contents("{$outputDir}/logo.svg", $svgContent);
                $renderer->renderMasterFromSvg("{$outputDir}/logo.svg", $masterPng, $iconBackground, $padding);
            }
            $this->ok($io, 'logo.svg');

            $renderer->applyShapeMask($masterPng, $shape);

            foreach (Renderer::rasterTargets() as $filename => $size) {
                $renderer->resizeFrom($masterPng, "{$outputDir}/{$filename}", $size);
                $this->ok($io, $filename);
            }

            // favicon.ico embeds 16 + 32 + 48 px
            $tmp48 = tempnam(sys_get_temp_dir(), 'logophpile_') . '.png';
            $renderer->resizeFrom($masterPng, $tmp48, 48);
            $renderer->buildIco(
                ["{$outputDir}/favicon-16x16.png", "{$outputDir}/favicon-32x32.png", $tmp48],
                "{$outputDir}/favicon.ico",
            );
            @unlink($tmp48);
            $this->ok($io, 'favicon.ico');

            $writer->writeManifest($appName, $manifestBackground, $themeColor);
            $this->ok($io, 'site.webmanifest');

            $writer->writeBrowserConfig($manifestBackground);
            $this->ok($io, 'browserconfig.xml');
        } catch (\RuntimeException $e) {
            $io->error($e->getMessage());
            return Command::FAILURE;
        } finally {
            @unlink($masterPng);
        }

        $io->newLine();
        $io->writeln('Done! Files written to: ' . (realpath($outputDir) ?: $outputDir));
        $io->newLine();

        $io->writeln('<options=bold>Add to your <head>:</>');
        $io->newLine();
        foreach (HeadMarkup::lines($manifestBackground, $themeColor) as $line) {
            $io->writeln("  <fg=gray>{$line}</>");
        }
        $io->newLine();

        return Command::SUCCESS;
    }

    private function ok(SymfonyStyle $io, string $filename): void
    {
        $io->writeln("  <fg=green>✓</> {$filename}");
    }

    /**
     * Whether a positional argument looks like an SVG file path rather than an emoji.
     */
    private function looksLikeSvgPath(string $value): bool
    {
        return strtolower(pathinfo($value, PATHINFO_EXTENSION)) === 'svg';
    }

    private function defaultOutputDir(): string
    {
        $cwd = getcwd();

        foreach (['public', 'dist', 'build', 'out', 'www', 'web'] as $dir) {
            if (is_dir($cwd . '/' . $dir)) {
                return './' . $dir;
            }
        }

        return '.';
    }
}
