<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Monitoring;

use App\Module\Monitoring\Service\LogPage;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class LogPageTest extends TestCase
{
    public function testLogFiltersPrecedePaginationAndExport(): void
    {
        $rows = [];
        for ($i = 0; $i < 41; ++$i) {
            $rows[] = ['raw' => 'Hata '.$i, 'code' => $i % 2 ? '404' : '500', 'direction' => 'Gelen', 'status' => 'Reddedildi'];
        }
        $request = Request::create('/', 'GET', ['level' => '5', 'q' => 'hata', 'page' => 2]);
        foreach ([50, 100, 200, 500] as $limit) {
            $view = LogPage::select(Request::create('/', 'GET', ['lines' => $limit]), array_fill(0, 501, $rows[0]));
            self::assertCount($limit, $view['rows']);
            self::assertSame((int) ceil(501 / $limit), $view['pages']);
        }
        $page = LogPage::select($request, $rows, 8);
        self::assertSame(21, $page['total']);
        self::assertSame(3, $page['pages']);
        self::assertCount(8, $page['rows']);
        self::assertSame('Hata 16', $page['rows'][0]['raw']);
        $request->query->set('export', '1');
        $file = LogPage::select($request, $rows);
        self::assertTrue($file->headers->has('Content-Disposition'));
        self::assertCount(21, explode("\n", $file->getContent()));
        self::assertStringContainsString('Hata 40', $file->getContent());
        $request = Request::create('/', 'GET', ['direction' => 'Gelen', 'status' => 'Reddedildi', 'page' => 999]);
        $page = LogPage::select($request, $rows, 10);
        self::assertSame(5, $page['page']);
        self::assertCount(1, $page['rows']);
        $request->query->set('direction', 'Giden');
        self::assertSame(0, LogPage::select($request, $rows, 10)['total']);
    }
}
