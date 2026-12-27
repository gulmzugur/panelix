<?php

declare(strict_types=1);

namespace App\Module\Account\Command;

use App\Module\Account\Service\Accounts;
use App\Shared\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class AccountDeleteCommand extends Command
{
    public function __construct(
        private readonly Accounts $accounts,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('account:delete');
        $this->setDescription('Bağlı sitesi ve SSH kullanıcısı olmayan hesabı siler.');
        $this->addOption('account', null, InputOption::VALUE_REQUIRED, 'Hesap UUID');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);
            $account = $this->accounts->get($input->getOption('account'));
            $this->accounts->delete($account);
            $output->writeln('<info>'.$this->message('Hesap silindi.').'</info>');

            return self::SUCCESS;
        } catch (\Exception $error) {
            return $this->writeErrorAndExit($output, $error);
        }
    }
}
