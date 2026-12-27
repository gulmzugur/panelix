<?php

declare(strict_types=1);

namespace App\Module\Account\Command;

use App\Module\Account\Service\Accounts;
use App\Module\Account\Service\Members;
use App\Shared\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class AccountUserDeleteCommand extends Command
{
    public function __construct(
        private readonly Accounts $accounts,
        private readonly Members $members,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('account:user:delete');
        $this->setAliases(['account-user:delete']);
        $this->setDescription('Belirtilen hesaptaki üyeyi siler.');
        $this->addOption('account', null, InputOption::VALUE_REQUIRED, 'Hesap UUID');
        $this->addOption('member', null, InputOption::VALUE_REQUIRED, 'Üye UUID');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);
            $account = $this->accounts->get($input->getOption('account'));
            $member = $this->members->find($account, $input->getOption('member'))
                ?? throw new \RuntimeException('Üye bulunamadı.');
            $this->members->delete($member);
            $output->writeln('<info>'.$this->message('Üye silindi.').'</info>');

            return self::SUCCESS;
        } catch (\Exception $error) {
            return $this->writeErrorAndExit($output, $error);
        }
    }
}
