<?php

namespace App\Tests\Unit\Module\Monitoring;

use App\Module\Monitoring\Service\LogReader;
use PHPUnit\Framework\TestCase;

class LogReaderFilterTest extends TestCase
{
    private LogReader $logReader;

    protected function setUp(): void
    {
        $this->logReader = new LogReader();
    }

    private function sampleLog(): string
    {
        return implode("\n", [
            '10.0.0.1 - - [09/Oct/2026:10:00:01 +0000] "GET / HTTP/1.1" 200 512 "-" "Mozilla/5.0"',
            '10.0.0.2 - - [09/Oct/2026:10:00:02 +0000] "GET /login HTTP/1.1" 401 128 "-" "curl/8.0"',
            '10.0.0.1 - - [09/Oct/2026:10:00:03 +0000] "POST /api HTTP/1.1" 500 64 "-" "Mozilla/5.0"',
            '10.0.0.3 - - [09/Oct/2026:10:00:04 +0000] "GET /health HTTP/1.1" 200 8 "-" "kube-probe/1.2"',
        ]);
    }

    public function testFilterWithoutCriteriaReturnsAll(): void
    {
        $this->assertCount(4, $this->logReader->filterLines($this->sampleLog()));
    }

    public function testFilterByStatusCode(): void
    {
        $result = $this->logReader->filterLines($this->sampleLog(), '', '500', '');

        $this->assertCount(1, $result);
        $this->assertStringContainsString('POST /api', $result[0]);
    }

    public function testFilterByIp(): void
    {
        $result = $this->logReader->filterLines($this->sampleLog(), '', '', '10.0.0.1');

        $this->assertCount(2, $result);
    }

    public function testFilterBySearch(): void
    {
        $result = $this->logReader->filterLines($this->sampleLog(), 'login');

        $this->assertCount(1, $result);
        $this->assertStringContainsString('/login', $result[0]);
    }

    public function testFilterCombination(): void
    {
        // 10.0.0.1 + 200 → yalnızca ilk satır
        $result = $this->logReader->filterLines($this->sampleLog(), '', '200', '10.0.0.1');

        $this->assertCount(1, $result);
        $this->assertStringContainsString('GET / ', $result[0]);
    }
}
