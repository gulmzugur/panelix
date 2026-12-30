<?php

declare(strict_types=1);

namespace App\Module\WebServer\Service;

use App\Module\Site\Entity\Domain;
use App\Shared\System\CommandExecutor;
use App\Shared\System\Command\DeleteFileCommand;
use App\Shared\System\Command\WriteFileCommand;

/**
 * WAF katmanı:
 *  - domain başına rate limit zone'u (http-context: /etc/nginx/http.d/)
 *  - domain başına yönetilen nginx WAF kuralları (server-context: /etc/nginx/waf/)
 *  - ModSecurity yapılandırma dosyası (kurulum scripts/waf/setup.sh ile)
 *
 * Renderer {{settings}} bölümü zone'u ve include'ları referans alır;
 * bu sınıf dosyaları yazar/kaldırır ve nginx reload sorumluluğu çağırıcıdadır.
 */
class Waf
{
    public const RATE_LIMIT_DIRECTORY = '/etc/nginx/http.d';
    public const WAF_RULES_DIRECTORY = '/etc/nginx/waf';
    public const MODSEC_CONFIG_FILE = '/etc/nginx/modsecurity/panelix.conf';
    public const MODSEC_CRS_DIRECTORY = '/usr/share/modsecurity-crs';

    /**
     * Yönetilen WAF kuralları (server-context, nginx if blokları).
     * Bilinçli olarak muhafazakar: false-positive üretmeyecek desenler.
     */
    private const MANAGED_RULES = [
        'if ($request_uri ~* "(union[\x20\t]+(all[\x20\t]+)?select|information_schema\.)") { return 403; }',
        'if ($request_uri ~* "(\x2e\x2e/|/etc/passwd|%2e%2e%2f)") { return 403; }',
        'if ($request_uri ~* "(base64_decode\x28|\bexec\x28|\bsystem\x28)") { return 403; }',
        'if ($args ~* "(<script|javascript:|onerror[\x20]*=|onload[\x20]*=)") { return 403; }',
        'if ($http_user_agent ~* "(sqlmap|nikto|nessus|masscan|zgrab|nuclei|dirbuster)") { return 403; }',
        'if ($request_method !~ ^(GET|HEAD|POST|PUT|DELETE|PATCH|OPTIONS)$) { return 403; }',
    ];

    public function __construct(private readonly CommandExecutor $commandExecutor)
    {
    }

    /**
     * Domain'in rate limit + WAF kural dosyalarını istenen duruma getirir.
     * Çağrıcı nginx reload yapar.
     */
    public function apply(Domain $domain): void
    {
        $rulesFile = self::rulesFile($domain);
        $zoneFile = self::zoneFile($domain);

        if ($domain->rateLimitEnabled()) {
            $this->writeFile($zoneFile, sprintf(
                "# Panelix rate limit zone: %s\nlimit_req_zone \$binary_remote_addr zone=%s:10m rate=%dr/m;\n",
                $domain->getDomainName(),
                self::zone($domain),
                $domain->rateLimitRequests()
            ));
        } else {
            $this->deleteFile($zoneFile);
        }

        if ($domain->wafRulesEnabled()) {
            $this->writeFile($rulesFile, "# Panelix managed WAF rules: " . $domain->getDomainName() . "\n"
                . implode("\n", self::MANAGED_RULES) . "\n");
        } else {
            $this->deleteFile($rulesFile);
        }
    }

    /**
     * Domain silinirken WAF/rate-limit dosyalarının temizliği.
     */
    public function remove(Domain $domain): void
    {
        $this->deleteFile(self::zoneFile($domain));
        $this->deleteFile(self::rulesFile($domain));
    }

    /**
     * ModSecurity modülü nginx'te yüklü mü (libnginx-mod-http-modsecurity).
     */
    public static function modsecurityAvailable(): bool
    {
        foreach (glob('/etc/nginx/modules-enabled/*modsecurity*') ?: [] as $file) {
            if (is_file($file) && is_readable(self::MODSEC_CONFIG_FILE)) {
                return true;
            }
        }

        return false;
    }

    /**
     * ModSecurity kurulumunu doğrular ve panelix konfig dosyasını yazar
     * (CRS kuruluysa OWASP CRS, değilse yalnızca temel kurallar).
     */
    public function writeModsecurityConfig(): void
    {
        if (!is_file('/etc/modsecurity/crs/crs-setup.conf') || !is_dir(self::MODSEC_CRS_DIRECTORY.'/rules')) {
            throw new \RuntimeException('OWASP CRS is not installed.');
        }
        $content = "SecRuleEngine On\nSecRequestBodyAccess On\nSecResponseBodyAccess Off\nSecAuditEngine Off\n"
            ."Include /etc/modsecurity/crs/crs-setup.conf\nInclude /usr/share/modsecurity-crs/rules/*.conf\n";
        $this->writeFile(self::MODSEC_CONFIG_FILE, $content);
    }

    public static function zone(Domain $domain): string
    {
        return 'rl_'.str_replace('-', '', $domain->uuid());
    }

    public static function zoneFile(Domain $domain): string
    {
        return self::RATE_LIMIT_DIRECTORY.'/panelix-'.self::zone($domain).'.conf';
    }

    public static function rulesFile(Domain $domain): string
    {
        $name = $domain->getDomainName();
        if (!filter_var($name, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            throw new \InvalidArgumentException('Invalid domain name.');
        }

        return self::WAF_RULES_DIRECTORY.'/'.$name.'.conf';
    }

    private function writeFile(string $file, string $content): void
    {
        $command = new WriteFileCommand();
        $command->setFile($file);
        $command->setContent($content);
        $this->commandExecutor->execute($command, 15);
    }

    private function deleteFile(string $file): void
    {
        $command = new DeleteFileCommand();
        $command->setFile($file);

        $this->commandExecutor->execute($command, 10);
    }
}
