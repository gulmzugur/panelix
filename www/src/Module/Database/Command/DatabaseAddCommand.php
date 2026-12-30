<?php

declare(strict_types=1);

namespace App\Module\Database\Command;

use App\Module\Database\Entity\Database;
use App\Module\Database\Service\Databases;
use App\Shared\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class DatabaseAddCommand extends Command
{
    public function __construct(private readonly Databases $databases)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('database:add');
        $this->setDescription('Site için veritabanı ve kullanıcı oluşturur.');
        $this->addOption('account', null, InputOption::VALUE_REQUIRED, 'Hesap UUID');
        $this->addOption('domain', null, InputOption::VALUE_REQUIRED, 'Alan adı');
        $this->addOption('name', null, InputOption::VALUE_REQUIRED);
        $this->addOption('type', null, InputOption::VALUE_REQUIRED, 'mysql, mariadb, postgresql veya mongodb', Database::TYPE_MYSQL);
        $this->addOption('user', null, InputOption::VALUE_REQUIRED);
        $this->addOption('password', null, InputOption::VALUE_REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);
            $site = $this->databases->site($input->getOption('account'), $input->getOption('domain'));
            $member = $this->databases->member($input->getOption('user'), $input->getOption('password'));
            $database = $this->databases->create($site, $input->getOption('name'), $input->getOption('type'), $member);
            $output->writeln(sprintf('<info>'.$this->message('%s oluşturuldu. %s').'</info>', $database->name(), $database->uuid()));

            return self::SUCCESS;
        } catch (\InvalidArgumentException|\DomainException $error) {
            return $this->writeErrorAndExit($output, $error);
        } catch (\Exception) {
            $output->writeln('<error>'.$this->message('Veritabanı oluşturulamadı.').'</error>');

            return self::FAILURE;
        }
    }
}
