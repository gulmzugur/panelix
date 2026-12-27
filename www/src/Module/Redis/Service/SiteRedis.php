<?php

declare(strict_types=1);

namespace App\Module\Redis\Service;

use App\Module\Redis\Entity\RedisProfile;
use App\Module\Site\Entity\Domain;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\InputBag;

final class SiteRedis
{
    public function __construct(#[Autowire('%kernel.secret%')] private readonly string $secret)
    {
    }

    private function key(Domain $domain): string
    {
        if ($this->secret === '' || !extension_loaded('sodium')) {
            throw new \RuntimeException('Redis şifreleri için Sodium ve panel anahtarı gereklidir.');
        }

        return hash_hkdf('sha256', $this->secret, SODIUM_CRYPTO_SECRETBOX_KEYBYTES, 'redis-profile/'.$domain->id());
    }

    public function protect(Domain $domain, #[\SensitiveParameter] string $password): string
    {
        $key = $this->key($domain);
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return base64_encode($nonce.sodium_crypto_secretbox($password, $nonce, $key));
    }

    public function configure(RedisProfile $profile, InputBag $data): void
    {
        $name = trim($data->getString('name'));
        $user = trim($data->getString('user'));
        $db = RedisClient::index($data->getString('db'));
        $password = $data->getString('password');
        $clear = $data->getBoolean('clearPassword');

        if (!preg_match('/^[\p{L}\p{N}_. -]{1,80}$/uD', $name) || !preg_match('/^[\w.@-]{1,80}$/D', $user)
            || $data->getString('host') !== '127.0.0.1' || $data->getString('port') !== '6379'
            || ($password !== '' && ($clear || mb_strlen($password) < 8 || mb_strlen($password) > 240))) {
            throw new \InvalidArgumentException('Redis bağlantı bilgileri geçersiz.');
        }

        $credential = $clear ? null : $profile->credential();
        if ($password !== '') {
            $credential = $this->protect($profile->domain(), $password);
        } elseif (($credential === null && $user !== 'default')
            || ($credential !== null && $user !== $profile->username())) {
            throw new \DomainException('ACL kullanıcı adı için yeni şifre girin.');
        }

        $profile->configure($name, $user, $db, $credential);
    }

    public function test(Domain $domain, RedisProfile $profile): bool
    {
        if ($domain !== $profile->domain()) {
            return false;
        }

        $password = null;
        if ($profile->credential() !== null) {
            $key = $this->key($domain);
            $raw = base64_decode($profile->credential(), true);
            $length = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
            if ($raw === false || strlen($raw) < $length + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
                return false;
            }
            $password = sodium_crypto_secretbox_open(substr($raw, $length), substr($raw, 0, $length), $key);
            if ($password === false) {
                return false;
            }
        }

        try {
            $client = RedisClient::connect($profile->databaseIndex(), $profile->username(), $password);
            try {
                return in_array($client->ping(), [true, 'PONG', '+PONG'], true);
            } finally {
                $client->close();
            }
        } catch (\RedisException|\ErrorException|\RuntimeException) {
            return false;
        }
    }
}
