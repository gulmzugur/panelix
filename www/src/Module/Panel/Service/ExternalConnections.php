<?php

declare(strict_types=1);

namespace App\Module\Panel\Service;

use App\Module\Backup\Entity\BackupPlan;
use App\Module\Backup\Entity\BackupTarget;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Single-server connections shared by notifications and scheduled backups. */
final class ExternalConnections
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Settings $settings,
        private readonly HttpClientInterface $http,
        #[Autowire('%kernel.secret%')] private readonly string $secret,
    ) {
    }

    private function key(string $channel): string
    {
        if (!$this->secret || !extension_loaded('sodium')) {
            throw new \RuntimeException('Şifreleme anahtarı kullanılamıyor.');
        }

        return hash_hkdf('sha256', $this->secret, SODIUM_CRYPTO_SECRETBOX_KEYBYTES, 'integration/'.$channel);
    }

    private function connection(string $channel): ?array
    {
        $raw = $this->settings->get('integration_'.$channel);
        if (!$raw) {
            return null;
        }
        $bytes = base64_decode($raw, true);
        $n = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
        if (!$bytes || strlen($bytes) < $n + SODIUM_CRYPTO_SECRETBOX_MACBYTES
            || !($plain = sodium_crypto_secretbox_open(substr($bytes, $n), substr($bytes, 0, $n), $this->key($channel)))) {
            throw new \RuntimeException('Bağlantı bilgileri okunamadı.');
        }

        return json_decode($plain, true, 8, JSON_THROW_ON_ERROR);
    }

    public function labels(): array
    {
        $labels = [];
        foreach (['drive', 'webhook'] as $channel) {
            try {
                $labels[$channel] = $this->connection($channel)['name'] ?? null;
            } catch (\Throwable) {
                $labels[$channel] = 'Erişim bilgilerini yenileyin';
            }
        }

        return $labels;
    }

    public function configure(string $channel, string $name, string $target, #[\SensitiveParameter] string $secret): void
    {
        if (!in_array($channel, ['drive', 'webhook'], true) || $name === '' || mb_strlen($name) > 80
            || strlen($secret) < 8 || strlen($secret) > 8192 || $target === '' || strlen($target) > 2048) {
            throw new \InvalidArgumentException('Bağlantı bilgilerini kontrol edin.');
        }
        if ($channel === 'webhook') {
            $url = parse_url($target);
            if (!filter_var($target, FILTER_VALIDATE_URL) || ($url['scheme'] ?? '') !== 'https'
                || isset($url['user']) || isset($url['fragment']) || ($url['port'] ?? 443) !== 443) {
                throw new \InvalidArgumentException('HTTPS bildirim adresi girin.');
            }
        } else {
            if (!preg_match('/^[\w-]{1,200}$/D', $target)) {
                throw new \InvalidArgumentException('Google Drive klasör kimliğini girin.');
            }
            $this->checkFolder($target, $this->accessToken($secret));
            $backup = $this->driveTarget();
            if (!$backup) {
                $backup = BackupTarget::drive($name);
                $this->em->persist($backup);
            }
            $backup->name = $name;
            $backup->checked = time();
            $backup->reachable = true;
        }
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $data = json_encode(compact('name', 'target', 'secret'), JSON_THROW_ON_ERROR);
        $encrypted = sodium_crypto_secretbox($data, $nonce, $this->key($channel));
        $this->settings->save(['integration_'.$channel => base64_encode($nonce.$encrypted)]);
    }

    private function driveTarget(): ?BackupTarget
    {
        return $this->em->getRepository(BackupTarget::class)->findOneBy([
            'fingerprint' => BackupTarget::drive('Google Drive')->fingerprint(),
        ]);
    }

    public function disconnect(string $channel): void
    {
        if (!in_array($channel, ['drive', 'webhook'], true)) {
            throw new \InvalidArgumentException('Bağlantı türü geçersiz.');
        }
        if ($channel === 'drive' && ($backup = $this->driveTarget())) {
            if ($this->em->getRepository(BackupPlan::class)->count(['target' => $backup])) {
                throw new \InvalidArgumentException('Önce bu hedefi kullanan yedek planlarını güncelleyin.');
            }
            $this->em->remove($backup);
        }
        $this->settings->save(['integration_'.$channel => null]);
    }

    public function webhook(string $subject, string $message, string $level): bool
    {
        if (!$config = $this->connection('webhook')) {
            return false;
        }
        $body = json_encode(['event' => 'panel.notification', 'timestamp' => time()] + compact('subject', 'message', 'level'), JSON_THROW_ON_ERROR);
        $response = (new NoPrivateNetworkHttpClient($this->http))->request('POST', $config['target'], [
            'max_redirects' => 0, 'max_duration' => 8, 'body' => $body,
            'headers' => ['Content-Type' => 'application/json',
                'X-Panelix-Signature' => 'sha256='.hash_hmac('sha256', $body, $config['secret'])],
        ]);

        return intdiv($response->getStatusCode(), 100) === 2;
    }

    private function accessToken(#[\SensitiveParameter] string $secret): string
    {
        if (!str_starts_with($secret, '{')) {
            return $secret;
        }
        $credentials = json_decode($secret, true, 4, JSON_THROW_ON_ERROR);
        $params = ['grant_type' => 'refresh_token'];
        foreach (['client_id', 'client_secret', 'refresh_token'] as $key) {
            if (empty($credentials[$key]) || !is_string($credentials[$key])) {
                throw new \InvalidArgumentException('OAuth yenileme bilgileri eksik.');
            }
            $params[$key] = $credentials[$key];
        }
        $result = $this->http->request('POST', 'https://oauth2.googleapis.com/token', [
            'body' => $params, 'max_duration' => 10, 'max_redirects' => 0,
        ])->toArray();

        return $result['access_token'] ?? throw new \RuntimeException('Google Drive erişimi yenilenemedi.');
    }

    private function checkFolder(string $id, #[\SensitiveParameter] string $token): void
    {
        $data = $this->http->request('GET', 'https://www.googleapis.com/drive/v3/files/'.$id, [
            'query' => ['supportsAllDrives' => 'true', 'fields' => 'id,mimeType,trashed,capabilities(canAddChildren)'],
            'auth_bearer' => $token, 'max_duration' => 10, 'max_redirects' => 0,
        ])->toArray();
        if (($data['mimeType'] ?? null) !== 'application/vnd.google-apps.folder'
            || ($data['trashed'] ?? true) || empty($data['capabilities']['canAddChildren'])) {
            throw new \InvalidArgumentException('Google Drive klasörüne yazma izni bulunamadı.');
        }
    }

    public function drive(): array
    {
        $config = $this->connection('drive') ?? throw new \RuntimeException('Drive bağlantısı yok.');
        $token = $this->accessToken($config['secret']);
        $this->checkFolder($config['target'], $token);

        return [$config['target'], $token];
    }
}
