<?php

declare(strict_types=1);

namespace App\Module\Operation\Command;

use App\Module\Operation\Service\Runner;
use App\Shared\Command\Command;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'operation:work', description: 'Kuyruktaki işlemleri çalıştırır.')]
final class WorkCommand extends Command
{
    public function __construct(private readonly Runner $runner)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('once', null, InputOption::VALUE_NONE, 'Tek iş işleyip çık');
        $this->addOption('idle', null, InputOption::VALUE_NONE, 'Kuyruk boşalınca çık');
        $this->addOption('sleep', null, InputOption::VALUE_REQUIRED, 'Boş tur bekleme süresi (saniye)', '3');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $once = (bool)$input->getOption('once');
        $idle = (bool)$input->getOption('idle');
        $sleep = max(1, (int)$input->getOption('sleep'));

        while (true) {
            try {
                $worked = $this->runner->work();
            } catch (\Throwable $error) {
                $output->writeln(sprintf('<error>'.$this->message('İşlem kuyruğu çalıştırılamadı (%s).').'</error>', $error::class));

                return self::FAILURE;
            }

            if ($once || ($idle && !$worked)) {
                return self::SUCCESS;
            }

            if (!$worked) {
                sleep($sleep);
            }
        }
    }
}
