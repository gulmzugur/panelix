<?php

declare(strict_types=1);

namespace App\Module\Mail\Service;

/**
 * Dovecot BLF-CRYPT uyumlu parola üretimi.
 * {BLF-CRYPT}$2y$... byte-identical doveadm pw -s BLF-CRYPT çıktısına;
 * plaintext process listesine hiç düşmez.
 */
class MailPasswordHasher
{
    public const SCHEME_PREFIX = '{BLF-CRYPT}';

    public function hash(#[\SensitiveParameter] string $plainPassword): string
    {
        return self::SCHEME_PREFIX . password_hash($plainPassword, PASSWORD_BCRYPT);
    }

    public function verify(#[\SensitiveParameter] string $plainPassword, string $hash): bool
    {
        $bareHash = $this->stripScheme($hash);

        if ($bareHash === null) {
            return false;
        }

        return password_verify($plainPassword, $bareHash);
    }

    public function hashed(string $value): bool
    {
        return strpos($value, self::SCHEME_PREFIX) === 0;
    }

    private function stripScheme(string $hash): ?string
    {
        if (!$this->hashed($hash)) {
            return null;
        }

        return substr($hash, strlen(self::SCHEME_PREFIX));
    }
}