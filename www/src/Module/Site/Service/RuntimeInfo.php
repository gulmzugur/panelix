<?php

declare(strict_types=1);

namespace App\Module\Site\Service;

use App\Module\Site\Entity\Domain;

/** Project configured settings into the runtime form, without executing project code. */
final class RuntimeInfo
{
    public static function fields(Domain $site, ?string $vhost): array
    {
        $settings = $site->deploySettings();
        $build = trim((string) $settings?->buildCommand());
        $process = null;
        $start = $site->nodejsSettings()?->npmStartCommand() ?: $site->pythonSettings()?->startCommand();
        foreach ($site->supervisorProcesses() as $candidate) {
            if (($site->type() === Domain::TYPE_GO && $candidate->name() === ($site->runtimeOptions()['service'] ?? 'panelix-go'))
                || ($start && $start === $candidate->command())) {
                $process = $candidate;
                break;
            }
        }
        $start = $process?->command() ?: $start;
        $env = (string) $settings?->envVars();
        $result = ['process' => $process, 'build' => $build ?: null, 'start' => $start];
        if ($site->type() === Domain::TYPE_GO) {
            if ($settings && !$build) {
                $build = '/usr/bin/go build -o panelix-app .';
                $result['build'] = $build;
            }
            if (preg_match('~\bgo\s+build\s+-o\s+([\w./-]+)\s+([\w./-]+)(?:\s|$)~', $build, $m)) {
                $result['binary'] = $m[1];
                $result['package'] = $m[2];
            }
            if (preg_match('/(?:^|\s)CGO_ENABLED=([01])(?:\s|$)/', $build."\n".$env, $m)) {
                $result['cgo'] = $m[1];
            }
        }
        if ($site->type() === Domain::TYPE_NODEJS) {
            if (preg_match('/\b(npm|pnpm|yarn|bun)\b/', $build.' '.$start, $m)) {
                $result['manager'] = $m[1];
            }
            if (preg_match('/(?:^|\s)NODE_ENV=(production|development|test|staging)(?:\s|$)/', $env, $m)) {
                $result['nodeEnv'] = $m[1];
            }
            if (preg_match('/--max[-_]old[-_]space[-_]size[= ](\d+)/', $start."\n".$env, $m)) {
                $result['memory'] = $m[1].' MB';
            }
        }
        if ($site->type() === Domain::TYPE_PYTHON) {
            if (preg_match('/\b(gunicorn|uwsgi|uvicorn|hypercorn)\b/i', (string) $start, $m)) {
                $result['interface'] = $m[1];
            }
            if (preg_match('~(?:^|\s)([\w./-]+)/bin/(?:python[\d.]*|gunicorn|uvicorn)\b~', (string) $start, $m)) {
                $result['venv'] = $m[1];
            }
            if (preg_match('~(?:^|\s)(?:-r|--requirement)(?:\s+|=)([\w./-]+)~', $build, $m)) {
                $result['requirements'] = $m[1];
            }
            if (preg_match('/(?:^|\s)(?:-w|--workers)(?:\s+|=)(\d+)/', (string) $start, $m)) {
                $result['workers'] = $m[1];
            }
        }
        if (!$vhost) {
            return $result;
        }

        // Never pass the full configuration or arbitrary request headers to the template.
        $conf = preg_replace('/#[^\r\n]*/', '', $vhost);
        if ($site->type() === Domain::TYPE_STATIC) {
            if (preg_match('~\bindex\s+([\w./-]+)~', $conf, $m)) {
                $result['index'] = $m[1];
            }
            $result['spa'] = preg_match('~\btry_files\s+[^;]*/index\.html(?:\?\$args)?\s*;~', $conf) === 1;
            if (preg_match('/\bexpires\s+(max|off|epoch|\d+[smhdwMy]?)\s*;/', $conf, $m)) {
                $result['expires'] = $m[1];
            }
        }
        if ($site->type() === Domain::TYPE_REVERSE_PROXY) {
            if (preg_match('/\bproxy_read_timeout\s+(\d+)([smhd]?)\s*;/', $conf, $m)) {
                $result['timeout'] = (int) $m[1] * (['m' => 60, 'h' => 3600, 'd' => 86400][$m[2]] ?? 1);
            }
            if (preg_match('/\bproxy_set_header\s+Host\s+([a-zA-Z0-9._$:-]+)\s*;/i', $conf, $m)) {
                $result['host'] = $m[1];
            }
            $result['websocket'] = preg_match('/\bproxy_set_header\s+Upgrade\s+\$http_upgrade\s*;/i', $conf)
                && preg_match('/\bproxy_set_header\s+Connection\s+"?(?:upgrade|\$connection_upgrade)"?\s*;/i', $conf);
        }

        return $result;
    }
}
