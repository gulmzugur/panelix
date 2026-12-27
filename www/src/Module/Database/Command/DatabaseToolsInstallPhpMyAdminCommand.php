<?php

declare(strict_types=1);

namespace App\Module\Database\Command;

use App\Module\Database\Service\Installer;
use App\Shared\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

final class DatabaseToolsInstallPhpMyAdminCommand extends Command
{
    public function __construct(private readonly Installer $installer)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('database:phpmyadmin:install');
        $this->setAliases(['database:tools:install-phpmyadmin']);
        $this->setDescription('phpMyAdmin kurar.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->installer->install();

            $output->writeln('<info>'.$this->message('phpMyAdmin kuruldu. Panelde /pma üzerinden giriş yapın.').'</info>');
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }

        return self::SUCCESS;
    }
}