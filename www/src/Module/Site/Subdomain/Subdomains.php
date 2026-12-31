<?php

declare(strict_types=1);

namespace App\Module\Site\Subdomain;

use App\Module\Site\Entity\Domain;
use App\Module\Site\Entity\Subdomain;
use App\Module\Site\Service\HostNames;
use App\Module\WebServer\Command\NginxConfigTestCommand;
use App\Shared\System\CommandExecutor;
use App\Shared\System\Command\CheckIfFileExistsCommand;
use App\Shared\System\Command\DeleteFileCommand;
use App\Shared\System\Command\ServiceReloadCommand;
use App\Shared\System\Command\WriteFileCommand;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Subdomain yönetimi.
 *
 * Her subdomain ana domain'in site kullanıcısı altında yaşar (izole edilmiş
 * ayrı Linux user yoktur) ve kendi nginx server bloğunu alır:
 *   - vhost dosyası: /etc/nginx/sites-enabled/<subdomain-host>.conf
 *   - docroot: <domain home>/<host>/htdocs/<rootDirectory>
 *   - php tipi: ana domain'in FPM pool portuna fastcgi_pass
 *   - ssl: /etc/nginx/ssl-certificates/<host>.crt/.key dosyaları mevcutsa aktif
 */
class Subdomains
{
    public function __construct(
        private readonly CommandExecutor $commandExecutor,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param array $data {
     *   host: string (örn. blog.example.com)
     *   type: application|static|redirect|reverse-proxy|mail
     *   rootDirectory: string|null (domain home altında <host>/htdocs/<rootDirectory>)
     *   runtimeVersion: string|null (php sürümü bilgi amaçlı)
     *   redirectUrl: string|null
     *   reverseProxyUrl: string|null
     *   httpToHttps: bool
     * }
     */
    public function create(Domain $domain, array $data): Subdomain
    {
        if ($domain->account() !== null && !$domain->account()->active()) {
            throw new \InvalidArgumentException('Askıdaki hesaba alt alan adı eklenemez.');
        }
        $host = strtolower(trim($data['host'] ?? ''));

        $parent = strtolower((string) $domain->getDomainName());
        if ($host !== '' && !str_contains($host, '.')) {
            $host .= '.'.$parent;
        }
        if ('' === $parent || strlen($host) > 128 || !str_ends_with($host, '.'.$parent)
            || !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            throw new \InvalidArgumentException('Alt alan adı seçilen siteye ait olmalıdır.');
        }

        HostNames::assertAvailable($this->entityManager, $host, false);

        $subdomain = new Subdomain();
        $subdomain->setDomain($domain);
        $subdomain->setHost($host);
        $subdomain->setType($data['type'] ?? Subdomain::TYPE_APPLICATION);
        $subdomain->setRootDirectory(trim((string) ($data['rootDirectory'] ?? ''), '/'));
        $subdomain->setRuntimeVersion($data['runtimeVersion'] ?? null);
        $subdomain->setRedirectUrl($data['redirectUrl'] ?? null);
        $subdomain->setReverseProxyUrl($data['reverseProxyUrl'] ?? null);
        $subdomain->setHttpToHttps((bool)($data['httpToHttps'] ?? true));

        $this->validate($subdomain);
        $this->entityManager->persist($subdomain);
        $this->entityManager->flush();

        try {
            $this->createDirectories($domain, $subdomain);
            $this->write($subdomain);
        } catch (\Exception $exception) {
            try {
                $this->entityManager->remove($subdomain);
                $this->entityManager->flush();
            } catch (\Exception $e) {
            }

            throw $exception;
        }

        touch(dirname(__DIR__, 4).'/var/pending-ssl-'.$domain->uuid());

        return $subdomain;
    }

    public function update(Subdomain $subdomain, array $data): void
    {
        if (array_key_exists('type', $data)) {
            $subdomain->setType((string)$data['type']);
        }

        if (array_key_exists('rootDirectory', $data)) {
            $subdomain->setRootDirectory($data['rootDirectory']);
        }

        if (array_key_exists('redirectUrl', $data)) {
            $subdomain->setRedirectUrl($data['redirectUrl']);
        }

        if (array_key_exists('reverseProxyUrl', $data)) {
            $subdomain->setReverseProxyUrl($data['reverseProxyUrl']);
        }

        if (array_key_exists('httpToHttps', $data)) {
            $subdomain->setHttpToHttps((bool)$data['httpToHttps']);
        }

        if (array_key_exists('active', $data)) {
            $subdomain->setActive((bool)$data['active']);
        }

        $this->validate($subdomain);
        $this->entityManager->flush();

        $this->write($subdomain, !$subdomain->active());
    }

    private function validate(Subdomain $subdomain): void
    {
        $root = $subdomain->root();
        if (null !== $root && '' !== $root && (strlen($root) > 255
            || !preg_match('~^[a-zA-Z0-9_-][a-zA-Z0-9_.-]*(?:/[a-zA-Z0-9_-][a-zA-Z0-9_.-]*)*$~D', $root))) {
            throw new \InvalidArgumentException('Geçersiz kök dizin.');
        }

        $url = match ($subdomain->type()) {
            Subdomain::TYPE_REDIRECT => $subdomain->redirectUrl() ?? '',
            Subdomain::TYPE_REVERSE_PROXY => $subdomain->proxy() ?? '',
            Subdomain::TYPE_APPLICATION, Subdomain::TYPE_STATIC, Subdomain::TYPE_MAIL => null,
            default => throw new \InvalidArgumentException('Geçersiz alt alan adı türü.'),
        };

        if (null !== $url && (strlen($url) > 255 || !filter_var($url, FILTER_VALIDATE_URL)
            || !in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)
            || strpbrk($url, " \t\r\n;{}$\"'\\#") !== false)) {
            throw new \InvalidArgumentException('Geçersiz hedef adresi.');
        }
    }

    public function delete(Subdomain $subdomain): void
    {
        $file = sprintf('/etc/nginx/sites-enabled/%s.conf', $subdomain->host());

        $deleteFileCommand = new DeleteFileCommand();
        $deleteFileCommand->setFile($file);

        try {
            $this->commandExecutor->execute($deleteFileCommand, 10);
        } catch (\Exception $e) {
            $this->logger->error($e->getMessage());
        }

        $this->entityManager->remove($subdomain);
        $this->entityManager->flush();

        $serviceReloadCommand = new ServiceReloadCommand();
        $serviceReloadCommand->setService('nginx');

        try {
            $this->commandExecutor->execute($serviceReloadCommand, 30);
        } catch (\Exception $e) {
            $this->logger->error($e->getMessage());
        }
    }

    private function createDirectories(Domain $domain, Subdomain $subdomain): void
    {
        $docroot = $this->root($domain, $subdomain);

        $createDirCommand = new \App\Shared\System\Command();
        $createDirCommand->setCommand('/usr/bin/sudo -n -u '.escapeshellarg($domain->user()).' -- /bin/mkdir -p '.escapeshellarg($docroot));
        $this->commandExecutor->execute($createDirCommand, 10);
    }

    /**
     * Subdomain vhost'unu yazar; $disable=true ise pasif subdomain için 444 dönen blok yazar.
     */
    public function write(Subdomain $subdomain, bool $disable = false): void
    {
        $domain = $subdomain->domain();

        if ($domain === null) {
            throw new \RuntimeException('Subdomain requires a domain');
        }

        $file = sprintf('/etc/nginx/sites-enabled/%s.conf', $subdomain->host());
        $template = $disable ? $this->disabled($subdomain) : $this->renderTemplate($domain, $subdomain);

        $writeFileCommand = new WriteFileCommand();
        $writeFileCommand->setFile($file);
        $writeFileCommand->setContent($template);
        $this->commandExecutor->execute($writeFileCommand, 20);

        $this->testAndReload($file);
    }

    private function renderTemplate(Domain $domain, Subdomain $subdomain): string
    {
        $host = $subdomain->host();
        $docroot = $this->root($domain, $subdomain);
        $covered = in_array($host, $domain->activeCertificate()?->domains() ?? [], true);
        $certName = $covered ? $domain->getDomainName() : $host;
        $ssl = $covered || $this->hasCertificate($host);
        $challenge = "  location ^~ /.well-known/acme-challenge/ { root "
            .rtrim($domain->userHome().'/htdocs/'.trim((string) $domain->root(), '/'), '/')."; try_files \$uri =404; }\n";
        $serverBlocks = '';
        if ($ssl && $subdomain->httpToHttps()) {
            $serverBlocks = "server {\n  listen 80;\n  listen [::]:80;\n  server_name $host;\n"
                .$challenge."  location / { return 301 https://\$host\$request_uri; }\n}\n\n";
        }

        $serverBlocks .= sprintf("server {\n  listen %s;\n  listen [::]:%s;\n", $ssl ? '443 ssl' : '80', $ssl ? '443 ssl' : '80');

        if ($ssl) {
            $serverBlocks .= sprintf(
                "  ssl_certificate     /etc/nginx/ssl-certificates/%s.crt;\n  ssl_certificate_key /etc/nginx/ssl-certificates/%s.key;\n",
                $certName,
                $certName
            );
        }

        $serverBlocks .= sprintf("  server_name %s;\n  root %s;\n\n  access_log %s/logs/nginx/subdomain-%s.log main;\n  error_log %s/logs/nginx/error.log;\n",
            $host,
            $docroot,
            $domain->userHome(),
            $host,
            $domain->userHome()
        );

        if ($ssl && !$subdomain->httpToHttps()) {
            $serverBlocks .= "  listen 80;\n  listen [::]:80;\n";
        }
        $serverBlocks .= $challenge;

        switch ($subdomain->type()) {
            case Subdomain::TYPE_REDIRECT:
                $serverBlocks .= sprintf("\n  location / { return %s %s\$request_uri; }\n", $ssl ? '301' : '302', $subdomain->redirectUrl() ?? 'http://example.com/');
                break;

            case Subdomain::TYPE_REVERSE_PROXY:
                $serverBlocks .= sprintf("\n  location / {\n    proxy_pass %s;\n    proxy_set_header Host \$host;\n    proxy_set_header X-Real-IP \$remote_addr;\n    proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;\n    proxy_set_header X-Forwarded-Proto \$scheme;\n  }\n", $subdomain->proxy() ?? 'http://127.0.0.1:3000');
                break;

            case Subdomain::TYPE_MAIL:
                $serverBlocks .= "\n  location / { deny all; }\n";
                break;

            case Subdomain::TYPE_APPLICATION:
            case Subdomain::TYPE_STATIC:
            default:
                $serverBlocks .= $this->application($domain, $subdomain);
                break;
        }

        $serverBlocks .= "\n  location ~ /\\.(ht|svn|git) {\n    deny all;\n  }\n}\n";

        return $serverBlocks;
    }

    private function application(Domain $domain, Subdomain $subdomain): string
    {
        $block = "\n  index index.php index.html;\n";

        if ($subdomain->type() === Subdomain::TYPE_APPLICATION && $domain->type() === Domain::TYPE_PHP && $domain->phpSettings() !== null) {
            // PHP subdomain: ana domain FPM pool'unu paylaşır
            $block .= sprintf(
                "\n  location ~ \\.php$ {\n    include fastcgi_params;\n    fastcgi_intercept_errors on;\n    fastcgi_index index.php;\n    fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;\n    try_files \$uri =404;\n    fastcgi_param HTTPS \$https if_not_empty;\n    fastcgi_pass 127.0.0.1:%d;\n  }\n",
                $domain->phpSettings()->poolPort()
            );
        }

        $block .= $domain->type() === Domain::TYPE_PHP && $subdomain->type() === Subdomain::TYPE_APPLICATION
            ? "\n  location / { try_files \$uri \$uri/ /index.php?\$args; }\n"
            : "\n  location ~* \\.php(?:/|$) { return 404; }\n  location / { try_files \$uri \$uri/ =404; }\n";

        return $block;
    }

    private function disabled(Subdomain $subdomain): string
    {
        return sprintf("server {\n  listen 80;\n  listen [::]:80;\n  server_name %s;\n  return 503;\n}\n", $subdomain->host());
    }

    private function root(Domain $domain, Subdomain $subdomain): string
    {
        return rtrim(sprintf('%s/%s/htdocs/%s', $domain->userHome(), $subdomain->host(), $subdomain->root()), '/');
    }

    private function hasCertificate(string $host): bool
    {
        foreach (['crt', 'key'] as $ext) {
            $checkCommand = new CheckIfFileExistsCommand();
            $checkCommand->setFile(sprintf('/etc/nginx/ssl-certificates/%s.%s', $host, $ext));

            try {
                $this->commandExecutor->execute($checkCommand, 5);
            } catch (\Exception $e) {
                return false;
            }

            if ($checkCommand->successful() === false) {
                return false;
            }
        }

        return true;
    }

    private function testAndReload(string $file): void
    {
        try {
            $configTestCommand = new NginxConfigTestCommand();
            $this->commandExecutor->execute($configTestCommand, 20);

            if ($configTestCommand->successful() === false) {
                throw new \Exception('Invalid subdomain vhost config');
            }
        } catch (\Exception $e) {
            $deleteFileCommand = new DeleteFileCommand();
            $deleteFileCommand->setFile($file);

            try {
                $this->commandExecutor->execute($deleteFileCommand, 10);
            } catch (\Exception $e2) {
            }

            throw $e;
        }

        $serviceReloadCommand = new ServiceReloadCommand();
        $serviceReloadCommand->setService('nginx');
        $this->commandExecutor->execute($serviceReloadCommand, 30);
    }
}
