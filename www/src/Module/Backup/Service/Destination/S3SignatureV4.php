<?php

declare(strict_types=1);

namespace App\Module\Backup\Service\Destination;

/**
 * AWS Signature Version 4 — S3 REST çağrıları için minimal imza üretici
 * Path-style URL (MinIO ve diğer S3-uyumlu hedeflerle uyumlu).
 *
 * Test doğrulaması: AWS dokümantasyonundaki "GET Object" örnek vektörüyle
 * (tests altında) doğrulanır.
 */
class S3SignatureV4
{
    /**
     * İstek imzasını üretir.
     *
     * @param array $headers ek imzalanacak header'lar (lowercase ad => değer;
     *                       host/x-amz-date/x-amz-content-sha256 otomatik eklenir)
     * @param array $query   canonical query parametreleri (ad => değer, sıralama otomatik)
     * @return array{url: string, headers: array<string, string>}
     */
    public static function sign(
        string $method,
        string $endpoint,
        string $bucket,
        string $key,
        string $region,
        string $accessKeyId,
        string $secretAccessKey,
        string $payloadHash,
        array $headers = [],
        array $query = [],
        ?string $amzDate = null
    ): array {
        $parts = parse_url($endpoint);

        if ($parts === false || !isset($parts['host'])) {
            throw new \InvalidArgumentException('Invalid S3 endpoint URL.');
        }

        $scheme = $parts['scheme'] ?? 'https';
        $host = $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        $basePath = rtrim($parts['path'] ?? '', '/');

        // ISO8601 basic format (yyyymmddThhmmssZ); null → şimdiki zaman
        $amzDate = $amzDate ?? gmdate('Ymd\THis\Z');
        $dateStamp = substr($amzDate, 0, 8);
        $pathStyleKey = self::uriEncode($key, false);
        // Bucket-düzeyi işlemlerde (key boş) takılan '/' olmasın
        $canonicalUri = rtrim($basePath . '/' . $bucket . '/' . $pathStyleKey, '/');

        if ($canonicalUri === '') {
            $canonicalUri = '/';
        }

        // Canonical query (RFC3986 encode + lexicographic sort)
        $queryParts = [];
        foreach ($query as $name => $value) {
            $queryParts[] = self::uriEncode((string)$name, true) . '=' . rawurlencode((string)$value);
        }
        sort($queryParts, SORT_STRING);
        $canonicalQuery = implode('&', $queryParts);

        $allHeaders = array_change_key_case($headers, CASE_LOWER);
        $allHeaders['host'] = $host;
        $allHeaders['x-amz-content-sha256'] = $payloadHash;
        $allHeaders['x-amz-date'] = $amzDate;

        ksort($allHeaders);

        $canonicalHeaders = '';
        $signedHeaderNames = [];

        foreach ($allHeaders as $name => $value) {
            $canonicalHeaders .= strtolower($name) . ':' . trim((string)$value) . "\n";
            $signedHeaderNames[] = strtolower($name);
        }

        $signedHeaders = implode(';', $signedHeaderNames);

        $canonicalRequest = implode("\n", [
            strtoupper($method),
            $canonicalUri,
            $canonicalQuery,
            $canonicalHeaders,
            $signedHeaders,
            $payloadHash,
        ]);

        $scope = implode('/', [$dateStamp, $region, 's3', 'aws4_request']);
        $stringToSign = implode("\n", [
            'AWS4-HMAC-SHA256',
            $amzDate,
            $scope,
            hash('sha256', $canonicalRequest),
        ]);

        $signingKey = self::hmac('AWS4' . $secretAccessKey, $dateStamp);
        $signingKey = self::hmac($signingKey, $region);
        $signingKey = self::hmac($signingKey, 's3');
        $signingKey = self::hmac($signingKey, 'aws4_request');

        $signature = bin2hex(self::hmac($signingKey, $stringToSign));

        $url = sprintf('%s://%s%s', $scheme, $host, $canonicalUri);

        if ($canonicalQuery !== '') {
            $url .= '?' . $canonicalQuery;
        }

        $outHeaders = $allHeaders;
        $outHeaders['Authorization'] = sprintf(
            'AWS4-HMAC-SHA256 Credential=%s/%s, SignedHeaders=%s, Signature=%s',
            $accessKeyId,
            $scope,
            $signedHeaders,
            $signature
        );

        return ['url' => $url, 'headers' => $outHeaders];
    }

    /**
     * AWS URI encoding: RFC3986, '/' korunur (path) ya da encode edilir (query).
     */
    public static function uriEncode(string $value, bool $encodeSlash): string
    {
        $encoded = str_replace(['%2B', '%7E'], ['+', '~'], rawurlencode($value));

        if (!$encodeSlash) {
            $encoded = str_replace('%2F', '/', $encoded);
        }

        return $encoded;
    }

    private static function hmac(string $key, string $data): string
    {
        return hash_hmac('sha256', $data, $key, true);
    }
}
