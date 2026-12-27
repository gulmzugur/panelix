<?php

declare(strict_types=1);

namespace App\Module\Account\Command;

use App\Module\Account\Service\Accounts;
use App\Module\Account\Service\Members;
use App\Shared\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class AccountUserListCommand extends Command
{
    public function __construct(
        private readonly Accounts $accounts,
        private readonly Members $members,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('account:user:list');
        $this->setAliases(['account-user:list']);
        $this->setDescription('Hesap üyelerini UUID değerleriyle listeler.');
        $this->addOption('account', null, InputOption::VALUE_OPTIONAL, 'Hesap UUID');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $account = $input->hasParameterOption('--account')
                ? $this->accounts->get((string) $input->getOption('account'))
                : null;
            $users = $this->members->list($account);
            if (!$users) {
                $output->writeln($this->message('Üye bulunamadı.'));
            }
            foreach ($users as $user) {
                $output->writeln(sprintf(
                    '%s  %s  %s %s  [%s]  %s (%s)  %s',
                    $user->uuid(),
                    $user->email(),
                    $user->firstName(),
                    $user->lastName(),
                    $user->role().($user->enabled() ? '' : '/disabled'),
                    $user->account()->name(),
                    $user->account()->uuid(),
                    $user->login()?->format('Y-m-d H:i') ?? '—',
                ), OutputInterface::OUTPUT_RAW);
            }

            return self::SUCCESS;
        } catch (\Exception $error) {
            return $this->writeErrorAndExit($output, $error);
        }
    }
}
