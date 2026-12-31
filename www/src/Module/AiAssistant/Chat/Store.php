<?php

declare(strict_types=1);

namespace App\Module\AiAssistant\Chat;

use App\Shared\Service\Crypto;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Uid\Uuid;

final class Store
{
    public function __construct(private readonly Connection $db)
    {
    }

    private function seal(string $context, #[\SensitiveParameter] array $data): string
    {
        if (strlen($_ENV['APP_SECRET'] ?? '') < 32 || !extension_loaded('sodium')) {
            throw new \DomainException('AiAssistant için güçlü APP_SECRET ve Sodium gereklidir.');
        }
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $key = hex2bin(Crypto::fingerprint('AiAssistant:'.$context));

        return base64_encode($nonce.sodium_crypto_secretbox(json_encode($data, JSON_THROW_ON_ERROR), $nonce, $key));
    }

    private function open(string $context, string $data): array
    {
        $raw = base64_decode($data, true);
        $n = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
        $key = hex2bin(Crypto::fingerprint('AiAssistant:'.$context));
        $json = sodium_crypto_secretbox_open(substr($raw, $n), substr($raw, 0, $n), $key);
        if ($json === false) {
            throw new \RuntimeException('Invalid assistant data');
        }

        return json_decode($json, true, 32, JSON_THROW_ON_ERROR);
    }

    public function providers(string $scope): array
    {
        return $this->db->fetchAllAssociative('SELECT id, label, kind, model, preferences FROM ai_provider WHERE scope=? ORDER BY label', [$scope]);
    }

    public function connect(string $scope, string $kind, string $model, string $label, #[\SensitiveParameter] array $credentials): string
    {
        $id = Uuid::v4()->toRfc4122();
        $this->db->insert('ai_provider', compact('scope', 'id', 'kind', 'model', 'label') + [
            'credentials' => $this->seal($scope.$id.$kind.$model, $credentials),
        ]);

        return $id;
    }

    public function provider(string $scope, string $id): array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM ai_provider WHERE scope=? AND id=?', [$scope, $id])
            ?: throw new NotFoundHttpException();

        return $row + $this->open($scope.$id.$row['kind'].$row['model'], $row['credentials']);
    }

    public function rotate(string $scope, string $id, #[\SensitiveParameter] string $key): void
    {
        $row = $this->provider($scope, $id);
        $context = $scope.$id.$row['kind'].$row['model'];
        $this->db->update('ai_provider', [
            'credentials' => $this->seal($context, ['key' => $key, 'url' => $row['url']]),
        ], compact('scope', 'id'));
    }

    public function chats(string $scope): array
    {
        $rows = $this->db->fetchAllAssociative('SELECT id, title, provider FROM ai_chat WHERE scope=? ORDER BY updated DESC', [$scope]);
        foreach ($rows as &$row) {
            $row['title'] = $this->open($scope.$row['id'].'title', $row['title'])[0];
        }

        return $rows;
    }

    public function chat(string $scope, string $id): array
    {
        $row = $this->db->fetchAssociative('SELECT provider, revision, history FROM ai_chat WHERE scope=? AND id=?', [$scope, $id])
            ?: throw new NotFoundHttpException();
        $row['history'] = $this->open($scope.$id.$row['provider'], $row['history']);

        return $row;
    }

    public function save(string $scope, string $provider, string $id, int $revision, array $messages, ?string $newId = null): string
    {
        $fresh = $id === '';
        if ($fresh) {
            $id = $newId ?? Uuid::v4()->toRfc4122();
        }
        $history = $this->seal($scope.$id.$provider, $messages);
        $updated = time();
        if ($fresh) {
            $title = $this->seal($scope.$id.'title', [mb_substr($messages[0]['content'], 0, 52)]);
            $count = $this->db->executeStatement('INSERT INTO ai_chat(scope,id,provider,title,history,updated,revision)
                SELECT scope,?,id,?,?,?,1 FROM ai_provider WHERE scope=? AND id=?',
                [$id, $title, $history, $updated, $scope, $provider]);
        } else {
            $count = $this->db->update('ai_chat', compact('history', 'updated') + ['revision' => $revision + 1],
                compact('scope', 'id', 'provider', 'revision'));
        }
        if (!$count) {
            throw new \DomainException('Sohbet değişti. Sayfayı yenileyin.');
        }

        return $id;
    }

    public function delete(string $scope, string $id, bool $provider): void
    {
        if (!$this->db->delete($provider ? 'ai_provider' : 'ai_chat', compact('scope', 'id'))) {
            throw new NotFoundHttpException();
        }
    }
}
