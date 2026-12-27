<?php

declare(strict_types=1);

namespace App\Module\WebServer\Nginx;

/**
 * .htaccess → nginx kural çevirisi.
 *
 * Desteklenen .htaccess kurallarını Nginx için dönüştürür.
 * Apache mod_rewrite / mod_authz / mod_mime direktiflerinin nginx karşılıkları
 * satır bazlı çevrilir; desteklenmeyen satırlar yorum olarak korunur (sessiz
 * kayıp olmasın) ve admin'e görünür.
 */
class HtaccessConverter
{
    /**
     * .htaccess kurallarını nginx konfig bloğuna çevirir.
     *
     * Desteklenen direktifler:
     *   RewriteEngine, RewriteRule (+RewriteCond), Redirect/RedirectMatch,
     *   deny from / allow from, Require ip|all|valid-user,
     *   ErrorDocument, DirectoryIndex, Options (Indexes/-Indexes),
     *   AddType, php_value/php_flag (PHP_VALUE env'e çevrilir)
     *
     * @return string nginx server/location seviyesinde kullanılabilir kurallar
     */
    public function convert(string $htaccessContent): string
    {
        $lines = preg_split('/\r?\n/', $htaccessContent);
        $nginx = [];
        $phpValues = [];
        $skipNextIf = null;
        $inCondChain = false;
        $pendingConditions = [];
        $converted = 0;

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            if ($skipNextIf !== null) {
                if ($skipNextIf === '<IfModule' && stripos($line, '</IfModule') === 0) {
                    $skipNextIf = null;
                    continue;
                }

                if (stripos($line, '</IfModule') === 0) {
                    $skipNextIf = null;
                }

                // IfModule bloğu içindeki satırlar normal akışta çevrilmeye devam eder
            }

            if (preg_match('/^<IfModule\s+mod_(\w+)\.c>/i', $line, $m)) {
                $nginx[] = sprintf('# <IfModule mod_%s.c> — modül kontrolü nginx için gereksiz, içerik çevrildi', $m[1]);
                $skipNextIf = '<IfModule';

                continue;
            }

            if (preg_match('/^<\/IfModule>/i', $line)) {
                $skipNextIf = null;

                continue;
            }

            if (preg_match('/^<Files(Match)?\s+"?([^">]+)"?>/i', $line, $m)) {
                $pattern = $m[2];
                $nginx[] = $m[1] ? sprintf('location ~ %s { deny all; }', $this->quotePattern($pattern))
                                 : sprintf('location = /%s { deny all; }', $pattern);
                $skipNextIf = '<Files';

                continue;
            }

            if (preg_match('/^<\/Files(Match)?>/i', $line)) {
                $skipNextIf = null;

                continue;
            }

            // RewriteEngine on — nginx'te rewrite daima aktiftir
            if (preg_match('/^RewriteEngine\s+(on|off)/i', $line)) {
                continue;
            }

            // RewriteCond %{...} pattern — bir sonraki RewriteRule'ın ön koşulu
            if (preg_match('/^RewriteCond\s+(\S+)\s+(\S+)(?:\s+\[(.+)\])?/i', $line, $m)) {
                $pendingConditions[] = $this->convertRewriteCond($m[1], $m[2], $m[3] ?? '');
                $inCondChain = true;

                continue;
            }

            // RewriteRule pattern target [flags]
            if (preg_match('/^RewriteRule\s+(\S+)\s+(\S+)(?:\s+\[(.+)\])?/i', $line, $m)) {
                $nginx[] = $this->convertRewriteRule($m[1], $m[2], $m[3] ?? '', $pendingConditions);
                $pendingConditions = [];
                $inCondChain = false;
                $converted++;

                continue;
            }

            // Redirect [301|302|permanent] /path URL
            if (preg_match('/^Redirect(?:Match)?\s+(?:(\d+|permanent|temp|gone)\s+)?(\S+)\s+(\S+)/i', $line, $m)) {
                $status = strtolower($m[1] ?? '') === 'permanent' || ($m[1] ?? '') === '301' ? '301' : '302';
                $nginx[] = sprintf('rewrite ^%s %s permanent;', $this->quotePattern($m[2]), $m[3]);
                $converted++;

                continue;
            }

            // deny from / allow from
            if (preg_match('/^(deny|allow)\s+from\s+(.*)$/i', $line, $m)) {
                $directive = strtolower($m[1]) === 'deny' ? 'deny' : 'allow';
                $targets = preg_split('/\s+/', trim($m[2]));

                foreach ($targets as $target) {
                    if (strtolower($target) === 'all') {
                        $nginx[] = sprintf('%s all;', $directive);
                    } elseif (filter_var($target, FILTER_VALIDATE_IP) || str_contains($target, '/')) {
                        $nginx[] = sprintf('%s %s;', $directive, $target);
                    }
                }

                $converted++;

                continue;
            }

            // Require ip / Require all granted|denied / Require valid-user
            if (preg_match('/^Require\s+(?:ip\s+)?(.*)$/i', $line, $m)) {
                $targets = preg_split('/\s+/', trim($m[1]));

                foreach ($targets as $target) {
                    $target = strtolower($target);

                    if ($target === 'all' || $target === 'granted') {
                        $nginx[] = 'allow all;';
                    } elseif ($target === 'denied') {
                        $nginx[] = 'deny all;';
                    } elseif ($target === 'valid-user' || $target === 'user') {
                        $nginx[] = 'satisfy any;';
                        $nginx[] = 'auth_basic "Restricted";';
                    } elseif (filter_var($target, FILTER_VALIDATE_IP) || str_contains($target, '/')) {
                        $nginx[] = sprintf('allow %s;', $target);
                    }
                }

                $converted++;

                continue;
            }

            // ErrorDocument 404 /not-found.html
            if (preg_match('/^ErrorDocument\s+(\d{3})\s+(\S+)/i', $line, $m)) {
                $nginx[] = sprintf('error_page %s %s;', $m[1], $m[2]);
                $converted++;

                continue;
            }

            // DirectoryIndex index.php index.html
            if (preg_match('/^DirectoryIndex\s+(.*)$/i', $line, $m)) {
                $nginx[] = sprintf('index %s;', trim($m[1]));
                $converted++;

                continue;
            }

            // Options -Indexes / Options +FollowSymLinks
            if (preg_match('/^Options\s+(.*)$/i', $line, $m)) {
                if (stripos($m[1], '-Indexes') !== false) {
                    $nginx[] = 'autoindex off;';
                } elseif (stripos($m[1], '+Indexes') !== false) {
                    $nginx[] = 'autoindex on;';
                }

                continue;
            }

            // AddType application/x-httpd-php .php vb.
            if (preg_match('/^AddType\s+(\S+)\s+(.*)$/i', $line, $m)) {
                $extensions = preg_split('/\s+/', trim($m[2]));
                $extList = implode('|', array_map(function ($ext) {
                    return ltrim($ext, '.');
                }, $extensions));
                $nginx[] = sprintf('location ~* \.(%s)$ { default_type %s; }', preg_quote($extList, '/'), $m[1]);
                $converted++;

                continue;
            }

            // php_value / php_flag → PHP_VALUE (FPM fastcgi_param)
            if (preg_match('/^php_(value|flag|admin_value|admin_flag)\s+(\S+)\s+(.*)$/i', $line, $m)) {
                $value = strtolower($m[1]) === 'flag' ? ((bool)strcasecmp($m[3], 'on')) ? '1' : '0' : trim($m[3], '\'"');
                $phpValues[] = sprintf('%s=%s', $m[2], $value);
                $converted++;

                continue;
            }

            // SetEnv — desteklenmiyor
            if (preg_match('/^SetEnv\s+/i', $line)) {
                continue;
            }

            $nginx[] = sprintf('# [.htaccess → nginx] çevrilemedi: %s', $line);
        }

        if (!empty($phpValues)) {
            $nginx[] = sprintf('fastcgi_param PHP_VALUE "%s";', implode(' ', $phpValues));
        }

        return implode("\n", $nginx);
    }

    /**
     * RewriteCond satırını nginx "if" ifadesine çevirir.
     */
    private function convertRewriteCond(string $testVar, string $pattern, string $flags): string
    {
        $testVar = $this->mapRewriteVariable($testVar);
        $isNegated = str_starts_with($pattern, '!');
        $patternBody = $isNegated ? substr($pattern, 1) : $pattern;
        $nginxPattern = $this->quotePattern($patternBody);

        // -f (dosya varsa) testi
        if ($patternBody === '-f' || $patternBody === '-d') {
            $test = $patternBody === '-f' ? '-f' : '-d';

            return sprintf('if (%s %s) { set %s 1; }', $test, $testVar, $this->condVarName());
        }

        if ($isNegated) {
            return sprintf('if ($%s !~* "%s") { set %s 1; }', $testVar, $nginxPattern, $this->condVarName());
        }

        $caseFlag = stripos($flags, 'NC') !== false ? '~*' : '~';

        return sprintf('if ($%s %s "%s") { set %s 1; }', $testVar, $caseFlag, $nginxPattern, $this->condVarName());
    }

    /**
     * RewriteRule (+ön koşul if'leri) satırını nginx rewrite/if bloğuna çevirir.
     */
    private function convertRewriteRule(string $pattern, string $target, string $flags, array $conditions): string
    {
        $isNegated = str_starts_with($pattern, '!');
        $nginxPattern = $this->quotePattern($isNegated ? substr($pattern, 1) : $pattern);
        $flagsLower = strtolower($flags);
        $isLast = str_contains($flagsLower, 'l');
        $isPermanent = str_contains($flagsLower, 'r=301') || str_contains($flagsLower, 'r=permanent');

        if ($target === '-') {
            // hedef yok: sadece ön koşul engeli
            return implode("\n", $conditions) ?: '# RewriteRule: hedef yok, atlandı';
        }

        if ($isPermanent) {
            return sprintf('rewrite ^%s %s permanent;', $nginxPattern, $target);
        }

        $rewrite = sprintf('rewrite ^%s %s%s;', $nginxPattern, $target, $isLast ? ' last' : ' break');

        if (empty($conditions)) {
            return $rewrite;
        }

        // Ön koşullar tek if bloğunda birleştirilir (nginx if-and yok; nested set + tek if)
        return implode("\n", $conditions) . "\n" . sprintf('if ($%s = 1) { %s }', $this->condVarName(), $rewrite);
    }

    private function mapRewriteVariable(string $testVar): string
    {
        $map = [
            '%{HTTP_HOST}' => 'host',
            '%{HTTPS}' => 'https',
            '%{REQUEST_URI}' => 'request_uri',
            '%{REQUEST_FILENAME}' => 'request_filename',
            '%{QUERY_STRING}' => 'args',
            '%{REMOTE_ADDR}' => 'remote_addr',
            '%{HTTP_USER_AGENT}' => 'http_user_agent',
            '%{HTTP_REFERER}' => 'http_referer',
            '%{HTTP_X_FORWARDED_FOR}' => 'http_x_forwarded_for',
        ];

        return $map[strtoupper($testVar)] ?? preg_replace('/[^a-z_]/', '', strtolower($testVar));
    }

    private function condVarName(): string
    {
        return 'htaccess_cond';
    }

    private function quotePattern(string $pattern): string
    {
        return str_replace(['"', ';'], ['\\"', '\;'], $pattern);
    }
}