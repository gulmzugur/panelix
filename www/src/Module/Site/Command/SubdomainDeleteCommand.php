<?php

declare(strict_types=1);

namespace App\Module\Site\Command;

use App\Module\Site\Entity\Subdomain;
use App\Module\Site\Subdomain\Subdomains;
use App\Shared\Command\Command;
use App\Shared\Database\Uuid;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class SubdomainDeleteCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Subdomains $subdomains,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('subdomain:delete');
        $this->setDescription('Alt alan adını UUID veya tam adıyla siler.');
        $this->addOption('account', null, InputOption::VALUE_REQUIRED, 'Hesap UUID');
        $this->addOption('domain', null, InputOption::VALUE_REQUIRED, 'Ana site');
        $this->addOption('subdomain', null, InputOption::VALUE_REQUIRED, 'Alt alan adı UUID');
        $this->addOption('host', null, InputOption::VALUE_REQUIRED, 'Tam alt alan adı');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $uuid = $input->getOption('subdomain');
            $host = $input->getOption('host');
            if (($uuid === null) === ($host === null)) {
                throw new \InvalidArgumentException($this->message('--subdomain veya --host seçeneklerinden birini girin.'));
            }

            $query = $this->em->createQueryBuilder()
                ->select('s', 'd', 'a')
                ->from(Subdomain::class, 's')
                ->join('s.domain', 'd')
                ->join('d.account', 'a');
            if ($uuid !== null) {
                $query->andWhere('s.uuid = :uuid')->setParameter('uuid', Uuid::parse($uuid)
                    ?? throw new \InvalidArgumentException($this->message('Alt alan adı UUID değeri geçersiz.')));
            } else {
                $query->andWhere('s.host = :host')->setParameter('host', strtolower(trim($host)));
            }
            if ($input->getOption('account') !== null) {
                $query->andWhere('a.uuid = :account')->setParameter('account', Uuid::parse($input->getOption('account'))
                    ?? throw new \InvalidArgumentException($this->message('Hesap UUID değeri geçersiz.')));
            }
            if ($input->getOption('domain') !== null) {
                $query->andWhere('d.domainName = :domain')->setParameter('domain', strtolower(trim($input->getOption('domain'))));
            }

            $subdomain = $query->getQuery()->getOneOrNullResult()
                ?? throw new \RuntimeException('Alt alan adı bulunamadı.');

            $this->subdomains->delete($subdomain);

            $output->writeln('<info>'.$this->message('Alt alan adı silindi').'</info>');
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }

        return self::SUCCESS;
    }
}