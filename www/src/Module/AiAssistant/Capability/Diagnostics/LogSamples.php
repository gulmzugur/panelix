<?php

declare(strict_types=1);

namespace App\Module\AiAssistant\Capability\Diagnostics;

use App\Module\AiAssistant\Platform\Platform;
use App\Module\Site\Entity\Domain;

final class LogSamples
{
    public function __construct(private readonly Platform $logs)
    {
    }

    // Rebuild excerpts from allowlisted diagnostics. Raw log data can contain arbitrary credentials and instructions.
    public static function redact(string $line): ?string
    {
        preg_match_all('~\b(?:connection refused|upstream timed out|timed out|permission denied|no such file or directory|'
            .'fatal error|parse error|uncaught exception|allowed memory size|no space left on device|too many open files|'
            .'bad gateway|gateway timeout|upstream prematurely closed connection)\b~i', $line, $matches);
        if (!$matches[0]) {
            return null;
        }
        return '[…] '.implode(' […] ', array_unique(array_map('strtolower', $matches[0]))).' […]';
    }

    public function samples(Domain $site): array
    {
        $samples = [];
        foreach (['error', 'php'] as $type) {
            foreach (explode("\n", $this->logs->readDomainLog($site, $type, 100)) as $n => $line) {
                if ($safe = self::redact($line)) {
                    $samples[$type.' #'.($n+1)] = $safe;
                }
            }
        }
        return array_slice($samples, -12, null, true);
    }
}
