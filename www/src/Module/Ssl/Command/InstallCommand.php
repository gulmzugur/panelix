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

#[AsCommand(name: 'ssl:install', description: 'Özel TLS sertifikasını kurar.', aliases: ['lets-encrypt:renew-custom-domain-certificate'])]
final class InstallCommand extends Command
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
        $this->addOption('cert', null, InputOption::VALUE_REQUIRED, 'Sertifika zinciri dosyasının yolu');
        $this->addOption('key', null, InputOption::VALUE_REQUIRED, 'Özel anahtarın yolu');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);

            $domain = $this->entityManager->getRepository(Domain::class)->findOneBy(['domainName' => mb_strtolower(trim($input->getOption('domain')))]);

            if ($domain === null) {
                throw new \RuntimeException('Alan adı bulunamadı');
            }

            $certFile = (string) $input->getOption('cert');
            $keyFile = (string) $input->getOption('key');

            if (!is_file($certFile) || !is_file($keyFile) || !is_readable($certFile) || !is_readable($keyFile)) {
                throw new \RuntimeException('Panel sertifika veya anahtar dosyasını okuyamıyor');
            }

            $certificate = $this->certificates->install(
                $domain,
                (string) file_get_contents($certFile),
                (string) file_get_contents($keyFile),
                [$domain->getDomainName()]
            );

            $output->writeln(sprintf('<info>'.$this->message('%s için özel sertifika kuruldu (son geçerlilik: %s)').'</info>', $domain->getDomainName(), $certificate->validUntil()?->format('Y-m-d')));
        } catch (\InvalidArgumentException $error) {
            return $this->writeErrorAndExit($output, $error);
        } catch (\Exception) {
            $output->writeln('<error>'.$this->message('Sertifika işlemi başarısız. Alan adı ve sertifika yapılandırmasını kontrol edin.').'</error>');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}