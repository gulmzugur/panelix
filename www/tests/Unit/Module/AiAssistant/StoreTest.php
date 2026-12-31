<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\AiAssistant;

use App\Module\AiAssistant\Chat\Store;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261230110000;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class StoreTest extends TestCase
{
    public function testPrivateHistoryAndKeys(): void
    {
        require_once dirname(__DIR__, 4).'/migrations/Version20261230110000.php';
        $config = new \Doctrine\DBAL\Configuration();
        $config->setSchemaManagerFactory(new \Doctrine\DBAL\Schema\DefaultSchemaManagerFactory());
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config);
        foreach (['account', 'account_user', 'user'] as $table) {
            $db->executeStatement("CREATE TABLE $table (uuid TEXT)");
        }
        $migration = new Version20261230110000($db, new NullLogger());
        $migration->up(new Schema());
        foreach ($migration->getSql() as $query) {
            $db->executeStatement($query->getStatement());
        }
        require_once dirname(__DIR__, 4).'/migrations/Version20261230120000.php';
        $usage = new \DoctrineMigrations\Version20261230120000($db, new NullLogger());
        $usage->up(new Schema());
        foreach ($usage->getSql() as $query) {
            $db->executeStatement($query->getStatement());
        }
        $secret = $_ENV['APP_SECRET'];
        $_ENV['APP_SECRET'] = bin2hex(random_bytes(32));
        try {
            $store = new Store($db);
            $a = str_repeat('a', 36).':user';
            $provider = $store->connect($a, 'Codex', 'model', 'label', ['key' => 'sensitive-key', 'url' => '']);
            $messages = [['role' => 'user', 'content' => 'sensitive-text']];
            $chat = $store->save($a, $provider, '', 0, $messages);
            self::assertSame('sensitive-key', $store->provider($a, $provider)['key']);
            self::assertSame('sensitive-text', $store->chats($a)[0]['title']);
            self::assertSame($messages, $store->chat($a, $chat)['history']);
            foreach (['ai_provider', 'ai_chat'] as $table) {
                self::assertStringNotContainsString('sensitive-', json_encode($db->fetchAllAssociative("SELECT * FROM $table")));
            }
            foreach (['root:someone', str_repeat('b', 36).':user', $a.'2'] as $b) {
                self::assertSame([], $store->providers($b));
                self::assertSame([], $store->chats($b));
                foreach ([fn () => $store->provider($b, $provider), fn () => $store->chat($b, $chat),
                    fn () => $store->delete($b, $chat, false), fn () => $store->delete($b, $provider, true),
                    fn () => $store->save($b, $provider, $chat, 1, $messages)] as $call) {
                    try {
                        $call();
                        self::fail('Unauthorized access');
                    } catch (NotFoundHttpException|\DomainException) {
                        self::assertSame(1, $store->chat($a, $chat)['revision']);
                    }
                }
            }
            $store->rotate($a, $provider, 'new-key');
            self::assertSame('new-key', $store->provider($a, $provider)['key']);
            $store->save($a, $provider, $chat, 1, $messages);
            self::assertSame(2, $store->chat($a, $chat)['revision']);
            $db->insert('account_user', ['uuid' => 'user']);
            $db->delete('account_user', ['uuid' => 'user']);
            self::assertSame([], $store->providers($a));
            self::assertSame([], $store->chats($a));
        } finally {
            $_ENV['APP_SECRET'] = $secret;
        }
    }
}
