<?php

declare(strict_types=1);

namespace App\Module\Ssl\Command;

use App\Module\Site\Entity\Domain;
use App\Module\Ssl\Service\Certificates;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'ssl:pending', description: 'Yeni siteler için DNS ve sertifika işlemlerini yeniden dener.')]
final class PendingCommand extends Command
{
    public function __construct(private EntityManagerInterface $em, private Certificates $certificates,
        private \App\Module\Ssl\Service\SiteDns $dns,
        private \App\Module\Site\Subdomain\Subdomains $children)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        foreach (glob(dirname(__DIR__, 4).'/var/pending-ssl-*') ?: [] as $file) {
            $uuid = substr(basename($file), strlen('pending-ssl-'));
            $site = $this->em->getRepository(Domain::class)->findOneBy(['uuid' => $uuid]);
            if (!$site || ($site->activeCertificate() && $site->activeCertificate()->type() !== 'lets-encrypt')) {
                unlink($file);
                continue;
            }
            if (filemtime($file) > time()) {
                continue;
            }
            $name = strtolower($site->getDomainName());
            if (!$site->account()->active() || str_ends_with('.'.$name, '.visionrentacar.com')) {
                touch($file, time() + 900);
                continue;
            }
            try {
                $records = $this->dns->records($site, true);
                $active = $site->activeCertificate()?->domains() ?? [];
                $names = array_keys(array_filter($records, static fn ($r) => $r['ready']));
                $pending = array_diff(array_keys($records), $names, ['www.'.$name]);
                if (in_array($name, $names, true) && array_diff($names, $active)
                    && !array_diff(array_intersect($active, array_keys($records)), $names)) {
                    $this->certificates->issue($site, $names);
                    $active = $names;
                }
                foreach ($site->subdomains() as $sub) {
                    if ($sub->active() && in_array($sub->host(), $active, true)) {
                        $this->children->write($sub);
                    }
                }
                if ($pending || array_diff($names, $active)) {
                    touch($file, time() + 900);
                    continue;
                }
                unlink($file);
                $output->writeln($name.' HTTPS enabled.');
            } catch (\Throwable) {
                $attempt = min(6, 1 + (int) file_get_contents($file));
                file_put_contents($file, (string) $attempt);
                touch($file, time() + 900 * (2 ** $attempt));
                $output->writeln($name.' için doğrulama yeniden denenecek.');
                if (!$this->em->isOpen()) {
                    return self::FAILURE;
                }
            }
        }

        return self::SUCCESS;
    }
}
