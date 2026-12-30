<?php

declare(strict_types=1);

namespace App\Module\Panel\Command;

use App\Module\Panel\Service\Optimize;
use App\Shared\Command\Command;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'disk:optimize', description: 'Kök dosya sisteminde TRIM çalıştırır.')]
final class Disk extends Command
{
    public function __construct(private readonly Optimize $optimize)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $output->writeln($this->message($this->optimize->run('disk')));

            return self::SUCCESS;
        } catch (\RuntimeException $error) {
            return $this->writeErrorAndExit($output, $error);
        }
    }
}
