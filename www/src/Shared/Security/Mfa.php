<?php

declare(strict_types=1);

namespace App\Shared\Security;

/**
 * TOTP (2FA) implementasyonu — RFC 6238.
 * MFA doğrulama işlemleri.
 */
class Mfa
{
    public function generate(int $length = 32): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

        $secret = '';
        for ($i = 0; $i < $length; $i++) {
            $secret .= $alphabet[random_int(0, 31)];
        }

        return $secret;
    }

    public function verify(string $secret, string $code, int $window = 1): bool
    {
        $code = trim($code);

        if (!preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        $timeSlice = floor(time() / 30);

        for ($i = -$window; $i <= $window; $i++) {
            $calculatedCode = $this->code($secret, $timeSlice + $i);

            if (hash_equals($calculatedCode, $code)) {
                return true;
            }
        }

        return false;
    }

    public function code(string $secret, $timeSlice = null): string
    {
        if ($timeSlice === null) {
            $timeSlice = floor(time() / 30);
        }

        $secretKey = $this->base32Decode($secret);

        $time = pack('N', 0);
        $time .= pack('N', $timeSlice);

        $hash = hash_hmac('SHA1', $time, $secretKey, true);
        $offset = ord(substr($hash, -1)) & 0x0F;

        $hashPart = substr($hash, $offset, 4);

        $value = 0;
        for ($i = 0; $i < 4; $i++) {
            $value <<= 8;
            $value |= ord($hashPart[$i]);
        }

        $value &= 0x7FFFFFFF;
        $value %= 1000000;

        return str_pad((string)$value, 6, '0', STR_PAD_LEFT);
    }

    /**
     * otpauth:// URI — QR kod için.
     */
    public function provisioningUri(string $secret, string $email, string $issuer = 'Panelix'): string
    {
        return sprintf(
            'otpauth://totp/%s:%s?secret=%s&issuer=%s',
            rawurlencode($issuer),
            rawurlencode($email),
            $secret,
            rawurlencode($issuer)
        );
    }

    private function base32Decode(string $b32): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $b32 = strtoupper(preg_replace('/[^A-Z2-7]/i', '', $b32));

        $l = strlen($b32);
        $n = 0;
        $j = 0;
        $binary = '';

        for ($i = 0; $i < $l; $i++) {
            $n = $n << 5;
            $n = $n + strpos($alphabet, $b32[$i]);
            $j += 5;

            if ($j >= 8) {
                $j -= 8;
                $binary .= chr(($n & (0xFF << $j)) >> $j);
            }
        }

        return $binary;
    }
}