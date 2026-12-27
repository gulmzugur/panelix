<?php

declare(strict_types=1);

namespace App\Module\Panel\Service;

use App\Module\Panel\Entity\Config;
use Doctrine\ORM\EntityManagerInterface;

final class Settings
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function get(string $key): ?string
    {
        return $this->values([$key])[$key] ?? null;
    }

    /** @return array<string, ?string> */
    public function values(array $keys): array
    {
        $values = [];
        foreach ($this->rows($keys) as $key => $row) {
            $values[$key] = $row->configValue();
        }

        return $values;
    }

    /** @param array<string, ?string> $changes A null value removes the setting. */
    public function save(#[\SensitiveParameter] array $changes): void
    {
        if (isset($changes['release_channel']) && !in_array($changes['release_channel'], ['stable', 'beta'], true)) {
            throw new \InvalidArgumentException('Sürüm kanalı stable veya beta olmalıdır.');
        }

        $rows = $this->rows(array_keys($changes));
        foreach ($changes as $key => $value) {
            $row = $rows[$key] ?? null;
            if ($value === null) {
                if ($row !== null) {
                    $this->em->remove($row);
                }

                continue;
            }

            if ($row === null) {
                $row = new Config();
                $row->setConfigKey((string) $key);
                $this->em->persist($row);
            }
            $row->setConfigValue($value);
        }

        $this->em->flush();
    }

    /** @return array<string, Config> */
    private function rows(array $keys): array
    {
        foreach ($keys as $key) {
            if (trim((string) $key) === '' || mb_strlen((string) $key) > 128) {
                throw new \InvalidArgumentException('Ayar anahtarı 1 ile 128 karakter arasında olmalıdır.');
            }
        }

        $rows = [];
        foreach ($this->em->getRepository(Config::class)->findBy(['configKey' => $keys]) as $row) {
            $rows[$row->configKey()] = $row;
        }

        return $rows;
    }
}
