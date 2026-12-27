<?php

declare(strict_types=1);

namespace App\Module\Monitoring\Service;

use App\Module\Monitoring\Entity\DomainBandwidth;
use App\Module\Site\Entity\Domain;
use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;
use Doctrine\ORM\EntityManagerInterface;

final class Bandwidth
{
    public function __construct(
        private readonly EntityManagerInterface $entities,
        private readonly CommandExecutor $executor,
    ) {
    }

    public function collect(): int
    {
        $sites = $this->entities->createQuery('SELECT d, a FROM '.Domain::class.' d JOIN d.account a')->getResult();
        $count = 0;
        foreach ($sites as $site) {
            if ($this->record($site)) {
                ++$count;
            }
        }

        return $count;
    }

    private function record(Domain $site): bool
    {
        $user = $site->user();
        if (!$user || 'root' === $user || !preg_match('/^[a-z_][a-z0-9_.-]*$/iD', $user)) {
            return false;
        }

        $today = new \DateTimeImmutable('today');
        $repository = $this->entities->getRepository(DomainBandwidth::class);
        $latest = $repository->findOneBy(['domain' => $site], ['day' => 'DESC']);
        $result = $this->read($site, $user, $today, $latest);
        if (null === $result) {
            return false;
        }

        foreach ([$today->modify('-1 day'), $today] as $day) {
            $bytes = $result['bytes'][$day->format('d/M/Y')] ?? 0;
            if ($day < $today && !$bytes) {
                continue;
            }
            $record = $latest?->day() == $day ? $latest : $repository->findOneBy(['domain' => $site, 'day' => $day]);
            if (null === $record) {
                $record = new DomainBandwidth();
                $record->setDomain($site);
                $record->setDay($day);
                $this->entities->persist($record);
            }
            $record->setTxBytes($record->tx() + $bytes);
            if ($day == $today) {
                $record->checkpoint($result['inode'], $result['offset']);
            }
        }
        $this->entities->flush();

        return true;
    }

    private function read(Domain $site, string $user, \DateTimeImmutable $today, ?DomainBandwidth $latest): ?array
    {
        // Günlüğü site kullanıcısıyla oku. Yarım kalan son satırı sonraki ölçüme bırak.
        $script = <<<'PHP'
            [, $path, $inode, $offset, $today, $yesterday] = $argv;
            $bytes = [$today => 0, $yesterday => 0];
            function openAccessLog(string $path) {
                return realpath($path) === $path && is_file($path) ? @fopen($path, 'rb') : false;
            }
            function scan($stream, int $offset, array &$bytes): int {
                $size = fstat($stream)['size'];
                if ($offset > $size) $offset = 0;
                if (fseek($stream, $offset) !== 0) exit(1);
                while ($offset < $size && false !== ($line = fgets($stream))) {
                    if (!str_ends_with($line, "\n")) break;
                    $offset = ftell($stream);
                    if (preg_match('~\[([^:]+):[^\]]+\] "[^"]*" \d{3} (\d+) ~', $line, $match) && isset($bytes[$match[1]])) {
                        $bytes[$match[1]] += (int) $match[2];
                    }
                }
                return $offset;
            }
            $file = openAccessLog($path);
            if (!$file) exit(1);
            $current = fstat($file)['ino'];
            if ($current !== (int) $inode) {
                if ($inode && ($old = openAccessLog($path.'.1')) && fstat($old)['ino'] === (int) $inode) {
                    scan($old, (int) $offset, $bytes);
                }
                $offset = 0;
            }
            $offset = scan($file, (int) $offset, $bytes);
            echo json_encode(['bytes' => $bytes, 'inode' => $current, 'offset' => $offset], JSON_THROW_ON_ERROR);
            PHP;

        $command = new Command();
        $command->setName('AccessLogBytes');
        $command->setCommand(sprintf(
            '/usr/bin/sudo -n -u %s /usr/bin/php -r %s -- %s %d %d %s %s',
            escapeshellarg($user),
            escapeshellarg($script),
            escapeshellarg($site->userHome().'/logs/nginx/access.log'),
            $latest?->inode() ?? 0,
            $latest?->offset() ?? 0,
            $today->format('d/M/Y'),
            $today->modify('-1 day')->format('d/M/Y'),
        ));

        try {
            $this->executor->execute($command, 30);

            return json_decode((string) $command->output(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\RuntimeException|\JsonException) {
            return null;
        }
    }
}
