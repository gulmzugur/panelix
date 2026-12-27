<?php

declare(strict_types=1);

namespace App\Module\Monitoring\Service;

use App\Module\Site\Entity\Domain;
use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;
use Doctrine\ORM\EntityManagerInterface;

final class SiteChecks
{
    public function __construct(private readonly EntityManagerInterface $entities, private readonly CommandExecutor $executor)
    {
    }

    /** Probe the local vhost, without following redirects or resolving customer-controlled DNS. */
    public function collect(): int
    {
        $db = $this->entities->getConnection();
        $db->executeStatement('DELETE FROM site_check WHERE measured_at < ?', [time() - 31 * 86400]);
        $sites = $this->entities->createQuery('SELECT d, c FROM '.Domain::class.' d LEFT JOIN d.activeCertificate c')->getResult();
        $count = 0;
        foreach ($sites as $site) {
            $host = $site->getDomainName();
            if (!filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
                continue;
            }
            $path = $site->runtimeOptions()['healthPath'] ?? '/';
            if (!is_string($path) || !preg_match('~^/[a-zA-Z0-9_./-]{0,180}$~D', $path) || str_contains($path, '..')) {
                continue;
            }
            $tls = $site->activeCertificate() !== null;
            $check = new Command();
            $check->setName('SiteCheck');
            $check->setCommand(sprintf(
                '/usr/bin/curl -q --noproxy "*" --silent --head --max-time 5 --output /dev/null --write-out "%%{http_code}" --resolve %s %s',
                escapeshellarg($host.':'.($tls ? 443 : 80).':127.0.0.1'),
                escapeshellarg(($tls ? 'https://' : 'http://').$host.$path)
            ));
            $start = hrtime(true);
            $status = null;
            try {
                $this->executor->execute($check, 7);
                if (preg_match('/^[1-5][0-9]{2}$/D', trim((string) $check->output()))) {
                    $status = (int) $check->output();
                }
            } catch (\Exception) {
                // An unavailable probe is distinct from an HTTP response.
            }
            $db->insert('site_check', [
                'domain_id' => $site->id(), 'measured_at' => time(), 'http_status' => $status,
                'duration_ms' => (int) round((hrtime(true) - $start) / 1e6),
            ]);
            ++$count;
        }

        return $count;
    }

    public function history(int $days): array
    {
        $rows = $this->entities->getConnection()->fetchAllAssociative(<<<'SQL'
            SELECT d.uuid, s.measured_at, s.duration_ms, s.http_status, s.samples, s.successful
            FROM (
                SELECT domain_id, measured_at, duration_ms, http_status,
                       COUNT(*) OVER (PARTITION BY domain_id) AS samples,
                       SUM(CASE WHEN http_status BETWEEN 200 AND 399 THEN 1 ELSE 0 END)
                           OVER (PARTITION BY domain_id) AS successful,
                       ROW_NUMBER() OVER (PARTITION BY domain_id ORDER BY measured_at DESC, id DESC) AS position
                FROM site_check WHERE measured_at >= ?
            ) s
            JOIN domain d ON d.id = s.domain_id
            WHERE s.position = 1
            SQL, [time() - $days * 86400]);

        return array_column($rows, null, 'uuid');
    }
}
