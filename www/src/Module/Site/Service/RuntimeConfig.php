<?php

declare(strict_types=1);

namespace App\Module\Site\Service;

use App\Module\Site\Entity\Domain;
use App\Shared\System\Template;
use Symfony\Component\HttpFoundation\InputBag;

final class RuntimeConfig
{
    public static function proxy(string $url): string
    {
        $url = trim($url);
        if (strlen($url) > 255 || !preg_match('~^https?://[a-zA-Z0-9.-]+(?::[0-9]{1,5})?/?$~D', $url)
            || !filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_PORT) === 0) {
            throw new \InvalidArgumentException('Geçerli bir HTTP(S) sunucu adresi girin.');
        }

        return rtrim($url, '/');
    }

    public static function values(Domain $site, array $info): array
    {
        $type = $site->type();
        $start = (string) ($info['start'] ?? '');
        $port = $site->nodejsSettings()?->port() ?? $site->pythonSettings()?->port() ?? $site->goPort();
        preg_match('~\bnode\s+(?:--\S+\s+)*([\w./-]+)~', $start, $node);
        preg_match('~\b([\w.]+:\w+)\b~', $start, $python);

        return ['root' => $site->root(), 'port' => $port, 'proxy' => $site->proxy()] + $site->runtimeOptions() + match ($type) {
            'nodejs' => ['manager' => $info['manager'] ?? 'npm', 'entry' => $node[1] ?? '',
                'nodeEnv' => $info['nodeEnv'] ?? 'production', 'workers' => ($info['process'] ?? null)?->numProcs() ?? 1,
                'memory' => (int) ($info['memory'] ?? 0) ?: 512],
            'python' => ['venv' => $info['venv'] ?? '.venv', 'requirements' => $info['requirements'] ?? 'requirements.txt',
                'interface' => in_array($info['interface'] ?? '', ['uvicorn', 'hypercorn'], true) ? 'ASGI' : 'WSGI',
                'entry' => $python[1] ?? 'app:app', 'workers' => $info['workers'] ?? 1],
            'go' => ['binary' => $info['binary'] ?? 'panelix-app', 'package' => $info['package'] ?? '.', 'cgo' => $info['cgo'] ?? '0',
                'service' => 'panelix-go', 'restart' => ($info['process'] ?? null)?->autoRestart() === false ? 'no' : 'always'],
            'static' => ['index' => $info['index'] ?? 'index.html', 'expires' => $info['expires'] ?? 'max',
                'spa' => ($info['spa'] ?? false) ? '1' : '0'],
            'reverse-proxy' => ['healthPath' => '/', 'timeout' => $info['timeout'] ?? 900,
                'websocket' => ($info['websocket'] ?? true) ? '1' : '0', 'host' => ($info['host'] ?? '') === '$proxy_host' ? 'upstream' : 'original'],
            default => [],
        };
    }

    public static function parse(Domain $site, InputBag $input, array $versions): array
    {
        $get = static fn (string $key) => trim($input->getString($key));
        $choice = static function (string $key, array $choices) use ($get): string {
            $value = $get($key);
            if (!in_array($value, $choices, true)) {
                throw new \InvalidArgumentException('Lütfen listeden geçerli bir seçenek seçin.');
            }

            return $value;
        };
        $number = static function (string $key, int $min, int $max) use ($get): int {
            $value = $get($key);
            if (!ctype_digit($value) || (int) $value < $min || (int) $value > $max) {
                throw new \InvalidArgumentException("Değer $min ile $max arasında olmalıdır.");
            }

            return (int) $value;
        };
        $path = static function (string $key) use ($get): string {
            $value = $get($key);
            if (strlen($value) > 120 || !preg_match('~^[a-zA-Z0-9_.][a-zA-Z0-9_./-]*$~D', $value)
                || str_contains($value, '..') || str_contains($value, '//') || $value === '.') {
                throw new \InvalidArgumentException('Dosya ve dizinler için siteye göre bağıl yol girin.');
            }

            return $value;
        };

        $type = $site->type();
        $data = ['root' => in_array($get('root'), ['', '/'], true) ? '' : $path('root')];
        if ($type === 'static') {
            return $data + ['index' => $path('index'), 'spa' => $choice('spa', ['0', '1']),
                'expires' => $choice('expires', ['off', '1h', '1d', '30d', 'max'])];
        }
        if ($type === 'reverse-proxy') {
            $url = self::proxy($get('proxy'));
            if (!preg_match('~^/[a-zA-Z0-9_./-]{0,180}$~D', $get('healthPath')) || str_contains($get('healthPath'), '..')) {
                throw new \InvalidArgumentException('Hedef için HTTP(S) sunucu adresi, sağlık kontrolü için / ile başlayan yol girin.');
            }

            return $data + ['proxy' => $url, 'healthPath' => $get('healthPath'), 'timeout' => $number('timeout', 1, 3600),
                'websocket' => $choice('websocket', ['0', '1']), 'host' => $choice('host', ['original', 'upstream'])];
        }
        $data['port'] = $type === 'go' ? $number('port', 20000, 29999) : $number('port', 1024, 65535);
        if ($type === 'go') {
            if (!preg_match('/^panelix-[A-Za-z0-9_-]{1,48}$/D', $get('service')) || !preg_match('/^[\w][\w.-]{0,70}$/D', $get('binary'))) {
                throw new \InvalidArgumentException('Servis adı panelix- ile başlamalı ve binary tek dosya adı olmalıdır.');
            }

            if ($input->has('version')) {
                $data['version'] = $choice('version', $versions);
            }
            return $data + ['service' => $get('service'), 'binary' => $get('binary'),
                'package' => $get('package') === '.' ? '.' : $path('package'), 'cgo' => $choice('cgo', ['0', '1']),
                'restart' => $choice('restart', ['always', 'on-failure', 'no'])];
        }
        $data['version'] = $choice('version', $versions);
        $data['workers'] = $number('workers', 1, 32);
        if ($type === 'nodejs') {
            if ($get('entry') === '' && $data['workers'] > 1) {
                throw new \InvalidArgumentException('Birden çok örnek için giriş dosyası girin.');
            }

            return $data + ['manager' => $choice('manager', ['npm', 'pnpm', 'yarn', 'bun']),
                'entry' => $get('entry') === '' ? '' : $path('entry'), 'memory' => $number('memory', 32, 65536),
                'nodeEnv' => $choice('nodeEnv', ['production', 'staging', 'development', 'test'])];
        }
        if ($type !== 'python' || !preg_match('/^[a-zA-Z_][\w.]*:\w+$/D', $get('entry')) || strlen($get('entry')) > 64) {
            throw new \InvalidArgumentException('Python giriş noktası modül:uygulama biçiminde olmalıdır.');
        }

        return $data + ['venv' => $path('venv'), 'requirements' => $path('requirements'), 'entry' => $get('entry'),
            'interface' => $choice('interface', ['WSGI', 'ASGI'])];
    }

    public static function apply(Domain $site, array $data): void
    {
        $type = $site->type();
        $site->setRootDirectory($data['root']);
        if ($type === 'reverse-proxy') {
            $site->setReverseProxyUrl($data['proxy']);
        } elseif ($type === 'go') {
            $site->setGoPort($data['port']);
        } elseif ($type === 'nodejs' || $type === 'python') {
            $command = self::command($type, $data);
            if (strlen($command) > 255) {
                throw new \InvalidArgumentException('Uygulama komutu çok uzun. Daha kısa bir yol girin.');
            }
            if ($type === 'nodejs') {
                $settings = $site->nodejsSettings();
                $settings->setNodejsVersion($data['version']);
                $settings->setNpmStartCommand($command);
            } else {
                $settings = $site->pythonSettings();
                $settings->setPythonVersion($data['version']);
                $settings->setStartCommand($command);
            }
            $settings->setPort($data['port']);
        }
        $site->setRuntimeOptions($data);
    }

    public static function command(string $type, array $data): string
    {
        if (!in_array($type, ['nodejs', 'python', 'go'], true)) {
            throw new \InvalidArgumentException('Unsupported runtime.');
        }
        $prefix = '/usr/bin/env '.trim(Template::render($type.'/environment', $data)).' ';
        if ($type === 'go') {
            return $prefix.'./'.$data['binary'];
        }
        if ($type === 'python') {
            $server = $data['interface'] === 'ASGI' ? 'uvicorn' : 'gunicorn';

            return $prefix.'./'.$data['venv'].'/bin/'.trim(Template::render('python/'.$server, $data));
        }
        $run = $data['entry'] !== '' ? '/usr/bin/node ./'.$data['entry'] : $data['manager'].' start';
        if ($data['workers'] > 1) {
            $run = '/usr/bin/node /opt/panelix/scripts/node/cluster.cjs '.$data['workers'].' ./'.$data['entry'];
        }

        $bin = '/opt/panelix/runtimes/node-'.($data['version'] ?? '').'/bin';
        if (is_executable($bin.'/node')) {
            $prefix .= 'PATH='.$bin.':/usr/local/bin:/usr/bin:/bin ';
            $run = str_replace('/usr/bin/node', $bin.'/node', $run);
        }

        return $prefix.$run;
    }
}
