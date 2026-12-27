<?php

declare(strict_types=1);

namespace App\Module\Panel\Command;

use App\Shared\Command\Command as BaseCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

final class ListCommand extends BaseCommand
{
    protected function configure(): void
    {
        $this->setName('app:list');
        $this->setDescription('Panelix komutlarını ve seçeneklerini listeler.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $commands = [];
        foreach ($this->getApplication()->all() as $command) {
            if ($command instanceof \Symfony\Component\Console\Command\LazyCommand) {
                $command = $command->getCommand();
            }
            if (str_starts_with($command::class, 'App\\Module\\') && !$command->isHidden()) {
                $commands[$command->getName()] = $command->getSynopsis();
            }
        }

        ksort($commands);
        foreach ($commands as $usage) {
            $output->writeln('panelix '.$usage, OutputInterface::OUTPUT_RAW);
        }

        return self::SUCCESS;
    }
}
