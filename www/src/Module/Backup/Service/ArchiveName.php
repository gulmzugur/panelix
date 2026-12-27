<?php

declare(strict_types=1);

namespace App\Module\Backup\Service;

use App\Module\Site\Entity\Domain;

final class ArchiveName
{
    private const SUFFIX = '(\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2})\.tar\.gz$';

    public static function prefix(Domain $site): string
    {
        $name = $site->getDomainName();
        if (!is_string($name) || !preg_match('/^[a-zA-Z0-9_.-]{1,128}$/D', $name)) {
            throw new \InvalidArgumentException('Geçersiz yedek alan adı.');
        }

        return $name.'_'.($site->account()?->uuid() ?? 'root').'_'.$site->uuid().'_';
    }

    public static function timestamp(string $file): string
    {
        return preg_match('/_'.self::SUFFIX.'/D', $file, $match) ? str_replace('_', ' ', $match[1]) : '';
    }

    public static function belongs(Domain $site, string $file): bool
    {
        return self::matches(self::prefix($site), $file);
    }

    /**
     * @param list<string> $files
     *
     * @return list<string>
     */
    public static function expired(Domain $site, array $files, int $keep, string $directory = ''): array
    {
        if ($keep <= 0) {
            return [];
        }

        $prefix = $directory.self::prefix($site);
        $matches = array_filter($files, static fn (string $file): bool => self::matches($prefix, $file));
        rsort($matches, SORT_STRING);

        return array_slice($matches, $keep);
    }

    private static function matches(string $prefix, string $file): bool
    {
        return str_starts_with($file, $prefix)
            && preg_match('/^'.self::SUFFIX.'/D', substr($file, strlen($prefix))) === 1;
    }
}
