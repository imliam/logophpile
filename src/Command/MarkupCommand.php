<?php

declare(strict_types=1);

namespace Logophpile\Command;

use Logophpile\Output\HeadMarkup;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'markup', description: 'Print the <head> HTML snippet for your icon set')]
class MarkupCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->addOption('background', null, InputOption::VALUE_REQUIRED, 'Background / tile colour', '#ffffff')
            ->addOption('theme', null, InputOption::VALUE_REQUIRED, 'Theme colour (defaults to --background)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $backgroundColor = $input->getOption('background');
        $themeColor      = $input->getOption('theme') ?? $backgroundColor;

        foreach (HeadMarkup::lines($backgroundColor, $themeColor) as $line) {
            $output->writeln($line);
        }

        return Command::SUCCESS;
    }
}
