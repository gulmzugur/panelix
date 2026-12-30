<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\WebServer;

use App\Module\WebServer\Nginx\HtaccessConverter;
use PHPUnit\Framework\TestCase;

final class HtaccessConverterTest extends TestCase
{
    public function testFrontController(): void
    {
        $config = (new HtaccessConverter())->convert(<<<'RULES'
            RewriteEngine On
            RewriteCond %{REQUEST_FILENAME} !-f
            RewriteCond %{REQUEST_FILENAME} !-d
            RewriteRule ^(.*)$ index.php [QSA,L]
            RULES);
        self::assertStringContainsString('if (!-f $request_filename)', $config);
        self::assertStringContainsString('if (!-d $request_filename)', $config);
        self::assertStringContainsString('if ($htaccess_cond = "11")', $config);
        self::assertStringContainsString('rewrite "^/(.*)$" "/index.php" last;', $config);
    }

    public function testRedirectsAndAccess(): void
    {
        $converter = new HtaccessConverter();
        self::assertSame('rewrite "^/old" "/new" redirect;', $converter->convert('Redirect 302 /old /new'));
        self::assertSame('rewrite "^/old/(.*)$" "/new/$1" permanent;', $converter->convert('RewriteRule ^old/(.*)$ /new/$1 [L,R=301]'));
        self::assertSame('deny all;', $converter->convert('Require all denied'));
        self::assertSame('', $converter->convert("RewriteEngine Off\nRewriteRule ^old /new [L]"));
        $file = $converter->convert("<Files secret.txt>\nRequire all denied\n</Files>");
        self::assertSame(1, substr_count($file, 'deny all;'));
        self::assertStringNotContainsString('allow all;', $file);
    }

    public function testCanonicalHostAndProtectedPaths(): void
    {
        $config = (new HtaccessConverter())->convert(<<<'RULES'
            RewriteCond %{HTTPS} !=on [OR]
            RewriteCond %{HTTP_HOST} !^www\.example\.com$ [NC]
            RewriteRule ^ https://www.example.com%{REQUEST_URI} [R=301,L]
            RewriteCond %{REQUEST_FILENAME} !-d
            RewriteCond %{REQUEST_FILENAME} !-f
            RewriteRule ^(.*)$ index.php?uri=$1 [L,QSA]
            RedirectMatch 403 ^/contents(/|$)
            <FilesMatch "^(config|env)\.php$">
                Require all denied
            </FilesMatch>
            Header always set X-Frame-Options "SAMEORIGIN"
            RULES);
        self::assertStringContainsString('if ($https != on)', $config);
        self::assertSame(2, substr_count($config, 'set $htaccess_any 1;'));
        self::assertStringContainsString('return 301 https://www.example.com$request_uri;', $config);
        self::assertStringContainsString('if ($htaccess_cond = "11")', $config);
        self::assertStringContainsString('add_header X-Frame-Options "SAMEORIGIN" always;', $config);
        self::assertSame(2, substr_count(explode('rewrite ', $config)[0], 'return 403;'));
    }

    public function testIncompleteOrFailsClosed(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new HtaccessConverter())->convert("RewriteCond %{HTTPS} !=on [OR]\nRewriteRule ^ /x [L]");
    }
}
