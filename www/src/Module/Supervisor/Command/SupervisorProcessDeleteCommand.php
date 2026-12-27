<?php

declare(strict_types=1);

namespace App\Module\Supervisor\Command;

use App\Module\Account\Service\Accounts;
use App\Module\Supervisor\Service\Programs;
use App\Shared\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class SupervisorProcessDeleteCommand extends Command
{
    public function __construct(
        private readonly Programs $programs,
        private readonly Accounts $accounts,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('supervisor:delete');
        $this->setAliases(['supervisor-process:delete']);
        $this->setDescription('Sitenin Supervisor sürecini siler.');
        $this->addOption('account', null, InputOption::VALUE_REQUIRED, 'Hesap UUID');
        $this->addOption('domain', null, InputOption::VALUE_REQUIRED, 'Alan adı');
        $this->addOption('process', null, InputOption::VALUE_REQUIRED, 'Süreç UUID');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);

            $site = $this->accounts->site(trim($input->getOption('account')), $input->getOption('domain'));
            $process = $this->programs->find($site, trim($input->getOption('process')))
                ?? throw new \InvalidArgumentException($this->message('Supervisor süreci bulunamadı.'));

            $this->programs->delete($process);

            $output->writeln('<info>'.$this->message('Supervisor süreci silindi').'</info>');
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }

        return self::SUCCESS;
    }
}
