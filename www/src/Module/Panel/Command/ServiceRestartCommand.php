<?php

declare(strict_types=1);

namespace App\Module\Panel\Command;

use App\Shared\Command\Command;
use App\Shared\System\CommandExecutor;
use App\Shared\System\Command\ServiceRestartCommand as Restart;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class ServiceRestartCommand extends Command
{
    public function __construct(
        private readonly CommandExecutor $commandExecutor,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('service:restart');
        $this->setDescription('Servisi yeniden başlatır.');
        $this->addOption('service', null, InputOption::VALUE_REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);

            $command = new Restart();
            $command->setService($input->getOption('service'));
            $this->commandExecutor->execute($command, 60);

            $output->writeln(sprintf('<info>'.$this->message('Servis yeniden başlatıldı: %s').'</info>', $input->getOption('service')));
        } catch (\Exception $exception) {
            return $this->writeErrorAndExit($output, $exception);
        }

        return self::SUCCESS;
    }
}