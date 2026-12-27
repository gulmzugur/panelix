<?php

declare(strict_types=1);

namespace App\Module\Deploy\GitLab;

use App\Module\Deploy\Entity\GitAccount;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * GitLab REST API client — PAT token ile.
 */
class GitLabApiClient
{
    public const API_BASE_URL = 'https://gitlab.com/api/v4';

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
        $response = $this->httpClient->request('GET', self::API_BASE_URL . '/user', [
            'headers' => [
                'PRIVATE-TOKEN' => $token,
            ],
        ]);

        if ($response->getStatusCode() !== 200) {
            throw new \RuntimeException('Invalid GitLab token');
        }

        $data = json_decode($response->getContent(), true);

        $gitAccount = $this->account() ?? new GitAccount();
        $gitAccount->setProvider(GitAccount::PROVIDER_GITLAB);
        $gitAccount->setPlainToken($token);
        $gitAccount->setAccountName($data['username'] ?? null);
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
     * GitLab webhook: X-Gitlab-Token header düz metin karşılaştırması.
     */
    public function verifyWebhookToken(string $receivedToken, string $secret): bool
    {
        return hash_equals($secret, $receivedToken);
    }

    public function commits(string $repositoryUrl, string $branch = 'main', int $limit = 20): array
    {
        $projectId = $this->extractProjectId($repositoryUrl);

        if ($projectId === null) {
            return [];
        }

        try {
            $response = $this->httpClient->request('GET', sprintf(
                '%s/projects/%s/repository/commits?ref_name=%s&per_page=%d',
                self::API_BASE_URL,
                rawurlencode($projectId),
                $branch,
                $limit
            ), $this->headers());

            return json_decode($response->getContent(), true) ?? [];
        } catch (\Exception $e) {
            return [];
        }
    }

    public function releases(string $repositoryUrl, int $limit = 20): array
    {
        $projectId = $this->extractProjectId($repositoryUrl);

        if ($projectId === null) {
            return [];
        }

        try {
            $response = $this->httpClient->request('GET', sprintf(
                '%s/projects/%s/releases?per_page=%d',
                self::API_BASE_URL,
                rawurlencode($projectId),
                $limit
            ), $this->headers());

            return json_decode($response->getContent(), true) ?? [];
        } catch (\Exception $e) {
            return [];
        }
    }

    public function tags(string $repositoryUrl, int $limit = 20): array
    {
        $projectId = $this->extractProjectId($repositoryUrl);

        if ($projectId === null) {
            return [];
        }

        try {
            $response = $this->httpClient->request('GET', sprintf(
                '%s/projects/%s/repository/tags?per_page=%d',
                self::API_BASE_URL,
                rawurlencode($projectId),
                $limit
            ), $this->headers());

            return json_decode($response->getContent(), true) ?? [];
        } catch (\Exception $e) {
            return [];
        }
    }

    private function headers(): array
    {
        $headers = [];
        $token = $this->token();

        if ($token) {
            $headers['headers'] = ['PRIVATE-TOKEN' => $token];
        }

        return $headers;
    }

    private function account(): ?GitAccount
    {
        return $this->entityManager
            ->getRepository(GitAccount::class)
            ->findOneBy(['provider' => GitAccount::PROVIDER_GITLAB, 'connected' => true]);
    }

    private function extractProjectId(string $url): ?string
    {
        if (preg_match('#gitlab\.com[:/](.+?)(\.git)?$#', $url, $m)) {
            return rtrim($m[1], '/');
        }

        return null;
    }
}