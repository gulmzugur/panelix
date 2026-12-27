<?php

declare(strict_types=1);

namespace App\Module\Backup\Command;

use App\Module\Backup\Entity\BackupPlanRun;
use App\Module\Backup\Service\Plans;
use App\Module\Backup\Service\Scheduler;
use App\Shared\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * panelix tek plan manuel çalıştırma: backup:plan:run --plan
 */
final class BackupPlanRunCommand extends Command
{
    public function __construct(
        private readonly Plans $plans,
        private readonly Scheduler $scheduler,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('backup:plan:run');
        $this->setDescription('Bir yedekleme planını çalıştırır.');
        $this->addOption('plan', null, InputOption::VALUE_REQUIRED, 'Plan UUID');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);

            $plan = $this->plans->get($input->getOption('plan'));

            $run = $this->scheduler->run($plan);

            $output->writeln(sprintf(
                $this->message('<%1$s>Plan "%2$s" %3$s (%4$d dosya, %5$d sn)</%1$s>'),
                $run->status() === BackupPlanRun::STATUS_SUCCESS ? 'info' : 'error',
                $plan->name(),
                $run->status(),
                count($run->files()),
                $run->duration()
            ));

            if ($run->message() !== null && $run->message() !== '') {
                $output->writeln($run->message());
            }

            return $run->status() === BackupPlanRun::STATUS_SUCCESS ? self::SUCCESS : self::FAILURE;
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }
    }
}
