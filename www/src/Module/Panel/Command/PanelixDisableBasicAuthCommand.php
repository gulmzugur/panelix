<?php

declare(strict_types=1);

namespace App\Module\Panel\Command;

use App\Module\Site\Entity\Domain;
use App\Module\WebServer\Nginx\Vhosts;
use App\Shared\Command\Command;
use App\Shared\System\Command\DeleteFileCommand;
use App\Shared\System\CommandExecutor;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class PanelixDisableBasicAuthCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Vhosts $vhosts,
        private readonly CommandExecutor $executor,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('auth:disable');
        $this->setAliases(['basic-auth:disable']);
        $this->setDescription('Temel kimlik doğrulamasını kapatır.');
        $this->addOption('domain', null, InputOption::VALUE_REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);

            $domain = $this->entityManager->getRepository(Domain::class)->findOneBy(['domainName' => mb_strtolower(trim($input->getOption('domain')))]);

            if ($domain === null) {
                throw new \RuntimeException('Alan adı bulunamadı');
            }

            $auth = $domain->basicAuth();
            $domain->setBasicAuth(null);
            try {
                $this->vhosts->update($domain, null, function () use ($auth): void {
                    if (null !== $auth) {
                        $this->entityManager->remove($auth);
                        $this->entityManager->flush();
                    }
                });
            } catch (\Throwable $error) {
                $domain->setBasicAuth($auth);

                throw $error;
            }

            // Nginx geri alınırsa önceki yapılandırma hâlâ bu dosyayı kullanır.
            $delete = new DeleteFileCommand();
            $delete->setFile(sprintf('/etc/nginx/basic-auth/%s', $domain->getDomainName()));
            try {
                $this->executor->execute($delete, 10);
            } catch (\Exception) {
                $output->writeln('<comment>'.$this->message('Temel kimlik doğrulaması kapatıldı ancak kimlik dosyası silinemedi.').'</comment>');
            }

            $output->writeln(sprintf('<info>'.$this->message('%s için temel kimlik doğrulaması kapatıldı').'</info>', $domain->getDomainName()));
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }

        return self::SUCCESS;
    }
}