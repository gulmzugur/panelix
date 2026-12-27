<?php

declare(strict_types=1);

namespace App\Module\Account\Command;

use App\Module\Account\Entity\Account;
use App\Module\Account\Service\Accounts;
use App\Module\Account\Service\Limits;
use App\Shared\Command\Command;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class AccountLimitsApplyCommand extends Command
{
    public function __construct(
        private readonly Accounts $accounts,
        private readonly EntityManagerInterface $entities,
        private readonly Limits $limits,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('account:limits:apply');
        $this->setDescription('Kaynak limitlerini uygular. Hesap belirtilmezse tüm hesaplar işlenir.');
        $this->addOption('account', null, InputOption::VALUE_OPTIONAL, 'Hesap UUID');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $accounts = $input->hasParameterOption('--account')
                ? [$this->accounts->get((string) $input->getOption('account'))]
                : $this->entities->getRepository(Account::class)->findAll();

            foreach ($accounts as $account) {
                $this->limits->apply($account);
                $used = $this->limits->check($account);
                $this->limits->enforce($account);
                if (null !== $used) {
                    $output->writeln(sprintf('<info>'.$this->message('%s disk kullanımı %d MB').'</info>', $account->uuid(), round($used / 1048576)));
                }
            }
            $this->limits->reloadNginx();
            $output->writeln('<info>'.$this->message('Limitler uygulandı.').'</info>');

            return self::SUCCESS;
        } catch (\Exception $error) {
            return $this->writeErrorAndExit($output, $error);
        }
    }
}
