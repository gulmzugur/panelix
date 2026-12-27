<?php

declare(strict_types=1);

namespace App\Module\Backup\Entity;

use App\Shared\Database\HasPublicUuid;
use App\Shared\Service\Crypto;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
#[ORM\Table(name: 'backup_target')]
class BackupTarget
{
    use HasPublicUuid;

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 64, unique: true)]
    private string $fingerprint;

    #[ORM\Column(nullable: true)]
    public ?int $checked = null;

    #[ORM\Column(nullable: true)]
    public ?bool $reachable = null;

    private function __construct(
        #[ORM\Column(length: 80)] public string $name,
        #[ORM\Column(type: 'json')] private array $settings,
    ) {
        if (trim($name) === '' || mb_strlen($name) > 80) {
            throw new \InvalidArgumentException('Geçersiz hedef adı.');
        }
        $data = json_encode($settings, JSON_THROW_ON_ERROR);
        if (isset($settings['s3SecretKey'])) {
            // Şifreli metin her kayıtta değişir. Eşleştirmeyi şifrelemeden önce yap.
            $this->fingerprint = Crypto::fingerprint($data);
            $this->settings['s3SecretKey'] = Crypto::encrypt($settings['s3SecretKey']);
        } else {
            $this->fingerprint = hash('sha256', $data);
        }
    }

    public static function drive(string $name): self
    {
        return new self($name, ['destination' => 'drive']);
    }

    public static function sftp(string $name, string $host, int $port, string $user, string $path): self
    {
        $path = rtrim($path, '/');
        if (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9.-]{0,253}$/D', $host)
            || !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{0,63}$/D', $user)
            || !preg_match('#^/[a-zA-Z0-9._/-]{1,254}$#D', $path) || str_contains($path, '..')
            || $port < 1 || $port > 65535) {
            throw new \InvalidArgumentException('Geçersiz SFTP ayarları.');
        }

        return new self($name, [
            'destination' => BackupPlan::DESTINATION_SFTP,
            'sftpHost' => $host,
            'sftpPort' => $port,
            'sftpUser' => $user,
            'sftpPath' => $path,
        ]);
    }

    public static function s3(
        string $name,
        string $endpoint,
        string $bucket,
        string $region,
        string $accessKey,
        string $secretKey,
        string $prefix,
    ): self {
        $endpoint = rtrim($endpoint, '/');
        $prefix = trim($prefix, '/');
        if (!filter_var($endpoint, FILTER_VALIDATE_URL) || parse_url($endpoint, PHP_URL_SCHEME) !== 'https'
            || parse_url($endpoint, PHP_URL_USER) !== null || parse_url($endpoint, PHP_URL_QUERY) !== null
            || parse_url($endpoint, PHP_URL_FRAGMENT) !== null
            || !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{0,127}$/D', $bucket)
            || ($prefix !== '' && !preg_match('#^[a-zA-Z0-9._/-]{1,200}$#D', $prefix))
            || $accessKey === '' || $secretKey === '') {
            throw new \InvalidArgumentException('Geçersiz S3 ayarları.');
        }

        return new self($name, [
            'destination' => BackupPlan::DESTINATION_S3,
            's3Endpoint' => $endpoint,
            's3Bucket' => $bucket,
            's3Region' => $region ?: 'us-east-1',
            's3AccessKey' => $accessKey,
            's3SecretKey' => $secretKey,
            's3PathPrefix' => $prefix !== '' ? $prefix : null,
        ]);
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function fingerprint(): string
    {
        return $this->fingerprint;
    }

    public function update(self $source): void
    {
        $this->name = $source->name;
        if ($this->fingerprint !== $source->fingerprint) {
            $this->settings = $source->settings;
            $this->fingerprint = $source->fingerprint;
            $this->checked = $this->reachable = null;
        }
    }

    public function destination(): string
    {
        return $this->settings['destination'];
    }

    public function setting(string $key): string|int|null
    {
        return $this->settings[$key] ?? null;
    }

    public function kind(): string
    {
        return strtoupper($this->settings['destination']);
    }

    public function host(): string
    {
        if ($this->destination() === 'drive') {
            return 'Google Drive';
        }

        return (string) ($this->settings['sftpHost'] ?? $this->settings['s3Bucket'] ?? '');
    }

    public function formValues(): array
    {
        return array_intersect_key($this->settings, array_flip([
            'sftpHost', 'sftpPort', 'sftpUser', 'sftpPath', 's3Endpoint', 's3Bucket', 's3Region', 's3PathPrefix',
        ]));
    }
}
