<?php

declare(strict_types=1);

namespace App\Module\Ssl\Command;

use App\Module\Site\Entity\Domain;
use App\Module\Ssl\Service\Certificates;
use App\Shared\Command\Command;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'ssl:issue', description: 'Let’s Encrypt sertifikası alır.', aliases: ['lets-encrypt:install-certificate', 'domain:install:certificate'])]
final class IssueCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Certificates $certificates,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('domain', null, InputOption::VALUE_REQUIRED);
        $this->addOption('domains', null, InputOption::VALUE_REQUIRED);
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Hazırlık ortamı (deneme)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);

            $domain = $this->entityManager->getRepository(Domain::class)->findOneBy(['domainName' => mb_strtolower(trim($input->getOption('domain')))]);

            if ($domain === null) {
                throw new \RuntimeException('Alan adı bulunamadı');
            }

            $domains = array_values(array_filter(array_map('trim', explode(',', (string) $input->getOption('domains')))));

            if (empty($domains)) {
                throw new \RuntimeException('Sertifika için alan adı belirtilmedi');
            }

            $trial = $input->getOption('dry-run');
            $certificate = $this->certificates->issue($domain, $domains, $trial);

            $output->writeln(sprintf('<info>'.$this->message('%s: %s (geçerlilik: %s)').'</info>', $trial ? $this->message('Deneme tamamlandı') : $this->message('Sertifika kuruldu'), $certificate->name(), $certificate->validUntil()?->format('Y-m-d')));
        } catch (\InvalidArgumentException $error) {
            return $this->writeErrorAndExit($output, $error);
        } catch (\Exception) {
            $output->writeln('<error>'.$this->message('Sertifika işlemi başarısız. Alan adı ve sertifika yapılandırmasını kontrol edin.').'</error>');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}