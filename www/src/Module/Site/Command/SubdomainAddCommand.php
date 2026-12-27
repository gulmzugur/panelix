<?php

declare(strict_types=1);

namespace App\Module\Site\Command;

use App\Module\Account\Service\Accounts;
use App\Module\Site\Entity\Domain;
use App\Module\Site\Subdomain\Subdomains;
use App\Shared\Command\Command;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class SubdomainAddCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Subdomains $subdomains,
        private readonly Accounts $accounts,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('subdomain:add');
        $this->setDescription('Siteye alt alan adı ekler.');
        $this->addOption('account', null, InputOption::VALUE_OPTIONAL, 'Hesap UUID');
        $this->addOption('domain', null, InputOption::VALUE_REQUIRED);
        $this->addOption('host', null, InputOption::VALUE_REQUIRED);
        $this->addOption('type', null, InputOption::VALUE_OPTIONAL, 'Alt alan adı türü', 'application');
        $this->addOption('root', null, InputOption::VALUE_OPTIONAL);
        $this->addOption('url', null, InputOption::VALUE_OPTIONAL);
        $this->addOption('upstream', null, InputOption::VALUE_OPTIONAL);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);

            $name = strtolower(trim((string) $input->getOption('domain')));
            $domain = $input->hasParameterOption('--account')
                ? $this->accounts->site((string) $input->getOption('account'), $name)
                : $this->em->getRepository(Domain::class)->findOneBy(['domainName' => $name]);

            if ($domain === null) {
                throw new \RuntimeException('Alan adı bulunamadı');
            }

            $subdomain = $this->subdomains->create($domain, [
                'host' => (string) $input->getOption('host'),
                'type' => (string) $input->getOption('type'),
                'rootDirectory' => $input->getOption('root'),
                'redirectUrl' => $input->getOption('url'),
                'reverseProxyUrl' => $input->getOption('upstream'),
            ]);

            $output->writeln(sprintf('<info>'.$this->message('Alt alan adı eklendi: %s (kök: htdocs/%s) %s').'</info>', $subdomain->host(), $subdomain->root(), $subdomain->uuid()));
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }

        return self::SUCCESS;
    }
}