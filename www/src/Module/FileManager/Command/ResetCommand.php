<?php

declare(strict_types=1);

namespace App\Module\FileManager\Command;

use App\Module\FileManager\Service\Files;
use App\Module\Site\Entity\Domain;
use Doctrine\ORM\EntityManagerInterface;
use App\Shared\Command\Command;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'permission:reset', description: 'Site dosya izinlerini ve sahipliğini sıfırlar.', aliases: ['system:permissions-reset'])]
final class ResetCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Files $files,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $failed = false;
        foreach ($this->entityManager->getRepository(Domain::class)->findAll() as $domain) {
            try {
                if ($domain->user() === null) {
                    continue;
                }

                $this->files->resetPermissions($domain, '/');
                $this->files->chown($domain, '/', $domain->user(), true);

                $output->writeln(sprintf('<info>'.$this->message('İzinler sıfırlandı: %s (%s)').'</info>', $domain->getDomainName(), $domain->userHome()));
            } catch (\InvalidArgumentException | \RuntimeException) {
                $failed = true;
                $output->writeln(sprintf('<error>'.$this->message('%s için izinler sıfırlanamadı.').'</error>', $domain->getDomainName()));
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
