<?php

declare(strict_types=1);

namespace App\Module\Database\Command;

use App\Module\Database\Entity\Database;
use App\Module\Database\Service\Databases;
use App\Shared\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

abstract class DatabaseCommand extends Command
{
    public function __construct(protected readonly Databases $databases)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('account', null, InputOption::VALUE_REQUIRED, 'Hesap UUID');
        $this->addOption('domain', null, InputOption::VALUE_REQUIRED, 'Alan adı');
        $this->addOption('database', null, InputOption::VALUE_REQUIRED, 'Veritabanı UUID');
    }

    final protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);
            $site = $this->databases->site($input->getOption('account'), $input->getOption('domain'));
            $database = $this->databases->find($site, $input->getOption('database'))
                ?? throw new \RuntimeException('Siteye bağlı veritabanı bulunamadı.');
            $message = $this->runWith($database, $input);
            $output->writeln($message, OutputInterface::OUTPUT_RAW);

            return self::SUCCESS;
        } catch (\Exception $error) {
            return $this->writeErrorAndExit($output, $error);
        }
    }

    abstract protected function runWith(Database $database, InputInterface $input): string;
}
