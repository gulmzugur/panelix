<?php

declare(strict_types=1);

/** Atomically claim a short-lived ticket. Invalid site claims must never open a server shell. */
function consume(string $token, string $tokens, bool $allowNotifications = false): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/D', $token)) {
        return null;
    }
    $file = $tokens.'/'.hash('sha256', $token).'.json';
    $claimed = $file.'.claimed';
    if (!@rename($file, $claimed)) {
        return null;
    }
    $data = json_decode((string) file_get_contents($claimed), true);
    @unlink($claimed);
    if (!is_array($data) || ($data['exp'] ?? 0) <= time() || empty($data['email'])
        || !is_array($data['roles'] ?? null) || !array_intersect($data['roles'], ($data['scope'] ?? '') === 'site'
            ? ['ROLE_ADMIN', 'ROLE_SUPER_ADMIN', 'ROLE_ACCOUNT_OWNER', 'ROLE_ACCOUNT_ADMIN'] : ['ROLE_ADMIN', 'ROLE_SUPER_ADMIN'])) {
        return null;
    }
    if ($allowNotifications && ($data['scope'] ?? '') === 'notifications') {
        return ['scope' => 'notifications', 'email' => $data['email']];
    }
    if (($data['scope'] ?? '') === 'site') {
        if (!preg_match('/^[a-z_][a-z0-9_-]{0,31}$/D', $data['siteUser'] ?? '') || $data['siteUser'] === 'root'
            || !preg_match('~^/home/[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+(?:\.[a-zA-Z0-9_-]+)*){0,2}$~D', $data['home'] ?? '')
            || (basename($data['home']) !== $data['siteUser'] && (!function_exists('posix_getpwnam')
                || (posix_getpwnam($data['siteUser'])['dir'] ?? null) !== $data['home']))) {
            return null;
        }
    } elseif (($data['scope'] ?? '') !== 'server' || isset($data['siteUser']) || isset($data['home'])) {
        return null;
    }

    return $data;
}
