<?php

declare(strict_types=1);

namespace App\Module\WebServer\Nginx;

use App\Module\Site\Entity\Domain;
use App\Module\Site\Service\HostNames;
use App\Module\WebServer\Entity\VhostTemplate;
use App\Module\WebServer\Service\Templates;
use App\Module\WebServer\Service\Waf;

/**
 * Placeholder tabanlı vhost üretimi.
 *
 * Varsayılan şablonlar data/nginx/templates/ dizininden okunur
 * (%env(PANELIX_HOME)% kurulum kökü); VhostTemplate entity ile DB'den
 * override edilebilir.
 *
 * Placeholder'lar:
 *   {{ssl_certificate_key}}  {{ssl_certificate}}  {{server_name}}  {{root}}
 *   {{nginx_access_log}}     {{nginx_error_log}}  {{php_fpm_port}}
 *   {{php_settings}}         {{settings}}         {{varnish_proxy_pass}}
 *   {{reverse_proxy_url}}    {{app_port}}         {{redirect_url}}
 */
class Renderer
{
    public const SSL_CERTIFICATE_PATH = '/etc/nginx/ssl-certificates/';

    public const DEFAULT_TEMPLATE_DIR = '/opt/panelix/data/nginx/templates';

    public function __construct(
        private readonly string $templateDir = self::DEFAULT_TEMPLATE_DIR,
        private readonly ?Templates $templates = null,
    ) {
    }

    public function render(Domain $domain): string
    {
        $template = $this->template($domain);

        $runtime = $domain->runtimeOptions();
        if ($runtime && $domain->type() === Domain::TYPE_STATIC) {
            $index = $runtime['index'];
            $fallback = $runtime['spa'] === '1' ? "\n  location / { try_files \$uri \$uri/ /".$index.'; }' : '';
            $template = str_replace(['index index.html;', 'expires max;'],
                ['index '.$index.';'.$fallback, 'expires '.$runtime['expires'].';'], $template);
        }
        if ($runtime && $domain->type() === Domain::TYPE_REVERSE_PROXY) {
            $template = str_replace('proxy_read_timeout 900;', 'proxy_read_timeout '.$runtime['timeout'].';', $template);
            if ($runtime['host'] === 'upstream') {
                $template = str_replace(['proxy_set_header Host $host;', 'proxy_ssl_name $host;'],
                    ['proxy_set_header Host $proxy_host;', 'proxy_ssl_name $proxy_host;'], $template);
            }
            if ($runtime['websocket'] === '0') {
                $template = str_replace(['proxy_set_header Upgrade $http_upgrade;', 'proxy_set_header Connection "upgrade";'],
                    ['', 'proxy_set_header Connection "";'], $template);
            }
        }

        $tls = $domain->activeCertificate() !== null;
        $placeholders = [
            '{{tls}}' => $tls ? implode("\n  ", [
                'listen 443 ssl http2;', 'listen [::]:443 ssl http2;',
                $this->sslCertificateKey($domain), $this->sslCertificate($domain),
            ]) : '',
            '{{https_redirect}}' => ($tls && $domain->httpToHttps() ? 'if ($scheme != "https") { return 301 https://$host$request_uri; }' : '')
                ."\n  ".$this->redirectUrl($domain),
            '{{ssl_certificate_key}}' => $tls ? $this->sslCertificateKey($domain) : '',
            '{{ssl_certificate}}' => $tls ? $this->sslCertificate($domain) : '',
            '{{server_name}}' => $this->serverName($domain),
            '{{root}}' => sprintf('root %s/htdocs/%s;', $domain->userHome(), $domain->root()),
            '{{nginx_access_log}}' => sprintf(
                'access_log %s/logs/nginx/access.log%s;',
                $domain->userHome(),
                $domain->allowTrafficFromCloudflareOnly() ? ' cloudflare' : ' main'
            ),
            '{{nginx_error_log}}' => sprintf('error_log %s/logs/nginx/error.log;', $domain->userHome()),
            '{{php_fpm_port}}' => $domain->phpSettings() ? (string)$domain->phpSettings()->poolPort() : '9000',
            '{{php_settings}}' => $this->php($domain),
            '{{settings}}' => $this->settings($domain),
            '{{varnish_proxy_pass}}' => 'proxy_pass http://127.0.0.1:8080;',
            '{{reverse_proxy_url}}' => $domain->proxy() ?? 'http://127.0.0.1:3000',
            '{{app_port}}' => (string) ($runtime['activePort'] ?? ($domain->nodejsSettings() ? (string)$domain->nodejsSettings()->port() : '3000')),
            '{{python_port}}' => (string) ($runtime['activePort'] ?? ($domain->pythonSettings() ? (string)$domain->pythonSettings()->port() : '8000')),
            '{{go_port}}' => (string) ($runtime['activePort'] ?? ((string) $domain->goPort())),
            '{{redirect_url}}' => $this->redirectUrl($domain),
        ];

        // Substitute only the original template, never values supplied by a site.
        return self::applySiteAccess(strtr($template, $placeholders), $domain->webSuspended());
    }

    public static function applySiteAccess(string $template, bool $suspended): string
    {
        // Only remove the line owned by this toggle. Preserve user-defined maintenance rules.
        $marker = "\n  return 503; # panelix:site-suspended\n";
        $template = str_replace($marker, '', $template);
        if (!$suspended) {
            return $template;
        }

        $result = preg_replace('/^[ \t]*server\s*\{/m', '$0'.$marker, $template, -1, $count);
        if (!$count || $result === null) {
            throw new \RuntimeException('No server block found in the site configuration.');
        }

        return $result;
    }

    public function sslCertificateKey(Domain $domain): string
    {
        return sprintf(
            'ssl_certificate_key %s%s.key;',
            self::SSL_CERTIFICATE_PATH,
            $domain->getDomainName()
        );
    }

    public function sslCertificate(Domain $domain): string
    {
        return sprintf(
            'ssl_certificate %s%s.crt;',
            self::SSL_CERTIFICATE_PATH,
            $domain->getDomainName()
        );
    }

    public function serverName(Domain $domain): string
    {
        return sprintf('server_name %s;', implode(' ', HostNames::site($domain->getDomainName())));
    }

    private function php(Domain $domain): string
    {
        if ($domain->phpSettings() === null) {
            return '';
        }

        $phpSettings = $domain->phpSettings();

        return implode('', [
            sprintf('error_log=%s/logs/php/error.log; ', $domain->userHome()),
            sprintf('memory_limit=%s; ', $phpSettings->memoryLimit()),
            sprintf('max_execution_time=%d; ', $phpSettings->maxExecutionTime()),
            sprintf('max_input_time=%d; ', $phpSettings->maxInputTime()),
            sprintf('max_input_vars=%d; ', $phpSettings->maxInputVars()),
            sprintf('post_max_size=%s; ', $phpSettings->postMaxSize()),
            sprintf('upload_max_filesize=%s; ', $phpSettings->uploadMaxFileSize()),
        ]);
    }

    private function settings(Domain $domain): string
    {
        $settings = [];

        // Basic auth
        if ($domain->basicAuth() !== null) {
            $settings[] = 'satisfy any;';
            $settings[] = 'auth_basic "Restricted Area";';
            $settings[] = sprintf(
                'auth_basic_user_file /etc/nginx/basic-auth/%s;',
                $domain->getDomainName()
            );
        }

        // Blocked bots
        if (count($domain->blockedBots()) > 0) {
            $botNames = [];
            foreach ($domain->blockedBots() as $blockedBot) {
                $botNames[] = $blockedBot->botName();
            }
            $settings[] = sprintf(
                'if ($http_user_agent ~* "(%s)") { return 444; }',
                implode('|', array_map(function ($b) {
                    return preg_quote($b, '/');
                }, $botNames))
            );
        }

        // Blocked IPs
        if (count($domain->blockedIps()) > 0) {
            $ips = [];
            foreach ($domain->blockedIps() as $blockedIp) {
                $ips[] = preg_quote($blockedIp->ip(), '/');
            }
            $settings[] = sprintf('if ($remote_addr ~ "^(%s)$") { return 403; }', implode('|', $ips));
        }

        // Cloudflare only
        if ($domain->allowTrafficFromCloudflareOnly()) {
            $settings[] = 'include /etc/nginx/cloudflare/ips;';
        }

        // .htaccess kuralları
        if ($domain->htaccessEnabled() && $domain->htaccessRules()) {
            $converted = (new HtaccessConverter())->convert((string)$domain->htaccessRules());

            if (trim($converted) !== '') {
                $settings[] = "# .htaccess → nginx çevirisi\n" . $converted;
            }
        }

        // Bant genişliği limiti include'u (Limits yazar; limit aşımında limit_rate)
        $settings[] = sprintf(
            'include /etc/nginx/limits/%s.conf;',
            $domain->getDomainName()
        );

        // WAF: ModSecurity — yalnızca modül kuruluysa (scripts/waf/setup.sh)
        if ($domain->wafEnabled() && Waf::modsecurityAvailable()) {
            $settings[] = "modsecurity on;\nmodsecurity_rules_file " . Waf::MODSEC_CONFIG_FILE . ";";
        }

        // WAF: yönetilen nginx kuralları (Waf yazar)
        if ($domain->wafRulesEnabled()) {
            $settings[] = sprintf('include %s;', Waf::rulesFile($domain));
        }

        // Rate limit — zone Waf tarafından http.d altına yazılır
        if ($domain->rateLimitEnabled()) {
            $burst = $domain->rateLimitBurst();
            $settings[] = sprintf('limit_req zone=%s%s;', Waf::zone($domain), $burst > 0 ? ' burst='.$burst.' nodelay' : '');
        }

        // Custom error pages
        if ($domain->errorPagesEnabled()) {
            foreach ($domain->errorPages() as $code => $path) {
                $path = (string)$path;

                if ((int)$code > 0 && preg_match('/^\/[a-zA-Z0-9._\/-]{1,200}$/', $path) === 1) {
                    $settings[] = sprintf('error_page %d %s;', (int)$code, $path);
                }
            }
        }

        // Custom headers
        if ($domain->customHeadersEnabled()) {
            foreach ($domain->customHeaders() as $header) {
                $name = (string)($header['name'] ?? '');
                $value = (string)($header['value'] ?? '');

                if (preg_match('/^[A-Za-z0-9-]{1,64}$/', $name) === 1 && preg_match('/^[^\r\n;"\']{1,200}$/', $value) === 1) {
                    $settings[] = sprintf('add_header %s "%s" always;', $name, $value);
                }
            }
        }

        // Sıkıştırma — brotli ngx_brotli modülü gerektirir; nginx -t
        // + rollback bu yüzden açıktır (modül yoksa vhost yazımı geri alınır)
        if ($domain->gzipEnabled()) {
            $settings[] = "gzip on;\ngzip_vary on;\ngzip_proxied any;\ngzip_comp_level 6;\ngzip_types text/plain text/css application/json application/javascript application/x-javascript text/xml application/xml image/svg+xml;";
        }

        if ($domain->brotliEnabled()) {
            $settings[] = "brotli on;\nbrotli_vary on;\nbrotli_comp_level 5;\nbrotli_types text/plain text/css application/json application/javascript application/x-javascript text/xml application/xml image/svg+xml;";
        }

        // Additional nginx settings
        if ($domain->additionalNginxSettings()) {
            $settings[] = $domain->additionalNginxSettings();
        }

        return implode("\n", $settings);
    }

    private function redirectUrl(Domain $domain): string
    {
        return $domain->wwwRedirect() && !str_starts_with($domain->getDomainName(), 'www.')
            ? sprintf('if ($host = %1$s) { return 301 $scheme://www.%1$s$request_uri; }', $domain->getDomainName())
            : '';
    }

    private function template(Domain $domain): string
    {
        $name = $domain->template() ?: 'generic';
        $template = $this->templates?->find($name);
        if ($template !== null) {
            if (!in_array($template->type(), [VhostTemplate::NAME_GENERIC, $domain->type()], true)
                || !Templates::supportsHosts($template->template())
                || !Templates::supportsProtection($template->template())) {
                throw new \InvalidArgumentException('Şablon siteyle uyumsuz veya {{server_name}} ya da {{settings}} eksik.');
            }

            return $template->template();
        }

        $file = match (strtolower($name)) {
            'static', 'nodejs', 'python', 'go' => strtolower($name),
            'reverse-proxy', 'proxy' => 'proxy',
            'php', 'generic' => 'php',
            default => throw new \InvalidArgumentException('Unknown vhost template.'),
        };

        return $this->load($file.'.conf');
    }

    private function load(string $file): string
    {
        $path = rtrim($this->templateDir, '/') . '/' . $file;
        $content = @file_get_contents($path);

        if ($content === false || trim($content) === '') {
            throw new \RuntimeException(sprintf('Vhost template not readable: %s', $path));
        }

        return $content;
    }
}
