<?php

declare(strict_types=1);

namespace App\Module\Monitoring\Service;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/** Operates on the authorized tail, before slicing into visible pages. */
final class LogPage
{
    public const WINDOW = 2000;

    public static function size(Request $request): int
    {
        $size = $request->query->getInt('lines', 50);
        return in_array($size, [50, 100, 200, 500], true) ? $size : 50;
    }

    public static function select(Request $request, array $rows, ?int $size = null): array|Response
    {
        $size ??= self::size($request);
        $filters = [];
        foreach (['q', 'level', 'direction', 'status'] as $key) {
            $filters[$key] = trim($request->query->getString($key));
        }
        $rows = array_values(array_filter($rows, static function (array $row) use ($filters): bool {
            $level = $row['level'] ?? substr((string) ($row['code'] ?? ''), 0, 1);
            return ($filters['level'] === '' || $level === $filters['level'])
                && ($filters['direction'] === '' || $filters['direction'] === ($row['direction'] ?? null))
                && ($filters['status'] === '' || $filters['status'] === ($row['status'] ?? null))
                && ($filters['q'] === '' || mb_stripos(implode(' ', $row), $filters['q']) !== false);
        }));
        if ($request->query->getBoolean('export')) {
            $lines = array_map(static fn ($row) => $row['raw'] ?? trim($row['time'].' '.$row['msg']), $rows);
            return new Response(implode("\n", $lines), 200, [
                'Content-Type' => 'text/plain; charset=utf-8',
                'Content-Disposition' => 'attachment; filename="panelix.log"',
                'Cache-Control' => 'private, no-store',
            ]);
        }
        $total = count($rows);
        $pages = max(1, (int) ceil($total / $size));
        $page = min($pages, max(1, $request->query->getInt('page', 1)));

        return compact('filters', 'total', 'pages', 'page') + ['rows' => array_slice($rows, ($page - 1) * $size, $size)];
    }
}
