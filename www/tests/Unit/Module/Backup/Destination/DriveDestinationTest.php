<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Backup\Destination;

use App\Module\Account\Entity\Account;
use App\Module\Backup\Entity\BackupPlan;
use App\Module\Backup\Entity\BackupTarget;
use App\Module\Backup\Service\Destination\DriveDestination;
use App\Module\Panel\Entity\Config;
use App\Module\Panel\Service\ExternalConnections;
use App\Module\Panel\Service\Settings;
use App\Module\Site\Entity\Domain;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class DriveDestinationTest extends TestCase
{
    public function testDriveFolderCredentialsUploadAndRetention(): void
    {
        $rows = [];
        $repo = $this->createMock(EntityRepository::class);
        $repo->method('findBy')->willReturnCallback(static function ($criteria) use (&$rows) {
            return array_intersect_key($rows, array_flip($criteria['configKey']));
        });
        $repo->method('findOneBy')->willReturnCallback(static function ($criteria) use (&$rows) {
            return $rows[($criteria['configKey'] ?? $criteria['fingerprint'])] ?? null;
        });
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repo);
        $em->method('persist')->willReturnCallback(static function ($object) use (&$rows) {
            $rows[$object instanceof Config ? $object->configKey() : $object->fingerprint()] = $object;
        });
        $plan = new BackupPlan();
        $site = new Domain();
        $site->setAccount(new Account());
        $scope = $plan->uuid().':'.$site->account()->uuid().':'.$site->uuid();
        $requests = [];
        $http = new MockHttpClient(function ($method, $url, $options) use (&$requests, $scope) {
            $requests[] = [$method, $url];
            if (str_contains($url, 'oauth2.googleapis.com')) {
                self::assertStringContainsString('refresh_token=fixture', $options['body']);
                return new MockResponse('{"access_token":"test-value"}');
            }
            if (str_contains($url, '/files/test-folder')) {
                return new MockResponse('{"mimeType":"application/vnd.google-apps.folder","trashed":false,"capabilities":{"canAddChildren":true}}');
            }
            if ($method === 'POST') {
                self::assertSame($scope, json_decode($options['body'], true)['appProperties']['panelixBackup']);
                self::assertSame(['test-folder'], json_decode($options['body'], true)['parents']);
                return new MockResponse('', ['response_headers' => ['Location: https://www.googleapis.com/upload/drive/v3/files?upload_id=fixture']]);
            }
            if ($method === 'PUT') {
                self::assertSame('archive', $options['body']);
                return new MockResponse(json_encode(['id' => 'latest', 'size' => '7', 'md5Checksum' => md5('archive')]));
            }
            if ($method === 'GET') {
                self::assertStringContainsString("value='$scope'", urldecode($url));
                return new MockResponse('{"files":[{"id":"latest"},{"id":"old"}]}');
            }
            self::assertSame('PATCH', $method);
            self::assertStringContainsString('/files/old?', $url);
            self::assertTrue(json_decode($options['body'], true)['trashed']);
            return new MockResponse('{}');
        });
        $connections = new ExternalConnections($em, new Settings($em), $http, 'isolated-secret');
        $connections->configure('drive', 'Archive', 'test-folder',
            '{"client_id":"client","client_secret":"secret","refresh_token":"fixture"}');
        self::assertSame('Archive', $connections->labels()['drive']);
        self::assertStringNotContainsString('fixture', $rows['integration_drive']->configValue());
        $plan->setTarget($rows[BackupTarget::drive('Archive')->fingerprint()]);
        self::assertSame('drive', $plan->destination());
        $plan->setKeepRemote(1);
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, 'archive');
        rewind($stream);
        (new DriveDestination($connections, $http))->send($stream, 7, 'fixture.tar.gz', $plan, $site);
        fclose($stream);
        self::assertCount(8, $requests);
    }
}
