<?php

declare(strict_types=1);

namespace Logophpile;

use Logophpile\Command\GenerateCommand;
use Logophpile\Command\MarkupCommand;
use Symfony\Component\Console\Application as BaseApplication;

class Application extends BaseApplication
{
    public function __construct()
    {
        parent::__construct('Logophpile', '1.0.0');

        $this->add(new GenerateCommand());
        $this->add(new MarkupCommand());
        $this->setDefaultCommand('generate');
    }
}
