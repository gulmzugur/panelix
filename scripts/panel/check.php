<?php

declare(strict_types=1);

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__, 2).'/www/vendor/autoload.php';
(new Dotenv())->bootEnv(dirname(__DIR__, 2).'/www/.env');

$errors = [];
foreach (['pdo_sqlite', 'intl', 'mbstring', 'curl', 'dom', 'sodium', 'redis'] as $extension) {
    if (!extension_loaded($extension)) {
        $errors[] = 'Missing PHP extension '.$extension;
    }
}
if (($_SERVER['APP_ENV'] ?? null) !== 'prod' || ($_SERVER['APP_DEBUG'] ?? '1') !== '0') {
    $errors[] = 'Production requires APP_ENV=prod and APP_DEBUG=0.';
}
if (empty($_SERVER['APP_SECRET'])) {
    $errors[] = 'A persistent APP_SECRET is required.';
}
if (($_SERVER['DATABASE_URL'] ?? '') !== 'sqlite:////opt/panelix/data/panelix.sqlite3') {
    $errors[] = 'Database path differs from the SQLite file used by the installer and snapshot.';
}
foreach ($errors as $message) {
    fwrite(STDERR, $message.PHP_EOL);
}
if ($errors) {
    exit(1);
}
if (!str_starts_with($_SERVER['DEFAULT_URI'] ?? '', 'https://')
    || !($_SERVER['MAILER_DSN'] ?? '') || str_starts_with($_SERVER['MAILER_DSN'], 'null:')) {
    fwrite(STDERR, "Password recovery needs HTTPS DEFAULT_URI and a working MAILER_DSN.\n");
}
