<?php

declare(strict_types=1);

namespace App\Module\Supervisor\Command;

use App\Module\Account\Service\Accounts;
use App\Module\Supervisor\Service\Programs;
use App\Shared\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class SupervisorProcessAddCommand extends Command
{
    public function __construct(
        private readonly Programs $programs,
        private readonly Accounts $accounts,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('supervisor:add');
        $this->setAliases(['supervisor-process:add']);
        $this->setDescription('Siteye Supervisor süreci ekler ve süreç UUID’sini gösterir.');
        $this->addOption('account', null, InputOption::VALUE_REQUIRED, 'Hesap UUID');
        $this->addOption('domain', null, InputOption::VALUE_REQUIRED, 'Alan adı');
        $this->addOption('name', null, InputOption::VALUE_REQUIRED);
        $this->addOption('command', null, InputOption::VALUE_REQUIRED);
        $this->addOption('dir', null, InputOption::VALUE_OPTIONAL);
        $this->addOption('procs', null, InputOption::VALUE_OPTIONAL, '', '1');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);

            $site = $this->accounts->site(trim($input->getOption('account')), $input->getOption('domain'));
            $count = filter_var($input->getOption('procs'), FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1, 'max_range' => 32],
            ]);
            if ($count === false) {
                throw new \InvalidArgumentException($this->message('Süreç sayısı 1 ile 32 arasında olmalı.'));
            }

            $process = $this->programs->create($site, $input->getOption('name'));
            $process->setCommand(trim($input->getOption('command')));
            $process->setWorkingDirectory($input->getOption('dir') ?? $site->userHome());
            $process->setNumProcs($count);
            $this->programs->save($process);

            $output->writeln(sprintf('<info>'.$this->message('Supervisor süreci eklendi: %s (%s)').'</info>', $process->name(), $process->uuid()));
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }

        return self::SUCCESS;
    }
}
