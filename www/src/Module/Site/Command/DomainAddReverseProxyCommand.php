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

final class DomainAddReverseProxyCommand extends Command
{
    public function __construct(
        private readonly Provisioning $provisioning,
        private readonly Accounts $accounts,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('domain:add:reverse-proxy');
        $this->setDescription('Ters vekil sunucu ekler.');
        $this->addOption('domain', null, InputOption::VALUE_REQUIRED);
        $this->addOption('upstream', null, InputOption::VALUE_REQUIRED);
        $this->addOption('password', null, InputOption::VALUE_OPTIONAL);
        $this->addOption('account', null, InputOption::VALUE_REQUIRED, 'Hesap UUID');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);

            $account = $this->accounts->get($input->getOption('account'));

            $domain = $this->provisioning->create($account, Domain::TYPE_REVERSE_PROXY, new InputBag([
                'domainName' => $input->getOption('domain'),
                'reverseProxyUrl' => $input->getOption('upstream'),
                'userPassword' => $input->getOption('password'),
            ]));

            $output->writeln(sprintf('<info>'.$this->message('Ters vekil sunucu alan adı "%s" eklendi.').'</info>', $domain->getDomainName()));

            return self::SUCCESS;
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }
    }
}