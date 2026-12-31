<?php

declare(strict_types=1);

namespace App\Shared\Asset;

use Symfony\Component\Asset\VersionStrategy\VersionStrategyInterface;

/**
 * prod'da APP_VERSION, dev'de timestamp.
 */
class VersionStrategy implements VersionStrategyInterface
{
    private ?string $format = '';

    public function __construct($format = null)
    {
        $this->format = $format ?: '%s?v=%s';
    }

    public function getVersion(string $path): string
    {
        if (in_array($_ENV['APP_ENV'] ?? 'prod', ['dev', 'test'], true)) {
            return (string)time();
        }

        return (string)($_ENV['APP_VERSION'] ?? '1.1.1');
    }

    public function applyVersion(string $path): string
    {
        $version = $this->getVersion($path);

        if ($version === '') {
            return $path;
        }

        $versionized = sprintf($this->format, ltrim($path, '/'), $version);

        return $path && $path[0] === '/' ? '/' . $versionized : $versionized;
    }
}
