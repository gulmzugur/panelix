<?php

declare(strict_types=1);

namespace App\Module\Backup\Command;

use App\Module\Backup\Entity\BackupPlan;
use App\Shared\Command\Command;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * panelix backup planlarını listeler: backup:plan:list
 */
final class BackupPlanListCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('backup:plan:list');
        $this->setDescription('Yedekleme planlarını listeler.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $plans = $this->entityManager->getRepository(BackupPlan::class)->findBy([], ['name' => 'ASC']);

            if ($plans === []) {
                $output->writeln($this->message('Yedekleme planı tanımlanmamış.'));

                return self::SUCCESS;
            }

            foreach ($plans as $plan) {
                $schedule = sprintf(
                    '%s %s %s %s %s',
                    $plan->minute(),
                    $plan->hour(),
                    $plan->dom(),
                    $plan->month(),
                    $plan->dow()
                );

                $destination = $plan->destination();

                if ($destination === BackupPlan::DESTINATION_SFTP) {
                    $destination .= sprintf(' (%s@%s:%s)', $plan->sftpUser(), $plan->sftpHost(), $plan->sftpPath());
                }

                $lastRun = $plan->lastRun() instanceof \DateTimeInterface ? $plan->lastRun()->format('Y-m-d H:i') : $this->message('hiçbir zaman');

                $output->writeln(sprintf(
                    $this->message('%s  %-20s [%s]  zaman: "%s"  kapsam: %s%s  hedef: %s  saklama: %d/%d  son: %s'),
                    $plan->uuid(),
                    $plan->name(),
                    $plan->enabled() ? 'enabled' : 'disabled',
                    $schedule,
                    $plan->scope(),
                    $plan->site() ? ':'.$plan->site()->getDomainName() : ($plan->account() ? ':'.$plan->account()->uuid() : ''),
                    $destination,
                    $plan->keepLocal(),
                    $plan->keepRemote(),
                    $lastRun
                ));
            }

            return self::SUCCESS;
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }
    }
}
