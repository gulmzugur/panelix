<?php

declare(strict_types=1);

namespace App\Module\Ftp\Command;

use App\Module\Ftp\Service\Users;
use App\Module\Site\Entity\Domain;
use App\Shared\Command\Command;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class FtpUserAddCommand extends Command
{
    public function __construct(
        private readonly Users $users,
        private readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('ftp:add');
        $this->setAliases(['ftp-user:add']);
        $this->setDescription('FTP kullanıcısı ekler.');
        $this->addOption('domain', null, InputOption::VALUE_REQUIRED);
        $this->addOption('user', null, InputOption::VALUE_REQUIRED);
        $this->addOption('password', null, InputOption::VALUE_REQUIRED);
        $this->addOption('directory', null, InputOption::VALUE_OPTIONAL, 'Alan adı dizinine göre yol (varsayılan: ana dizin)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);

            $domain = $this->entityManager
                ->getRepository(Domain::class)
                ->findOneBy(['domainName' => mb_strtolower(trim($input->getOption('domain')))]);

            if ($domain === null) {
                throw new \RuntimeException('Alan adı bulunamadı');
            }

            if ($domain->user() === null) {
                throw new \RuntimeException('Alan adının sistem kullanıcısı yok');
            }

            // Erişim derinliği: directory domain home altında bir path'tir.
            $directory = $domain->userHome();
            $relativeDirectory = trim((string) $input->getOption('directory'), "/\\ \t\n\r");

            if ($relativeDirectory !== '') {
                if (strpos($relativeDirectory, '..') !== false) {
                    throw new \InvalidArgumentException($this->message('Geçersiz dizin: üst dizine geçilemez'));
                }

                $directory .= '/' . $relativeDirectory;
            }

            $ftpUser = $this->users->create(
                $domain,
                strtolower(trim($input->getOption('user'))),
                (string) $input->getOption('password'),
                $directory,
            );

            $output->writeln(sprintf('<info>'.$this->message('FTP kullanıcısı eklendi: %s (chroot: %s)').'</info>', $ftpUser->user(), $ftpUser->directory()));
        } catch (\Exception $exception) {
            return $this->writeErrorAndExit($output, $exception);
        }

        return self::SUCCESS;
    }
}