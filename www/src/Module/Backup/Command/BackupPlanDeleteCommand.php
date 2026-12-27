<?php

declare(strict_types=1);

namespace App\Module\Backup\Command;

use App\Module\Backup\Service\Plans;
use App\Shared\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * panelix backup planı silme: backup:plan:delete --plan
 */
final class BackupPlanDeleteCommand extends Command
{
    public function __construct(
        private readonly Plans $plans,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('backup:plan:delete');
        $this->setDescription('Yedekleme planını siler.');
        $this->addOption('plan', null, InputOption::VALUE_REQUIRED, 'Plan UUID');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);

            $plan = $this->plans->get($input->getOption('plan'));

            $this->plans->delete($plan);

            $output->writeln('<info>'.$this->message('Yedekleme planı silindi.').'</info>');

            return self::SUCCESS;
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }
    }
}
