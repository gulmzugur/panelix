<?php

declare(strict_types=1);

namespace App\Module\Database\Command;

use App\Module\Database\Entity\DatabaseServer;
use App\Shared\System\Command;

abstract class DumpCommand extends Command
{
    private ?string $credentials = null;
    private ?string $dumpFile = null;
    private ?string $database = null;
    private ?DatabaseServer $databaseServer = null;

    protected function credentials(): string
    {
        $server = $this->server();
        $password = $server->plain() ?? throw new \RuntimeException('Sunucu parolası okunamadı.');
        $file = tempnam(sys_get_temp_dir(), 'panelix_');
        if (false === $file) {
            throw new \RuntimeException('Geçici dosya oluşturulamadı.');
        }

        $this->credentials = $file;
        $content = "[client]\n";
        foreach (['user' => $server->user(), 'password' => $password, 'host' => $server->host(), 'port' => $server->port()] as $key => $value) {
            $content .= sprintf("%s=\"%s\"\n", $key, addcslashes((string) $value, "\\\"\r\n\t"));
        }
        if (!chmod($file, 0600) || strlen($content) !== file_put_contents($file, $content)) {
            throw new \RuntimeException('Geçici dosyaya yazılamadı.');
        }

        return $file;
    }

    public function cleanup(): void
    {
        if (null !== $this->credentials) {
            unlink($this->credentials);
            $this->credentials = null;
        }
    }

    public function setDumpFile(string $dumpFile): void
    {
        $this->dumpFile = $dumpFile;
    }

    public function dumpFile(): ?string
    {
        return $this->dumpFile;
    }

    public function setDatabase(string $database): void
    {
        $this->database = $database;
    }

    public function database(): ?string
    {
        return $this->database;
    }

    public function setDatabaseServer(DatabaseServer $databaseServer): void
    {
        $this->databaseServer = $databaseServer;
    }

    public function server(): ?DatabaseServer
    {
        return $this->databaseServer;
    }
}