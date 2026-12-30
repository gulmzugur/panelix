<?php

declare(strict_types=1);

namespace App\Module\Site\Command;

use App\Module\Account\Service\Accounts;
use App\Module\WebServer\Nginx\Vhosts;
use App\Shared\Command\Command;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class Optimize extends Command
{
    public function __construct(
        private readonly Accounts $accounts,
        private readonly Vhosts $vhosts,
        private readonly EntityManagerInterface $entities,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('site:optimize')->setAliases(['domain:optimize']);
        $this->setDescription('Site için metin sıkıştırmasını etkinleştirir.');
        $this->addOption('account', null, InputOption::VALUE_REQUIRED, 'Hesap UUID');
        $this->addOption('domain', null, InputOption::VALUE_REQUIRED, 'Alan adı');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);
            $site = $this->accounts->site($input->getOption('account'), $input->getOption('domain'));
            $message = $this->vhosts->optimize($site, fn () => $this->entities->flush());
            $output->writeln($this->message($message), OutputInterface::OUTPUT_RAW);

            return self::SUCCESS;
        } catch (\Exception $error) {
            return $this->writeErrorAndExit($output, $error);
        }
    }
}
