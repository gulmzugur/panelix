<?php

declare(strict_types=1);

namespace App\Module\Account\Command;

use App\Module\Account\Entity\AccountUser;
use App\Module\Account\Service\Accounts;
use App\Module\Account\Service\Members;
use App\Shared\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class AccountUserAddCommand extends Command
{
    public function __construct(
        private readonly Accounts $accounts,
        private readonly Members $members,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('account:user:add');
        $this->setAliases(['account-user:add']);
        $this->setDescription('Hesaba üye ekler.');
        $this->addOption('account', null, InputOption::VALUE_REQUIRED, 'Hesap UUID');
        $this->addOption('email', null, InputOption::VALUE_REQUIRED);
        $this->addOption('first', null, InputOption::VALUE_REQUIRED);
        $this->addOption('last', null, InputOption::VALUE_REQUIRED);
        $this->addOption('password', null, InputOption::VALUE_REQUIRED);
        $this->addOption('role', null, InputOption::VALUE_OPTIONAL, 'owner|admin|member|deployer|viewer', 'member');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);
            $account = $this->accounts->get($input->getOption('account'));
            $role = match (strtolower(trim((string) $input->getOption('role')))) {
                'owner' => AccountUser::ROLE_OWNER,
                'admin', 'member' => AccountUser::ROLE_ADMIN,
                'deployer' => AccountUser::ROLE_DEPLOYER,
                'viewer' => AccountUser::ROLE_VIEWER,
                default => throw new \InvalidArgumentException($this->message('Geçersiz üye rolü.')),
            };
            $member = $this->members->add(
                $account,
                $role,
                $input->getOption('email'),
                $input->getOption('first'),
                $input->getOption('last'),
                $input->getOption('password'),
            );
            $output->writeln(sprintf('<info>'.$this->message('Üye oluşturuldu. UUID %s').'</info>', $member->uuid()));

            return self::SUCCESS;
        } catch (\Exception $error) {
            return $this->writeErrorAndExit($output, $error);
        }
    }
}
