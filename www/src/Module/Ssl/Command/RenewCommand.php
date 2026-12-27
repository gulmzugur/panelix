<?php

declare(strict_types=1);

namespace App\Module\Ssl\Command;

use App\Module\Ssl\Entity\Certificate;
use App\Module\Ssl\Service\Certificates;
use App\Shared\Command\Command;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'ssl:renew', description: 'Süresi yaklaşan etkin sertifikaları yeniler.', aliases: ['lets-encrypt:renew-certificates'])]
final class RenewCommand extends Command
{
    public function __construct(
        private readonly Certificates $certificates,
        private readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $certificates = $this->entityManager->getRepository(Certificate::class)
            ->createQueryBuilder('cert')
            ->innerJoin('cert.domain', 'site')
            ->addSelect('site')
            ->where('site.activeCertificate = cert.id')
            ->andWhere('cert.autoRenew = true')
            ->andWhere('cert.type = :type')
            ->andWhere('cert.validUntil <= :deadline OR cert.validUntil IS NULL')
            ->setParameter('type', Certificate::TYPE_LETS_ENCRYPT)
            ->setParameter('deadline', new \DateTimeImmutable('+30 days'))
            ->getQuery()
            ->getResult();

        $status = self::SUCCESS;
        foreach ($certificates as $certificate) {
            try {
                $this->certificates->renew($certificate);
                $output->writeln(sprintf('<info>'.$this->message('%s yenilendi').'</info>', $certificate->name()));
            } catch (\Exception) {
                $status = self::FAILURE;
                $output->writeln(sprintf('<error>'.$this->message('%s yenilenemedi').'</error>', $certificate->name()));
            }
        }

        return $status;
    }
}
