<?php

declare(strict_types=1);

namespace App\Module\Monitoring\Service;

/**
 * Nginx erişim günlüklerinden durum kodlarını ve yanıt sürelerini çıkarır. Combined format + varsa sondaki $request_time
 * (vhost "main" formatı) ayrıştırılır; satırlar bozuksa atlanır.
 */
class AccessLogAnalyzer
{
    /** Son 24 saat için saatlik istek sayısı ve ortalama yanıt süresi. */
    public function hourly(string $content): array
    {
        $hour = intdiv(time(), 3600) * 3600;
        $buckets = [];
        for ($i = 23; $i >= 0; --$i) {
            $stamp = $hour - 3600 * $i;
            $buckets[$stamp] = ['label' => date('H', $stamp), 'count' => 0, 'times' => []];
        }
        $previous = $errors = 0;
        $oldest = null;
        foreach (preg_split('/\r?\n/', trim($content)) as $line) {
            if (!preg_match('/\[([^\]]+)\] "[^"]*" \d{3} (?:\d+|-)(?: "[^"]*" "[^"]*")?(?: (?:rt=)?(\d+(?:\.\d+)?))?/', $line, $m)) {
                continue;
            }
            $date = \DateTimeImmutable::createFromFormat('d/M/Y:H:i:s O', $m[1]);
            if (!$date) {
                continue;
            }
            $stamp = intdiv($date->getTimestamp(), 3600) * 3600;
            $oldest = min($oldest ?? $stamp, $stamp);
            if (isset($buckets[$stamp])) {
                ++$buckets[$stamp]['count'];
                if (preg_match('/" [45]\d{2} /', $line)) {
                    ++$errors;
                }
                if (isset($m[2])) {
                    $buckets[$stamp]['times'][] = (float)$m[2] * 1000;
                }
            } elseif ($stamp >= $hour - 47 * 3600 && $stamp < $hour - 23 * 3600) {
                ++$previous;
            }
        }
        $total = array_sum(array_column($buckets, 'count'));
        $times = array_merge(...array_values(array_column($buckets, 'times')));
        sort($times);
        return [
            'labels' => array_column($buckets, 'label'),
            'requests' => array_map(static fn ($n) => $n / 1000, array_column($buckets, 'count')),
            'response' => array_map(static fn ($t) => $t ? round(array_sum($t) / count($t) / 10, 2) : null, array_column($buckets, 'times')),
            'total' => $oldest === null ? null : $total,
            'errors' => $errors,
            'previous' => $oldest !== null && $oldest <= $hour - 47 * 3600 ? $previous : null,
            'change' => $previous && $oldest <= $hour - 47 * 3600 ? round(100 * ($total - $previous) / $previous, 1) : null,
            'average' => $times ? round(array_sum($times) / count($times)) : null,
            'p95' => $times ? round($times[(int)floor(0.95 * (count($times) - 1))]) : null,
        ];
    }

    /**
     * Access log içeriğini analiz eder.
     *
     * @return array{
     *   total:int,
     *   statusClasses:array{2xx:int,3xx:int,4xx:int,5xx:int,other:int},
     *   statusTop:array<int,int>,
     *   avgResponseMs:?float,
     *   p95ResponseMs:?float,
     *   topPaths:list<array{path:string,count:int}>
     * }
     */
    public function analyze(string $content): array
    {
        $statusClasses = ['2xx' => 0, '3xx' => 0, '4xx' => 0, '5xx' => 0, 'other' => 0];
        $statusTop = [];
        $paths = [];
        $times = [];

        foreach (preg_split('/\r?\n/', rtrim($content)) as $line) {
            $entry = $this->parse($line);
            if ($entry === null) {
                continue;
            }

            $status = $entry['status'];
            $class = ((string)floor($status / 100)) . 'xx';

            if (isset($statusClasses[$class])) {
                ++$statusClasses[$class];
            } else {
                ++$statusClasses['other'];
            }

            $statusTop[$status] = ($statusTop[$status] ?? 0) + 1;

            $key = $entry['path'];
            $paths[$key] = ($paths[$key] ?? 0) + 1;

            if ($entry['time'] !== null) {
                $times[] = $entry['time'];
            }
        }

        arsort($statusTop);
        arsort($paths);

        $topPaths = [];

        foreach (array_slice($paths, 0, 5, true) as $path => $count) {
            $topPaths[] = ['path' => $path, 'count' => $count];
        }

        sort($times);

        return [
            'total' => array_sum($statusClasses),
            'statusClasses' => $statusClasses,
            'statusTop' => array_slice($statusTop, 0, 6, true),
            'avgResponseMs' => $times !== [] ? round(array_sum($times) / count($times), 1) : null,
            'p95ResponseMs' => $times !== [] ? round($times[(int)floor(0.95 * (count($times) - 1))], 1) : null,
            'topPaths' => $topPaths,
        ];
    }

    /** @return list<string> */
    public function lines(string $content): array
    {
        $lines = [];
        foreach (array_reverse(preg_split('/\r?\n/', rtrim($content))) as $line) {
            $entry = $this->parse($line);
            if ($entry === null) {
                continue;
            }

            $lines[] = sprintf('[%s] %s %s %d', $entry['date'], $entry['method'], $entry['path'], $entry['status']);
            if (count($lines) === 200) {
                break;
            }
        }

        return $lines;
    }

    /** @return array{date: string, method: string, path: string, status: int, time: ?float}|null */
    private function parse(string $line): ?array
    {
        if (!preg_match(
            '/^\S+\s+\S+\s+\S+\s+\[([^\]]+)\]\s+"([^"]*)"\s+(\d{3})\s+(?:\d+|-)(?:\s+"[^"]*"\s+"[^"]*")?(?:\s+(?:rt=)?(\d+(?:\.\d+)?))?/',
            $line,
            $match,
        )) {
            return null;
        }

        $method = '-';
        $path = '/';
        if (preg_match('/^([A-Z]+)\s+(\S+)/', $match[2], $request)) {
            $method = $request[1];
            $target = parse_url($request[2], PHP_URL_PATH);
            if (is_string($target) && str_starts_with($target, '/')) {
                $path = preg_replace('~^/(reset|autologin)/.*~i', '/$1/…', $target);
            }
        }

        return [
            'date' => $match[1],
            'method' => $method,
            'path' => mb_substr($path, 0, 120),
            'status' => (int) $match[3],
            'time' => isset($match[4]) ? (float) $match[4] * 1000 : null,
        ];
    }
}
