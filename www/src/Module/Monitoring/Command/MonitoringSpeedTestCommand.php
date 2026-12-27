<?php

declare(strict_types=1);

namespace App\Module\Monitoring\Command;

use App\Module\Monitoring\Service\SpeedTest;
use App\Shared\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

final class MonitoringSpeedTestCommand extends Command
{
    public function __construct(
        private readonly SpeedTest $speedTest,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('monitoring:speedtest');
        $this->setDescription('İnternet hızını ölçer.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $result = $this->speedTest->run();

            $output->writeln(sprintf(
                '<info>'.$this->message('İndirme: %s Mbps / Yükleme: %s Mbps (%s)').'</info>',
                $result['downloadMbps'],
                $result['uploadMbps'],
                $result['measuredAt']
            ));
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }

        return self::SUCCESS;
    }
}