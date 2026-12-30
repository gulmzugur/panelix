<?php

declare(strict_types=1);

// Run only on the publisher workstation. The private key never enters the archive.
if (PHP_SAPI !== 'cli' || count($argv) !== 3) {
    fwrite(STDERR, "Usage: php sign.php init|sign /private/path/to/release.key\n");
    exit(64);
}
umask(0077);
$key = $argv[2];
if ($argv[1] === 'init') {
    if (file_exists(__DIR__.'/publisher.pub') || file_exists($key)) {
        throw new RuntimeException('Key already exists.');
    }
    $pair = sodium_crypto_sign_keypair();
    if (!file_put_contents($key, sodium_crypto_sign_secretkey($pair))) {
        throw new RuntimeException('Cannot store key');
    }
    if (!file_put_contents(__DIR__.'/publisher.pub', base64_encode(sodium_crypto_sign_publickey($pair))."\n")) {
        throw new RuntimeException('Cannot store public key');
    }
    exit;
}
if ($argv[1] !== 'sign') {
    exit(1);
}
require __DIR__.'/feed.php';
$dir = dirname(__DIR__, 2).'/www/var/release';
$package = $dir.'/panelix.tar.gz';
$archive = new PharData($package);
if (!preg_match('/^APP_VERSION=(\d+\.\d+\.\d+)\r?$/m', $archive['panelix/www/.env']->getContent(), $match)) {
    throw new RuntimeException('No stable version in package.');
}
$version = $match[1];
$sha256 = hash_file('sha256', $package);
$signature = base64_encode(sodium_crypto_sign_detached("panelix-stable\n$version\n$sha256\n", file_get_contents($key)));
$json = json_encode(compact('version', 'sha256', 'signature'), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
PanelixFeed::verify($json);
if (!file_put_contents($dir.'/stable.json', $json."\n", LOCK_EX)) {
    throw new RuntimeException('Cannot store release signature');
}
