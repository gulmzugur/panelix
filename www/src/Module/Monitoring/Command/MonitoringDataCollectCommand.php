<?php

declare(strict_types=1);

namespace App\Module\Monitoring\Command;

use App\Module\Monitoring\Service\DomainResourceCollector;
use App\Module\Monitoring\Service\MonitoringCollector;
use App\Shared\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

final class MonitoringDataCollectCommand extends Command
{
    public function __construct(
        private readonly MonitoringCollector $monitoringCollector,
        private readonly DomainResourceCollector $domainResourceCollector,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('monitoring:data:collect');
        $this->setDescription('İzleme verilerini toplar.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->monitoringCollector->collectAll();
            $this->domainResourceCollector->collectAll();
        } catch (\Exception $e) {
            $output->writeln(sprintf('<error>%s</error>', $e->getMessage()));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}