<?php

declare(strict_types=1);

namespace App\Module\Backup\Command;

use App\Shared\Command\Command;

use App\Module\Backup\Service\Scheduler;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * panelix vakti gelen planları çalıştırır — cron: backup:plans:run (5 dakikada bir).
 */
class BackupPlansRunCommand extends Command
{
    private $planManager;

    public function __construct(Scheduler $planManager)
    {
        parent::__construct();
        $this->planManager = $planManager;
    }

    protected function configure(): void
    {
        $this->setName('backup:plans:run');
        $this->setDescription('Zamanı gelen yedekleme planlarını çalıştırır.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $ran = $this->planManager->runDue();

            if ($ran > 0) {
                $output->writeln(sprintf('<info>'.$this->message('%d yedekleme planı çalıştırıldı.').'</info>', $ran));
            }

            return self::SUCCESS;
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }
    }
}
