<?php

declare(strict_types=1);

// Standalone verifier: the privileged updater must not load a writable application.
final class PanelixFeed
{
    public const SOURCES = [
        'https://panelix.dev/releases/stable.json',
        'https://github.com/gulmzugur/panelix/releases/latest/download/stable.json',
    ];

    public static function verify(string $json): array
    {
        $entry = json_decode($json, true, 8, JSON_THROW_ON_ERROR);
        $version = $entry['version'] ?? '';
        $hash = $entry['sha256'] ?? '';
        $signature = base64_decode($entry['signature'] ?? '', true);
        $public = base64_decode(trim(file_get_contents(__DIR__.'/publisher.pub')), true);
        if (!is_string($version) || !preg_match('/^(?:0|[1-9]\d{0,5})(?:\.(?:0|[1-9]\d{0,5})){2}$/D', $version)
            || !is_string($hash) || !preg_match('/^[a-f0-9]{64}$/D', $hash)
            || !$signature || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES
            || !sodium_crypto_sign_verify_detached($signature, "panelix-stable\n$version\n$hash\n", $public)) {
            throw new RuntimeException('Invalid release signature or version');
        }

        return ['version' => $version, 'sha256' => $hash];
    }

    public static function latest(): array
    {
        $latest = null;
        foreach (self::SOURCES as $url) {
            try {
                $entry = self::verify(self::fetch($url));
            } catch (JsonException | RuntimeException | TypeError) {
                continue;
            }
            if (!$latest || version_compare($entry['version'], $latest['version'], '>')) {
                $latest = $entry;
            } elseif ($entry['version'] === $latest['version'] && $entry['sha256'] !== $latest['sha256']) {
                throw new RuntimeException('Conflicting signed releases');
            }
        }

        return $latest ?? throw new RuntimeException('No signed stable release available');
    }

    private static function fetch(string $url): string
    {
        $curl = curl_init($url);
        $body = '';
        if (defined('CURLOPT_REDIR_PROTOCOLS_STR')) {
            curl_setopt($curl, CURLOPT_REDIR_PROTOCOLS_STR, 'https');
        } else {
            curl_setopt($curl, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTPS);
        }
        curl_setopt_array($curl, [
            CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 7, CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 4, CURLOPT_FAILONERROR => true,
            CURLOPT_USERAGENT => 'Panelix/ReleaseChecker',
            CURLOPT_WRITEFUNCTION => static function ($handle, string $part) use (&$body): int {
                if (strlen($body) + strlen($part) > 8192) {
                    return 0;
                }
                $body .= $part;
                return strlen($part);
            },
        ]);
        if (!curl_exec($curl) || curl_getinfo($curl, CURLINFO_HTTP_CODE) !== 200) {
            throw new RuntimeException('Release source unavailable');
        }

        return $body;
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    $release = isset($argv[1]) ? PanelixFeed::verify(file_get_contents($argv[1])) : PanelixFeed::latest();
    echo $release['version'].' '.$release['sha256'].PHP_EOL;
}
