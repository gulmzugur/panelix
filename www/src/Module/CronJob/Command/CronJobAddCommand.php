<?php

declare(strict_types=1);

namespace App\Module\CronJob\Command;

use App\Module\CronJob\Entity\CronJob;
use App\Module\CronJob\Service\Crontab;
use App\Shared\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class CronJobAddCommand extends Command
{
    public function __construct(private readonly Crontab $crontab)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('cron:add');
        $this->setAliases(['cron-job:add']);
        $this->setDescription('Siteye zamanlanmış görev ekler.');
        $this->addOption('account', null, InputOption::VALUE_REQUIRED, 'Hesap UUID');
        $this->addOption('domain', null, InputOption::VALUE_REQUIRED, 'Alan adı');
        $this->addOption('minute', null, InputOption::VALUE_REQUIRED);
        $this->addOption('hour', null, InputOption::VALUE_REQUIRED);
        $this->addOption('day', null, InputOption::VALUE_REQUIRED);
        $this->addOption('month', null, InputOption::VALUE_REQUIRED);
        $this->addOption('weekday', null, InputOption::VALUE_REQUIRED);
        $this->addOption('command', null, InputOption::VALUE_REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $site = $this->crontab->site((string) $input->getOption('account'), (string) $input->getOption('domain'));
            $job = new CronJob();
            $job->setDomain($site);
            $job->setSchedule(
                (string) $input->getOption('minute'),
                (string) $input->getOption('hour'),
                (string) $input->getOption('day'),
                (string) $input->getOption('month'),
                (string) $input->getOption('weekday'),
            );
            $job->setCommand((string) $input->getOption('command'));
            $this->crontab->save($job);
            $output->writeln(sprintf('<info>'.$this->message('Görev oluşturuldu. %s').'</info>', $job->uuid()));

            return self::SUCCESS;
        } catch (\Exception $error) {
            return $this->writeErrorAndExit($output, $error);
        }
    }
}
