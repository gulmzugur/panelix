<?php

declare(strict_types=1);

namespace App\Module\Ssh\Command;

use App\Module\Ssh\Service\Users;
use App\Shared\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class SshUserDeleteCommand extends Command
{
    public function __construct(
        private readonly Users $users,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('ssh:delete');
        $this->setAliases(['ssh-user:delete']);
        $this->setDescription('SSH kullanıcısını siler.');
        $this->addOption('user', null, InputOption::VALUE_REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);

            $sshUser = $this->users->named(strtolower(trim($input->getOption('user'))))
                ?? throw new \RuntimeException('SSH kullanıcısı bulunamadı');
            $this->users->delete($sshUser);

            $output->writeln('<info>'.$this->message('SSH kullanıcısı silindi.').'</info>');
        } catch (\Exception $exception) {
            return $this->writeErrorAndExit($output, $exception);
        }

        return self::SUCCESS;
    }
}