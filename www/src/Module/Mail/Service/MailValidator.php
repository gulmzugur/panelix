<?php

declare(strict_types=1);

namespace App\Module\Mail\Service;

/**
 * Mail input doğrulama.
 */
class MailValidator
{
    public const PATTERN_DOMAIN = '/^[a-zA-Z0-9]([a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?(\.[a-zA-Z0-9]([a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?)+$/D';
    public const PATTERN_LOCAL_PART = '/^[a-zA-Z0-9]([a-zA-Z0-9._+=-]{0,62}[a-zA-Z0-9])?$/D';
    public const PATTERN_EMAIL = '/^[a-zA-Z0-9._%+=-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/D';

    public static function validDomain(string $domain): bool
    {
        return strlen($domain) <= 253
            && !str_contains($domain, '..')
            && preg_match(self::PATTERN_DOMAIN, $domain) === 1;
    }

    public static function validLocalPart(string $localPart): bool
    {
        return strlen($localPart) <= 64
            && !str_contains($localPart, '..')
            && preg_match(self::PATTERN_LOCAL_PART, $localPart) === 1;
    }

    public static function validEmail(string $email): bool
    {
        if (strlen($email) > 254 || !preg_match(self::PATTERN_EMAIL, $email)) {
            return false;
        }

        $parts = explode('@', $email);

        return self::validLocalPart($parts[0]) && self::validDomain($parts[1]);
    }
}