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

final class BackupRestoreCommand extends Command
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
        $this->setName('backup:restore');
        $this->setDescription('Alan adının yedeğini geri yükler.');
        $this->addOption('file', null, InputOption::VALUE_REQUIRED, '/opt/panelix/backups/sites altındaki yedek dosyası');
        $this->addOption('account', null, InputOption::VALUE_OPTIONAL, 'Hesap UUID');
        $this->addOption('domain', null, InputOption::VALUE_REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);

            $name = mb_strtolower(trim((string) $input->getOption('domain')));
            $domain = $input->hasParameterOption('--account')
                ? $this->accounts->site((string) $input->getOption('account'), $name)
                : $this->entityManager->getRepository(Domain::class)->findOneBy(['domainName' => $name]);

            if ($domain === null) {
                throw new \RuntimeException('Alan adı bulunamadı');
            }

            $this->archiver->restore($domain, (string) $input->getOption('file'));

            $output->writeln('<info>'.$this->message('Geri yükleme tamamlandı').'</info>');
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }

        return self::SUCCESS;
    }
}