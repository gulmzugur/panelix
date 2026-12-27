<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\System;

use App\Shared\System\Command\CopyFileCommand;
use App\Shared\System\Command\WriteFileCommand;
use PHPUnit\Framework\TestCase;

final class FileCommandTest extends TestCase
{
    public function testCopyKeepsBothPathsAsSeparateArguments(): void
    {
        $source = "/home/site/owner's report.txt";
        $destination = '/home/site/archive & reports/final.txt';
        $copy = new CopyFileCommand();
        $copy->setSourceFile($source);
        $copy->setDestinationFile($destination);

        self::assertSame(
            '/usr/bin/sudo /bin/cp -a '.escapeshellarg($source).' '.escapeshellarg($destination),
            $copy->command()
        );
    }

    public function testWriteKeepsMultilineContentOutOfTheShellCommand(): void
    {
        $file = '/home/site/a file.txt';
        $content = "first line\nsecond line\n";
        $write = new WriteFileCommand();
        $write->setFile($file);
        $write->setContent($content);

        self::assertSame('/usr/bin/sudo /bin/tee '.escapeshellarg($file).' > /dev/null', $write->command());
        self::assertSame($content, $write->content());
    }
}
