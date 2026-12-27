<?php

declare(strict_types=1);

namespace App\Module\Database\Command;

use App\Module\Database\Entity\DatabaseServer;
use App\Shared\Command\Command;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

final class DatabaseShowMasterCredentialsCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('database:credentials');
        $this->setAliases(['database:show-master-credentials']);
        $this->setDescription('Veritabanı erişim bilgilerini gösterir.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $servers = $this->entityManager
                ->getRepository(DatabaseServer::class)
                ->findBy(['isActive' => true]);

            if (empty($servers)) {
                $output->writeln('<comment>'.$this->message('Etkin veritabanı sunucusu yapılandırılmamış').'</comment>');

                return self::SUCCESS;
            }

            foreach ($servers as $server) {
                $output->writeln(sprintf(
                    '<info>%s (%s)</info> host=%s port=%s user=%s password=%s',
                    $server->engine(),
                    $server->version() ?? '',
                    $server->host(),
                    $server->port(),
                    $server->user(),
                    $server->plain() ?? '(decrypt failed)'
                ));
            }
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }

        return self::SUCCESS;
    }
}