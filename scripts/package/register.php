<?php

declare(strict_types=1);

use App\Module\Database\Entity\DatabaseServer;
use Symfony\Component\Dotenv\Dotenv;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
chdir('/opt/panelix/www');
require 'vendor/autoload.php';
(new Dotenv())->bootEnv('.env');
$kernel = new App\Kernel('prod', false);
$kernel->boot();
$em = $kernel->getContainer()->get('doctrine')->getManager();
$repo = $em->getRepository(DatabaseServer::class);
while (($row = fgets(STDIN)) !== false) {
    $fields = explode(' ', rtrim($row, "\r\n"), 5);
    if (count($fields) !== 5 || !ctype_digit($fields[1])) {
        throw new RuntimeException('Invalid database record.');
    }
    [$engine, $port, $user, $version, $secret] = $fields;
    if ($secret === '') {
        throw new RuntimeException('Missing database credential.');
    }
    if ($repo->findOneBy(['host' => '127.0.0.1', 'port' => (int) $port])) {
        continue;
    }
    $server = new DatabaseServer();
    $server->setEngine($engine);
    $server->setHost('127.0.0.1');
    $server->setPort((int) $port);
    $server->setUserName($user);
    $server->setPassword($secret);
    $server->setVersion($version);
    $server->setIsActive(true);
    $server->setIsDefault($engine === DatabaseServer::ENGINE_MYSQL && !$repo->count(['isDefault' => true]));
    $em->persist($server);
}
$em->flush();
