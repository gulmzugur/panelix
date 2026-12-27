<?php

declare(strict_types=1);

namespace App\Module\Site\Command;

use App\Module\Account\Service\Accounts;
use App\Module\Site\Deleter\DomainDeleter;
use App\Module\Site\Entity\Domain;
use App\Shared\Command\Command;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class DomainDeleteCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly DomainDeleter $domainDeleter,
        private readonly Accounts $accounts,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('domain:delete');
        $this->setDescription('Siteyi siler.');
        $this->addOption('account', null, InputOption::VALUE_OPTIONAL, 'Hesap UUID');
        $this->addOption('domain', null, InputOption::VALUE_REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);

            $name = mb_strtolower(trim($input->getOption('domain')));
            $domain = $input->hasParameterOption('--account')
                ? $this->accounts->site((string) $input->getOption('account'), $name)
                : $this->entityManager->getRepository(Domain::class)->findOneBy(['domainName' => $name]);
            if ($domain === null) {
                throw new \RuntimeException('Alan adı bulunamadı');
            }

            $this->domainDeleter->delete($domain);
            $this->entityManager->remove($domain);
            $this->entityManager->flush();

            $output->writeln('<info>'.$this->message('Alan adı silindi.').'</info>');
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }

        return self::SUCCESS;
    }
}