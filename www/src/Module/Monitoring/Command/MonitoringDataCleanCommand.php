<?php

declare(strict_types=1);

namespace App\Module\Monitoring\Command;

use App\Shared\Command\Command;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

final class MonitoringDataCleanCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('monitoring:data:clean');
        $this->setDescription('Eski izleme verilerini temizler.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $classes = [
            \App\Module\Monitoring\Entity\InstanceCpu::class,
            \App\Module\Monitoring\Entity\InstanceMemory::class,
            \App\Module\Monitoring\Entity\InstanceDiskUsage::class,
            \App\Module\Monitoring\Entity\InstanceLoadAverage::class,
            \App\Module\Monitoring\Entity\InstanceNetwork::class,
            \App\Module\Monitoring\Entity\DomainResourceUsage::class,
        ];

        $cutoff = new \DateTime('-3 months');

        foreach ($classes as $class) {
            $queryBuilder = $this->entityManager->createQueryBuilder();
            $queryBuilder->delete($class, 'e');
            $queryBuilder->where('e.createdAt < :cutoff');
            $queryBuilder->setParameter('cutoff', $cutoff);
            $queryBuilder->getQuery()->execute();
        }

        $output->writeln('<info>'.$this->message('3 aydan eski izleme verileri temizlendi.').'</info>');

        return self::SUCCESS;
    }
}