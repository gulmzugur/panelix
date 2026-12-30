<?php

declare(strict_types=1);

namespace App\Module\Site\Command;

use App\Module\Account\Service\Accounts;
use App\Module\Site\Entity\Domain;
use App\Module\Site\Service\Provisioning;
use App\Shared\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\HttpFoundation\InputBag;

final class DomainAddStaticCommand extends Command
{
    public function __construct(
        private readonly Provisioning $provisioning,
        private readonly Accounts $accounts,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('domain:add:static');
        $this->setDescription('Statik site ekler.');
        $this->addOption('domain', null, InputOption::VALUE_REQUIRED);
        $this->addOption('root', null, InputOption::VALUE_OPTIONAL, 'htdocs alt dizini', '');
        $this->addOption('password', null, InputOption::VALUE_OPTIONAL);
        $this->addOption('keys', null, InputOption::VALUE_OPTIONAL);
        $this->addOption('account', null, InputOption::VALUE_REQUIRED, 'Hesap UUID');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);

            $account = $this->accounts->get($input->getOption('account'));

            $domain = $this->provisioning->create($account, Domain::TYPE_STATIC, new InputBag([
                'domainName' => $input->getOption('domain'),
                'rootDirectory' => $input->getOption('root'),
                'userPassword' => $input->getOption('password'),
                'sshKeys' => $input->getOption('keys'),
            ]));

            $output->writeln(sprintf('<info>'.$this->message('Statik alan adı "%s" eklendi. Sistem kullanıcısı: %s').'</info>', $domain->getDomainName(), $domain->user()));

            return self::SUCCESS;
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }
    }
}