<?php

declare(strict_types=1);

namespace App\Module\Backup\Command;

use App\Module\Account\Service\Accounts;
use App\Module\Backup\Service\Archiver;
use App\Module\Site\Entity\Domain;
use App\Shared\Command\Command;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class BackupCreateCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Archiver $archiver,
        private readonly Accounts $accounts,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('backup:create');
        $this->setDescription('Tüm siteleri, bir hesabı veya bir alan adını yedekler.');
        $this->addOption('account', null, InputOption::VALUE_OPTIONAL, 'Hesap UUID');
        $this->addOption('domain', null, InputOption::VALUE_OPTIONAL, 'Yalnızca bu alan adını yedekle');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $repository = $this->entityManager->getRepository(Domain::class);

            $account = $input->hasParameterOption('--account')
                ? $this->accounts->get((string) $input->getOption('account'))
                : null;
            $criteria = $account ? ['account' => $account] : [];
            if ($input->hasParameterOption('--domain')) {
                $criteria['domainName'] = mb_strtolower(trim((string) $input->getOption('domain')));
                $domain = $repository->findOneBy($criteria) ?? throw new \RuntimeException('Alan adı bulunamadı');
                $domains = [$domain];
            } else {
                $domains = $repository->findBy($criteria, ['domainName' => 'ASC']);
            }

            foreach ($domains as $domain) {
                $file = $this->archiver->create($domain);
                $output->writeln(sprintf('<info>'.$this->message('Yedek oluşturuldu: %s').'</info>', $file));
            }
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }

        return self::SUCCESS;
    }
}