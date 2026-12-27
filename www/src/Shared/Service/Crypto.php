<?php

declare(strict_types=1);

namespace App\Shared\Service;

use Defuse\Crypto\Crypto as DefuseCrypto;

class Crypto
{
    public static function encrypt(string $text)
    {
        return DefuseCrypto::encryptWithPassword($text, self::secret(), false);
    }

    public static function decrypt(string $encryptedText)
    {
        return DefuseCrypto::decryptWithPassword($encryptedText, self::secret(), false);
    }

    public static function fingerprint(string $data): string
    {
        $secret = self::secret();
        if ($secret === '') {
            throw new \LogicException('APP_SECRET is required.');
        }

        return hash_hmac('sha256', $data, $secret);
    }

    private static function secret(): ?string
    {
        return $_ENV['APP_SECRET'] ?? '';
    }
}