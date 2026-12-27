<?php

declare(strict_types=1);

namespace App\Module\Ssh\Command;

use App\Module\Account\Service\Accounts;
use App\Module\Ssh\Service\Users;
use App\Shared\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class SshUserAddCommand extends Command
{
    public function __construct(
        private readonly Users $users,
        private readonly Accounts $accounts,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('ssh:add');
        $this->setAliases(['ssh-user:add']);
        $this->setDescription('SSH kullanıcısı ekler.');
        $this->addOption('account', null, InputOption::VALUE_REQUIRED, 'Hesap UUID');
        $this->addOption('user', null, InputOption::VALUE_REQUIRED);
        $this->addOption('keys', null, InputOption::VALUE_OPTIONAL);
        $this->addOption('password', null, InputOption::VALUE_OPTIONAL);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);

            $account = $this->accounts->get($input->getOption('account'));

            if (empty(trim((string) $input->getOption('keys'))) && empty(trim((string) $input->getOption('password')))) {
                throw new \InvalidArgumentException($this->message('SSH anahtarı veya parola gerekli'));
            }

            $sshUser = $this->users->create(
                $account,
                strtolower(trim($input->getOption('user'))),
                $input->getOption('password'),
                trim((string) $input->getOption('keys')),
            );

            $output->writeln(sprintf('<info>'.$this->message('SSH kullanıcısı eklendi: %s (%s)').'</info>', $sshUser->user(), $sshUser->home()));
        } catch (\Exception $exception) {
            return $this->writeErrorAndExit($output, $exception);
        }

        return self::SUCCESS;
    }
}