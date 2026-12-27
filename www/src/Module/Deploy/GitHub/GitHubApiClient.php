<?php

declare(strict_types=1);

namespace App\Module\Deploy\GitHub;

use App\Module\Deploy\Entity\GitAccount;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * GitHub REST API client — PAT token ile.
 */
class GitHubApiClient
{
    public const API_BASE_URL = 'https://api.github.com';

    private $httpClient;
    private $entityManager;

    public function __construct(HttpClientInterface $httpClient, EntityManagerInterface $entityManager)
    {
        $this->httpClient = $httpClient;
        $this->entityManager = $entityManager;
    }

    public function token(): ?string
    {
        $gitAccount = $this->account();

        return $gitAccount ? $gitAccount->plainToken() : null;
    }

    public function connect(string $token): GitAccount
    {
        // Token doğrula + kullanıcı adını al
        $response = $this->httpClient->request('GET', self::API_BASE_URL . '/user', [
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Accept' => 'application/vnd.github+json',
            ],
        ]);

        if ($response->getStatusCode() !== 200) {
            throw new \RuntimeException('Invalid GitHub token');
        }

        $data = json_decode($response->getContent(), true);

        $gitAccount = $this->account() ?? new GitAccount();
        $gitAccount->setProvider(GitAccount::PROVIDER_GITHUB);
        $gitAccount->setPlainToken($token);
        $gitAccount->setAccountName($data['login'] ?? null);
        $gitAccount->setConnected(true);

        $this->entityManager->persist($gitAccount);
        $this->entityManager->flush();

        return $gitAccount;
    }

    public function disconnect(): void
    {
        $gitAccount = $this->account();

        if ($gitAccount !== null) {
            $this->entityManager->remove($gitAccount);
            $this->entityManager->flush();
        }
    }

    public function connected(): bool
    {
        return $this->account() !== null;
    }

    /**
     * Webhook doğrulaması için signature kontrolü (HMAC-SHA256).
     */
    public function verifyWebhookSignature(string $payload, string $signature, string $secret): bool
    {
        $expected = 'sha256=' . hash_hmac('sha256', $payload, $secret);

        return hash_equals($expected, $signature);
    }

    public function latestCommit(string $repositoryUrl, string $branch = 'main'): ?array
    {
        $repoPath = $this->extractRepoPath($repositoryUrl);

        if ($repoPath === null) {
            return null;
        }

        try {
            $response = $this->httpClient->request('GET', sprintf(
                '%s/repos/%s/commits/%s',
                self::API_BASE_URL,
                $repoPath,
                rawurlencode($branch)
            ), $this->token() ? ['auth_bearer' => $this->token()] : []);

            return json_decode($response->getContent(), true);
        } catch (\Exception $e) {
            return null;
        }
    }

    public function latestRelease(string $repositoryUrl): ?array
    {
        $repoPath = $this->extractRepoPath($repositoryUrl);

        if ($repoPath === null) {
            return null;
        }

        $headers = [];
        $token = $this->token();
        if ($token) {
            $headers['Authorization'] = 'Bearer ' . $token;
        }

        try {
            $response = $this->httpClient->request('GET', sprintf(
                '%s/repos/%s/releases/latest',
                self::API_BASE_URL,
                $repoPath
            ), ['headers' => $headers]);

            return json_decode($response->getContent(), true);
        } catch (\Exception $e) {
            return null;
        }
    }

    public function tags(string $repositoryUrl, int $limit = 20): array
    {
        $repoPath = $this->extractRepoPath($repositoryUrl);

        if ($repoPath === null) {
            return [];
        }

        try {
            $response = $this->httpClient->request('GET', sprintf(
                '%s/repos/%s/tags?per_page=%d',
                self::API_BASE_URL,
                $repoPath,
                $limit
            ));

            return json_decode($response->getContent(), true) ?? [];
        } catch (\Exception $e) {
            return [];
        }
    }

    public function commits(string $repositoryUrl, string $branch = 'main', int $limit = 20): array
    {
        $repoPath = $this->extractRepoPath($repositoryUrl);

        if ($repoPath === null) {
            return [];
        }

        try {
            $response = $this->httpClient->request('GET', sprintf(
                '%s/repos/%s/commits?sha=%s&per_page=%d',
                self::API_BASE_URL,
                $repoPath,
                $branch,
                $limit
            ));

            return json_decode($response->getContent(), true) ?? [];
        } catch (\Exception $e) {
            return [];
        }
    }

    private function account(): ?GitAccount
    {
        return $this->entityManager
            ->getRepository(GitAccount::class)
            ->findOneBy(['provider' => GitAccount::PROVIDER_GITHUB, 'connected' => true]);
    }

    private function extractRepoPath(string $url): ?string
    {
        if (preg_match('#github\.com[:/](.+?)(\.git)?$#', $url, $m)) {
            return rtrim($m[1], '/');
        }

        return null;
    }
}