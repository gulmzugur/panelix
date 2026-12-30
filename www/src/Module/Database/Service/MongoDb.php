<?php

declare(strict_types=1);

namespace App\Module\Database\Service;

use App\Module\Database\Entity\Database;
use App\Module\Database\Entity\DatabaseServer;
use App\Module\Database\Entity\DatabaseUser;
use Symfony\Component\Process\Process;

class MongoDb
{
    public function createDatabase(DatabaseServer $server, Database $database): void
    {
        $this->run($server, $database->name(), <<<'JS'
            if (target.getCollectionNames().length) quit(1);
            target.createCollection("_panelix_init");
            JS);
    }

    public function deleteDatabase(DatabaseServer $server, Database $database): void
    {
        foreach ($database->users() as $member) {
            $this->deleteUser($server, $member);
        }

        $this->run($server, $database->name(), 'target.dropDatabase()');
    }

    public function createUser(DatabaseServer $server, DatabaseUser $member, Database $database): void
    {
        $this->run($server, $database->name(), <<<'JS'
            const roles = [{role: input.role, db: input.name}];
            if (input.create) {
                target.createUser({user: input.member, pwd: input.secret, roles});
            } else {
                target.updateUser(input.member, {pwd: input.secret, roles});
            }
            JS, [
                'create' => $member->id() === null,
                'member' => $member->user(),
                'secret' => $member->plain() ?? throw new \RuntimeException('Kullanıcı parolası okunamadı.'),
                'role' => $member->permissions() === DatabaseUser::PERMISSIONS_READ_ONLY ? 'read' : 'readWrite',
            ]);
    }

    public function deleteUser(DatabaseServer $server, DatabaseUser $member): void
    {
        $database = $member->database() ?? throw new \LogicException('Kullanıcı bir veritabanına bağlı olmalıdır.');
        $this->run($server, $database->name(), 'target.dropUser(input.member)', ['member' => $member->user()]);
    }

    public function size(DatabaseServer $server, string $name): int
    {
        return (int) $this->run($server, $name, 'print(target.stats().dataSize)');
    }

    private function run(DatabaseServer $server, string $name, string $operation, array $options = []): string
    {
        $host = $server->host();
        $port = $server->port();
        if (!$host || $port < 1 || $port > 65535 || !$server->user()) {
            throw new \RuntimeException('MongoDB sunucu bilgileri eksik veya geçersiz.');
        }

        // Send credentials through stdin so they never appear in the process arguments.
        $script = <<<'JS'
            const input = JSON.parse(require("fs").readFileSync(0, "utf8"));
            if (!db.getSiblingDB("admin").auth(input.user, input.password).ok) quit(1);
            const target = db.getSiblingDB(input.name);
            JS;
        $client = ['/usr/bin/mongosh'];
        if (in_array($host, ['127.0.0.1', 'localhost'], true) && $port === 27017 && is_file('/etc/systemd/system/mongod.service')
            && str_contains((string) file_get_contents('/etc/systemd/system/mongod.service'), 'Panelix managed')) {
            $client = ['/usr/bin/sudo', '-n', '/usr/bin/docker', 'exec', '-i', 'panelix-mongod', 'mongosh'];
        }
        $process = new Process([
            ...$client, '--quiet', '--norc', '--host', $host, '--port', (string) $port,
            '--eval', $script."\n".$operation,
        ]);
        $process->setInput(json_encode([
            'name' => $name,
            'user' => $server->user(),
            'password' => $server->plain() ?? throw new \RuntimeException('Sunucu parolası okunamadı.'),
        ] + $options, JSON_THROW_ON_ERROR));
        $process->setTimeout(30);
        if ($process->run() !== 0) {
            throw new \RuntimeException('MongoDB işlemi uygulanamadı.');
        }

        return trim($process->getOutput());
    }
}
