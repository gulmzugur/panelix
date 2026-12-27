<?php

declare(strict_types=1);

namespace App\Module\Ssl\Service;

use App\Module\FileManager\Service\Files;
use App\Module\Panel\Entity\Config;
use App\Module\Site\Entity\Domain;
use App\Shared\Service\Crypto;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class Acme
{
    public const ACME_DIRECTORY_URL = 'https://acme-v02.api.letsencrypt.org/directory';
    public const ACME_STAGING_DIRECTORY_URL = 'https://acme-staging-v02.api.letsencrypt.org/directory';

    private ?string $lastNonce = null;

    public function __construct(
        private readonly Files $files,
        private readonly LoggerInterface $logger,
        private readonly EntityManagerInterface $entityManager,
        private readonly HttpClientInterface $http,
    ) {
    }

    /** @return array{string, string} Certificate chain and private key. */
    public function issue(Domain $domain, array $domains, bool $trial): array
    {
        $directoryUrl = $trial ? self::ACME_STAGING_DIRECTORY_URL : self::ACME_DIRECTORY_URL;

        $accountKey = $this->accountKey($trial);

        $directory = $this->httpJson($directoryUrl);

        $jwk = $this->jwk($accountKey);
        $accountId = $this->registerAccount($directory, $jwk, $accountKey);

        $orderPayload = ['identifiers' => []];
        foreach ($domains as $d) {
            $orderPayload['identifiers'][] = ['type' => 'dns', 'value' => $d];
        }

        $url = $directory['newOrder'];
        $response = $this->jwsRequest($url, $this->protectedWithKid($accountId, $url), $orderPayload, $accountKey);
        $order = json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);
        $orderUrl = $response['headers']['location'] ?? throw new \RuntimeException('Missing ACME order URL.');

        $challengeData = [];
        try {
            foreach ($order['authorizations'] as $authUrl) {
                $auth = $this->jwsPost($authUrl, null, $accountId, $accountKey);
                if (($auth['status'] ?? '') === 'valid') {
                    continue;
                }
                $identifier = $auth['identifier']['value'];
                $challenge = null;
                foreach ($auth['challenges'] as $ch) {
                    if ($ch['type'] === 'http-01') {
                        $challenge = $ch;
                        break;
                    }
                }

                if ($challenge === null) {
                    throw new \RuntimeException(sprintf('http-01 challenge not found for %s', $identifier));
                }

                if (!in_array($identifier, $domains, true) || !preg_match('/^[a-zA-Z0-9_-]+$/D', $challenge['token'] ?? '')) {
                    throw new \RuntimeException('Invalid ACME challenge.');
                }

                $keyAuthorization = $challenge['token'] . '.' . $this->thumbprint($jwk);
                $challengeData[] = [
                    'url' => $challenge['url'],
                    'authorization' => $authUrl,
                    'path' => $this->challenge($domain, $challenge['token'], $keyAuthorization),
                ];
            }

            foreach ($challengeData as $ch) {
                $this->jwsPost($ch['url'], new \stdClass(), $accountId, $accountKey);
            }

            foreach ($challengeData as $ch) {
                $this->waitAuthorizationValid($ch['authorization'], $accountId, $accountKey);
            }

            $certificateKeyPem = $this->generateCertificateKey();
            $csr = $this->generateCsr($certificateKeyPem, $domains);
            $order = $this->jwsPost($order['finalize'], ['csr' => $csr], $accountId, $accountKey);
            if (($order['status'] ?? '') !== 'valid') {
                $order = $this->waitOrderValid($orderUrl, $accountId, $accountKey);
            }

            if (empty($order['certificate'])) {
                throw new \RuntimeException('Certificate URL not returned by ACME server');
            }

            $certificateChain = $this->jwsPostRaw($order['certificate'], $accountId, $accountKey);
        } finally {
            // Challenge dosyalarını temizle
            foreach ($challengeData as $ch) {
                try {
                    $this->files->delete($domain, $ch['path']);
                } catch (\Exception) {
                    $this->logger->error('ACME doğrulama dosyası temizlenemedi.');
                }
            }
        }

        return [$certificateChain, $certificateKeyPem];
    }

    private function challenge(Domain $domain, string $token, string $authorization): string
    {
        $root = 'htdocs/'.trim((string) $domain->root(), '/');
        $directory = $this->files->resolve($domain, $root);
        foreach (['.well-known', 'acme-challenge'] as $part) {
            $directory .= '/'.$part;
            $entry = $this->files->stat($domain, $directory);
            if ($entry === null) {
                $this->files->mkdir($domain, $directory);
                $this->files->chmod($domain, $directory, '0755');
            } elseif (!$entry['isDirectory'] || $entry['isSymlink']) {
                throw new \RuntimeException('Invalid challenge directory.');
            }
        }

        $path = $directory.'/'.$token;
        $this->files->create($domain, $path, $authorization);

        return $path;
    }

    private function accountKey(bool $trial): \OpenSSLAsymmetricKey
    {
        $name = $trial ? 'le_staging_private_key' : 'le_private_key';
        $config = $this->entityManager->getRepository(Config::class)->findOneBy(['configKey' => $name]);
        $stored = $config?->configValue();
        if (empty($_ENV['APP_SECRET'])) {
            throw new \RuntimeException('APP_SECRET is required for ACME.');
        }
        if ($stored && !str_starts_with(ltrim($stored), '-----BEGIN ')) {
            return $this->loadPrivateKey(Crypto::decrypt($stored));
        }

        // Preserve existing accounts when upgrading a plaintext PEM.
        $pem = $stored ?: $this->generatePrivateKey(4096);
        $key = $this->loadPrivateKey($pem);
        $config ??= new Config();
        $config->setConfigKey($name);
        $config->setConfigValue(Crypto::encrypt($pem));
        $this->entityManager->persist($config);
        $this->entityManager->flush();

        return $key;
    }

    private function registerAccount(array $directory, array $jwk, \OpenSSLAsymmetricKey $accountKey): string
    {
        $protected = [
            'alg' => 'RS256',
            'jwk' => $jwk,
            'nonce' => $this->nonce($directory),
            'url' => $directory['newAccount'],
        ];

        $payload = ['termsOfServiceAgreed' => true];

        $response = $this->jwsRequest($directory['newAccount'], $protected, $payload, $accountKey);
        $location = $response['headers']['location'] ?? null;

        if ($location === null) {
            throw new \RuntimeException('ACME newAccount did not return Location header');
        }

        return $location;
    }

    private function jwsPost(string $url, array|object|null $payload, string $accountId, \OpenSSLAsymmetricKey $accountKey): array
    {
        $response = $this->jwsRequest($url, $this->protectedWithKid($accountId, $url), $payload, $accountKey);

        return json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);
    }

    private function jwsPostRaw(string $url, string $accountId, \OpenSSLAsymmetricKey $accountKey): string
    {
        $response = $this->jwsRequest($url, $this->protectedWithKid($accountId, $url), null, $accountKey);

        return $response['body'] ?? '';
    }

    private function protectedWithKid(string $accountId, string $url): array
    {
        return [
            'alg' => 'RS256',
            'kid' => $accountId,
            'nonce' => $this->lastNonce ?? throw new \RuntimeException('Missing ACME nonce.'),
            'url' => $url,
        ];
    }

    private function nonce(array $directory): string
    {
        $response = $this->httpRequest('HEAD', $directory['newNonce']);
        $this->lastNonce = $response['headers']['replay-nonce'] ?? throw new \RuntimeException('Missing ACME nonce.');

        return $this->lastNonce;
    }

    /**
     * @return array{body: string, headers: array, status: int}
     */
    private function jwsRequest(string $url, array $protected, array|object|null $payload, \OpenSSLAsymmetricKey $accountKey): array
    {
        $body = $this->base64url($payload === null ? '' : json_encode($payload, JSON_THROW_ON_ERROR));
        for ($attempt = 0; $attempt < 2; ++$attempt) {
            $header = $this->base64url(json_encode($protected, JSON_THROW_ON_ERROR));
            if (!openssl_sign($header.'.'.$body, $signature, $accountKey, OPENSSL_ALGO_SHA256)) {
                throw new \RuntimeException('ACME request signing failed.');
            }

            $response = $this->http->request('POST', $url, [
                'headers' => ['Content-Type' => 'application/jose+json'],
                'body' => json_encode([
                    'protected' => $header,
                    'payload' => $body,
                    'signature' => $this->base64url($signature),
                ], JSON_THROW_ON_ERROR),
                'timeout' => 30,
                'max_redirects' => 0,
            ]);

            $status = $response->getStatusCode();
            $headers = array_map(static fn (array $values) => $values[0], $response->getHeaders(false));
            $this->lastNonce = $headers['replay-nonce'] ?? null;
            $content = $response->getContent(false);
            if ($status >= 200 && $status < 300) {
                return ['body' => $content, 'headers' => $headers, 'status' => $status];
            }

            // RFC 8555 §6.5. Retry only the rejected request with the fresh nonce.
            if ($status !== 400 || !$this->lastNonce
                || (json_decode($content, true)['type'] ?? '') !== 'urn:ietf:params:acme:error:badNonce') {
                break;
            }
            $protected['nonce'] = $this->lastNonce;
        }

        throw new \RuntimeException('ACME request failed.');
    }

    private function loadPrivateKey(#[\SensitiveParameter] string $pem): \OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_get_private($pem);

        if ($key === false) {
            throw new \RuntimeException('Invalid ACME account private key');
        }

        return $key;
    }

    private function jwk(\OpenSSLAsymmetricKey $privateKey): array
    {
        $details = openssl_pkey_get_details($privateKey);

        return [
            'kty' => 'RSA',
            'n' => $this->base64url($details['rsa']['n']),
            'e' => $this->base64url($details['rsa']['e']),
        ];
    }

    private function thumbprint(array $jwk): string
    {
        ksort($jwk);

        return $this->base64url(
            hash('sha256', json_encode($jwk, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), true)
        );
    }

    private function httpJson(string $url): array
    {
        $response = $this->http->request('GET', $url, ['timeout' => 15, 'max_redirects' => 0]);
        $data = json_decode($response->getContent(), true);

        if (!is_array($data)) {
            throw new \RuntimeException(sprintf('Invalid JSON from %s', $url));
        }

        $headers = $response->getHeaders(false);
        if (isset($headers['replay-nonce'][0])) {
            $this->lastNonce = $headers['replay-nonce'][0];
        }

        return $data;
    }

    private function httpRequest(string $method, string $url): array
    {
        $response = $this->http->request($method, $url, ['timeout' => 15, 'max_redirects' => 0]);
        $headers = [];
        foreach ($response->getHeaders(false) as $name => $values) {
            $headers[strtolower($name)] = $values[0] ?? null;
        }

        return ['headers' => $headers, 'status' => $response->getStatusCode()];
    }

    private function waitAuthorizationValid(string $authUrl, string $accountId, \OpenSSLAsymmetricKey $accountKey, int $maxSeconds = 60): void
    {
        $start = time();

        while (time() - $start < $maxSeconds) {
            $data = $this->jwsPost($authUrl, null, $accountId, $accountKey);

            if (($data['status'] ?? '') === 'valid') {
                return;
            }

            if (in_array($data['status'] ?? '', ['invalid', 'deactivated', 'revoked'], true)) {
                $errors = [];
                foreach ($data['challenges'] ?? [] as $ch) {
                    if (isset($ch['error'])) {
                        $errors[] = $ch['error']['detail'] ?? 'unknown error';
                    }
                }

                throw new \RuntimeException('Authorization failed: ' . implode('; ', $errors ?: ['unknown']));
            }

            sleep(2);
        }

        throw new \RuntimeException('Authorization timeout');
    }

    private function waitOrderValid(string $orderUrl, string $accountId, \OpenSSLAsymmetricKey $accountKey, int $maxSeconds = 120): array
    {
        $start = time();

        while (time() - $start < $maxSeconds) {
            $data = $this->jwsPost($orderUrl, null, $accountId, $accountKey);

            if (($data['status'] ?? '') === 'valid') {
                return $data;
            }

            if (($data['status'] ?? '') === 'invalid') {
                throw new \RuntimeException('Order became invalid');
            }

            sleep(3);
        }

        throw new \RuntimeException('Order finalize timeout');
    }

    private function generatePrivateKey(int $bits = 2048): string
    {
        $key = openssl_pkey_new([
            'private_key_bits' => $bits,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        if (!$key || !openssl_pkey_export($key, $pem)) {
            throw new \RuntimeException('Private key generation failed.');
        }

        return $pem;
    }

    protected function generateCertificateKey(): string
    {
        return $this->generatePrivateKey(2048);
    }

    private function generateCsr(#[\SensitiveParameter] string $privateKeyPem, array $domains): string
    {
        $primaryDomain = $domains[0];
        $san = implode(',', array_map(function ($d) {
            return 'DNS:' . $d;
        }, $domains));

        $configContent = <<<EOT
[req]
distinguished_name = req_distinguished_name
req_extensions = req_ext
prompt = no

[req_distinguished_name]
CN = {$primaryDomain}

[req_ext]
subjectAltName = {$san}
EOT;

        $tmpConfig = tempnam(sys_get_temp_dir(), 'panelix_csr_');
        if ($tmpConfig === false) {
            throw new \RuntimeException('Cannot create CSR configuration.');
        }

        try {
            if (file_put_contents($tmpConfig, $configContent) !== strlen($configContent)) {
                throw new \RuntimeException('Cannot write CSR configuration.');
            }

            $key = $this->loadPrivateKey($privateKeyPem);
            $csr = openssl_csr_new(['commonName' => $primaryDomain], $key, [
                'config' => $tmpConfig,
                'req_extensions' => 'req_ext',
                'digest_alg' => 'sha256',
            ]);
            if (!$csr || !openssl_csr_export($csr, $pem)) {
                throw new \RuntimeException('CSR generation failed.');
            }

            // The PEM body already contains base64-encoded DER.
            $body = preg_replace('/-----[^-]+-----|\s+/', '', $pem);

            return rtrim(strtr($body, '+/', '-_'), '=');
        } finally {
            unlink($tmpConfig);
        }
    }

    private function base64url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
