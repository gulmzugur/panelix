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
        $guards = [];
        $phpValues = [];
        $skipNextIf = null;
        $pendingConditions = [];
        $converted = 0;
        $enabled = true;
        $alternatives = [];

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

            if ($skipNextIf === '<Files') {
                if (preg_match('/^<\/Files(?:Match)?>$/i', $line)) {
                    $skipNextIf = null;
                } elseif (!preg_match('/^(?:Require all denied|Deny from all|Order (?:allow,deny|deny,allow))$/i', $line)) {
                    throw new \InvalidArgumentException('Only deny rules are supported inside file blocks');
                }
                continue;
            }
            if (preg_match('/^<Files(Match)?\s+"?([^">]+)"?>$/i', $line, $m)) {
                $pattern = $m[1] ? $m[2] : '^/'.str_replace(['\*', '\?'], ['.*', '.'], preg_quote($m[2], '~')).'$';
                if ($m[1]) {
                    $pattern = str_starts_with($pattern, '^') ? substr($pattern, 1) : '[^/]*'.$pattern;
                    $guards[] = sprintf('if ($uri ~ "/(?:%s)") { return 403; }', $this->quotePattern($pattern));
                } else {
                    $nginx[] = sprintf('location ~ "%s" { deny all; }', $this->quotePattern($pattern));
                }
                $skipNextIf = '<Files';
                continue;
            }

            // RewriteEngine on — nginx'te rewrite daima aktiftir
            if (preg_match('/^RewriteEngine\s+(on|off)$/i', $line, $engine)) {
                $alternatives = [];
                $enabled = strtolower($engine[1]) === 'on';
                $pendingConditions = [];
                continue;
            }
            if (!$enabled && preg_match('/^Rewrite(?:Rule|Cond)\s/i', $line)) {
                continue;
            }

            // RewriteCond %{...} pattern — bir sonraki RewriteRule'ın ön koşulu
            if (preg_match('/^RewriteCond\s+(\S+)\s+(\S+)(?:\s+\[(.+)\])?/i', $line, $m)) {
                $flags = array_filter(array_map('trim', explode(',', strtoupper($m[3] ?? ''))));
                if (array_diff($flags, ['OR', 'NC'])) {
                    throw new \InvalidArgumentException('Unsupported rewrite condition flag');
                }
                $condition = $this->convertRewriteCond($m[1], $m[2], in_array('NC', $flags, true) ? 'NC' : '');
                if (in_array('OR', $flags, true)) {
                    $alternatives[] = $condition;
                } elseif (!empty($alternatives)) {
                    $pendingConditions[] = [...$alternatives, $condition];
                    $alternatives = [];
                } else {
                    $pendingConditions[] = $condition;
                }

                continue;
            }

            // RewriteRule pattern target [flags]
            if (preg_match('/^RewriteRule\s+(\S+)\s+(\S+)(?:\s+\[(.+)\])?/i', $line, $m)) {
                if (!empty($alternatives)) {
                    throw new \InvalidArgumentException('Incomplete OR condition');
                }
                $nginx[] = $this->convertRewriteRule($m[1], $m[2], $m[3] ?? '', $pendingConditions);
                $pendingConditions = [];
                $converted++;

                continue;
            }

            if (preg_match('/^RedirectMatch\s+(403|410)\s+(\S+)$/iD', $line, $m)) {
                $guards[] = sprintf('if ($uri ~ "%s") { return %s; }', $this->quotePattern($m[2]), $m[1]);
                continue;
            }
            if (preg_match('/^Header\s+always\s+set\s+(X-Content-Type-Options|X-Frame-Options|X-XSS-Protection|Referrer-Policy|Strict-Transport-Security|Permissions-Policy)\s+"([^"\\\\$\x00-\x1f]+)"$/iD', $line, $m)) {
                $nginx[] = sprintf('add_header %s "%s" always;', $m[1], $m[2]);
                continue;
            }

            // Redirect [301|302|permanent] /path URL
            if (preg_match('/^Redirect(?:Match)?\s+(?:(\d+|permanent|temp|gone)\s+)?(\S+)\s+(\S+)/i', $line, $m)) {
                $status = strtolower($m[1] ?? '') === 'permanent' || ($m[1] ?? '') === '301' ? '301' : '302';
                if (!empty($alternatives)) {
                    throw new \InvalidArgumentException('Incomplete OR condition');
                }
                $nginx[] = $this->convertRewriteRule($m[2], $m[3], 'R='.$status, []);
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
                if (preg_match('/^all\s+(granted|denied)$/i', trim($m[1]), $access)) {
                    $nginx[] = strtolower($access[1]) === 'granted' ? 'allow all;' : 'deny all;';
                } else {
                    foreach (preg_split('/\s+/', trim($m[1])) as $target) {
                        if (!filter_var(explode('/', $target)[0], FILTER_VALIDATE_IP) || !preg_match('/^[a-f0-9:.]+(?:\/\d{1,3})?$/iD', $target)) {
                            throw new \InvalidArgumentException('Unsupported Require directive');
                        }
                        $nginx[] = sprintf('allow %s;', $target);
                    }
                    $nginx[] = 'deny all;';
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

        if ($skipNextIf === '<Files' || $pendingConditions || !empty($alternatives)) {
            throw new \InvalidArgumentException('Incomplete rule');
        }
        if (!empty($phpValues)) {
            $nginx[] = sprintf('fastcgi_param PHP_VALUE "%s";', implode(' ', $phpValues));
        }

        return implode("\n", [...$guards, ...$nginx]);
    }

    /**
     * RewriteCond satırını nginx "if" ifadesine çevirir.
     */
    private function convertRewriteCond(string $testVar, string $pattern, string $flags): string
    {
        if (trim($flags) !== '' && strtoupper($flags) !== 'NC') {
            throw new \InvalidArgumentException('Unsupported rewrite condition flag');
        }
        $variable = '$'.$this->mapRewriteVariable($testVar);
        $negative = str_starts_with($pattern, '!');
        $body = $negative ? substr($pattern, 1) : $pattern;
        if ($variable === '$https' && $body === '=on') {
            $body = 'on';
        }
        if (in_array($body, ['-f', '-d'], true)) {
            return ($negative ? '!' : '').$body.' '.$variable;
        }
        if ($variable === '$https' && in_array(strtolower($body), ['off', 'on'], true)) {
            return '$https '.(($negative xor strtolower($body) === 'off') ? '!=' : '=').' on';
        }
        $operator = ($negative ? '!' : '').(strtoupper($flags) === 'NC' ? '~*' : '~');

        return $variable.' '.$operator.' "'.$this->quotePattern($body).'"';
    }

    private function convertRewriteRule(string $pattern, string $target, string $flags, array $conditions): string
    {
        $fullUri = str_ends_with($target, '%{REQUEST_URI}');
        if ($fullUri) {
            $target = substr($target, 0, -strlen('%{REQUEST_URI}'));
            if (!preg_match('~^https?://[a-z0-9.-]+(?::[0-9]+)?$~iD', $target)) {
                throw new \InvalidArgumentException('Unsupported redirect destination');
            }
        }
        $options = array_filter(array_map('trim', explode(',', strtoupper($flags))));
        if (array_diff($options, ['NC', 'L', 'END', 'QSA', 'R', 'R=301', 'R=302', 'R=PERMANENT', 'F', 'G'])
            || str_starts_with($pattern, '!') || preg_match('/[;"{}\x00-\x1f\\\\]/', $target)) {
            throw new \InvalidArgumentException('Unsupported rewrite rule');
        }
        $prefix = in_array('NC', $options, true) ? '(?i)' : '';
        if (str_starts_with($pattern, '^')) {
            $pattern = substr($pattern, 1);
        }
        $regex = $this->quotePattern($prefix.'^/'.ltrim($pattern, '/'));
        if ($fullUri) {
            if (!in_array($pattern, ['', '(.*)$'], true) || !array_intersect(['R', 'R=301', 'R=302', 'R=PERMANENT'], $options)) {
                throw new \InvalidArgumentException('Unsupported full URI redirect');
            }
            $code = array_intersect(['R=301', 'R=PERMANENT'], $options) ? 301 : 302;
            $action = sprintf('return %d %s$request_uri;', $code, $target);
        } elseif ($target === '-') {
            $action = in_array('F', $options, true) ? 'return 403;' : (in_array('G', $options, true) ? 'return 410;' : 'break;');
            $conditions[] = '$uri ~ "'.$regex.'"';
        } else {
            if (!preg_match('~^https?://~i', $target)) {
                $target = '/'.ltrim($target, '/');
            }
            $mode = array_intersect(['L', 'END'], $options) ? 'last' : 'break';
            if (array_intersect(['R=301', 'R=PERMANENT'], $options)) {
                $mode = 'permanent';
            } elseif (array_intersect(['R', 'R=302'], $options)) {
                $mode = 'redirect';
            }
            $action = sprintf('rewrite "%s" "%s" %s;', $regex, $target, $mode);
        }
        if (!$conditions) {
            return $action;
        }

        // Append a marker for every matching predicate. Only a complete chain may rewrite.
        $lines = ['set $htaccess_cond "";'];
        foreach ($conditions as $condition) {
            if (is_array($condition)) {
                $lines[] = 'set $htaccess_any 0;';
                foreach ($condition as $alternative) {
                    $lines[] = 'if ('.$alternative.') { set $htaccess_any 1; }';
                }
                $condition = '$htaccess_any = 1';
            }
            $lines[] = 'if ('.$condition.') { set $htaccess_cond "$' . '{htaccess_cond}1"; }';
        }
        $lines[] = 'if ($htaccess_cond = "'.str_repeat('1', count($conditions)).'") { '.$action.' }';

        return implode("\n", $lines);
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

        return $map[strtoupper($testVar)] ?? throw new \InvalidArgumentException('Unsupported rewrite variable');
    }

    private function quotePattern(string $pattern): string
    {
        return str_replace(['"', ';'], ['\\"', '\;'], $pattern);
    }
}