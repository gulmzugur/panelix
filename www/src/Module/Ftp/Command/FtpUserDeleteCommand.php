<?php

declare(strict_types=1);

namespace App\Module\Ftp\Command;

use App\Module\Ftp\Service\Users;
use App\Shared\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class FtpUserDeleteCommand extends Command
{
    public function __construct(
        private readonly Users $users,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('ftp:delete');
        $this->setAliases(['ftp-user:delete']);
        $this->setDescription('FTP kullanıcısını siler.');
        $this->addOption('user', null, InputOption::VALUE_REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);

            $ftpUser = $this->users->named(strtolower(trim($input->getOption('user'))))
                ?? throw new \RuntimeException('FTP kullanıcısı bulunamadı');
            $this->users->delete($ftpUser);

            $output->writeln('<info>'.$this->message('FTP kullanıcısı silindi.').'</info>');
        } catch (\Exception $exception) {
            return $this->writeErrorAndExit($output, $exception);
        }

        return self::SUCCESS;
    }
}