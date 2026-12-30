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

final class DomainAddPythonCommand extends Command
{
    public function __construct(
        private readonly Provisioning $provisioning,
        private readonly Accounts $accounts,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('domain:add:python');
        $this->setDescription('Python sitesi ekler.');
        $this->addOption('domain', null, InputOption::VALUE_REQUIRED);
        $this->addOption('root', null, InputOption::VALUE_OPTIONAL, 'htdocs alt dizini', '');
        $this->addOption('runtime-version', null, InputOption::VALUE_OPTIONAL, 'Python sürümü', '3.12');
        $this->addOption('port', null, InputOption::VALUE_OPTIONAL, 'Uygulama portu', '8000');
        $this->addOption('start', null, InputOption::VALUE_OPTIONAL, 'Başlatma komutu', 'gunicorn app:app');
        $this->addOption('password', null, InputOption::VALUE_OPTIONAL);
        $this->addOption('account', null, InputOption::VALUE_REQUIRED, 'Hesap UUID');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);

            $account = $this->accounts->get($input->getOption('account'));

            $domain = $this->provisioning->create($account, Domain::TYPE_PYTHON, new InputBag([
                'domainName' => $input->getOption('domain'),
                'rootDirectory' => $input->getOption('root'),
                'pythonVersion' => $input->getOption('runtime-version'),
                'port' => $input->getOption('port'),
                'startCommand' => $input->getOption('start'),
                'userPassword' => $input->getOption('password'),
            ]));

            $output->writeln(sprintf('<info>'.$this->message('Python alan adı "%s" eklendi.').'</info>', $domain->getDomainName()));

            return self::SUCCESS;
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }
    }
}