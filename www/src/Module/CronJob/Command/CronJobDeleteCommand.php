<?php

declare(strict_types=1);

namespace App\Module\CronJob\Command;

use App\Module\CronJob\Service\Crontab;
use App\Shared\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class CronJobDeleteCommand extends Command
{
    public function __construct(private readonly Crontab $crontab)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('cron:delete');
        $this->setAliases(['cron-job:delete']);
        $this->setDescription('Sitenin zamanlanmış görevini siler.');
        $this->addOption('account', null, InputOption::VALUE_REQUIRED, 'Hesap UUID');
        $this->addOption('domain', null, InputOption::VALUE_REQUIRED, 'Alan adı');
        $this->addOption('job', null, InputOption::VALUE_REQUIRED, 'Görev UUID');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $site = $this->crontab->site((string) $input->getOption('account'), (string) $input->getOption('domain'));
            $job = $this->crontab->find($site, (string) $input->getOption('job'))
                ?? throw new \RuntimeException('Görev bulunamadı.');

            $this->crontab->delete($job);
            $output->writeln('<info>'.$this->message('Görev silindi.').'</info>');

            return self::SUCCESS;
        } catch (\Exception $error) {
            return $this->writeErrorAndExit($output, $error);
        }
    }
}
