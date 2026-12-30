<?php

declare(strict_types=1);

namespace App\Module\Database\Service;

use App\Module\Account\Service\Accounts;
use App\Module\Database\Entity\Database;
use App\Module\Database\Entity\DatabaseServer;
use App\Module\Database\Entity\DatabaseUser;
use App\Module\Site\Entity\Domain;
use App\Shared\Database\Uuid;
use Doctrine\ORM\EntityManagerInterface;

final class Databases
{
    public function __construct(
        private readonly EntityManagerInterface $entities,
        private readonly Accounts $accounts,
        private readonly MySql $mySql,
        private readonly PostgreSql $postgreSql,
        private readonly MongoDb $mongoDb,
    ) {
    }

    public function site(string $account, string $domain): Domain
    {
        return $this->accounts->site($account, $domain);
    }

    public function find(Domain $site, string $uuid): ?Database
    {
        $uuid = Uuid::parse($uuid);
        if ($uuid === null) {
            return null;
        }

        return $this->entities->getRepository(Database::class)->findOneBy([
            'domain' => $site,
            'uuid' => $uuid,
        ]);
    }

    public function member(string $name, string $password, string $permissions = DatabaseUser::PERMISSIONS_READ_WRITE): DatabaseUser
    {
        if (!preg_match(DatabaseUser::PATTERN, $name) || strlen($password) < 12
            || !in_array($permissions, [DatabaseUser::PERMISSIONS_READ_WRITE, DatabaseUser::PERMISSIONS_READ_ONLY], true)
            || $this->entities->getRepository(DatabaseUser::class)->findOneBy(['userName' => $name])) {
            throw new \InvalidArgumentException('Kullanıcı adı, parola veya izin geçersiz.');
        }

        $member = new DatabaseUser();
        $member->setUserName($name);
        $member->setPassword($password);
        $member->setPermissions($permissions);

        return $member;
    }

    public function create(Domain $site, string $name, string $type, ?DatabaseUser $member): Database
    {
        $account = $site->account() ?? throw new \LogicException('Site bir hesaba bağlı olmalıdır.');
        if (!$account->active()) {
            throw new \DomainException('Askıdaki hesap için veritabanı oluşturulamaz.');
        }

        if ($account->maxDatabases() > 0) {
            $count = $this->entities->createQueryBuilder()
                ->select('COUNT(db.id)')->from(Database::class, 'db')
                ->join('db.domain', 'd')->where('d.account = :account')->setParameter('account', $account)
                ->getQuery()->getSingleScalarResult();
            if ($count >= $account->maxDatabases()) {
                throw new \DomainException('Veritabanı kotası doldu.');
            }
        }

        if (!preg_match(Database::PATTERN, $name)
            || $this->entities->getRepository(Database::class)->findOneBy(['name' => $name])) {
            throw new \InvalidArgumentException('Geçersiz veya kullanımda olan veritabanı adı.');
        }

        $server = $this->findServer($type);
        $database = new Database();
        $database->setName($name);
        $database->setType($type);
        $database->setDomain($site);
        $database->setDatabaseServer($server);

        $manager = $this->manager($server);
        $manager->createDatabase($server, $database);
        if (null !== $member) {
            $database->addUser($member);
            $manager->createUser($server, $member, $database);
        }
        $this->entities->persist($database);
        $this->entities->flush();

        return $database;
    }

    public function optimize(Database $database): string
    {
        $server = $database->server();
        $name = (string) $database->name();
        if (!$database->domain()?->account()?->active() || !$server?->active()
            || !preg_match(Database::PATTERN, $name)) {
            throw new \DomainException('Etkin bir hesap ve veritabanı sunucusu gereklidir.');
        }

        $manager = $this->manager($server);
        if ($manager instanceof MongoDb) {
            throw new \DomainException('Bu veritabanı türü için istatistik yenileme desteklenmiyor.');
        }

        try {
            return $manager->optimize($server, $name)
                ? 'Sorgu planlayıcısının tablo istatistikleri yenilendi.'
                : 'İstatistikleri yenilenecek tablo bulunamadı.';
        } catch (\Exception $error) {
            throw new \RuntimeException('Veritabanı istatistikleri yenilenemedi.', 0, $error);
        }
    }

    public function delete(Database $database): void
    {
        $server = $database->server();
        if (!$server?->active()) {
            throw new \RuntimeException('Etkin veritabanı sunucusu bulunamadı.');
        }

        $this->manager($server)->deleteDatabase($server, $database);
        $this->entities->remove($database);
        $this->entities->flush();
    }

    private function findServer(string $type): DatabaseServer
    {
        $engineMap = [
            Database::TYPE_MARIADB => [DatabaseServer::ENGINE_MARIADB],
            Database::TYPE_MYSQL => [DatabaseServer::ENGINE_MYSQL, DatabaseServer::ENGINE_MARIADB],
            Database::TYPE_POSTGRESQL => [DatabaseServer::ENGINE_POSTGRESQL],
            Database::TYPE_MONGODB => [DatabaseServer::ENGINE_MONGODB],
        ];

        $repository = $this->entities->getRepository(DatabaseServer::class);
        $engines = $engineMap[$type] ?? throw new \InvalidArgumentException('Geçersiz veritabanı türü.');

        return $repository->findOneBy(
            ['engine' => $engines, 'isActive' => true],
            ['isDefault' => 'DESC', 'id' => 'ASC'],
        ) ?? throw new \RuntimeException(sprintf('Etkin %s sunucusu bulunamadı.', $type));
    }

    public function manager(DatabaseServer $databaseServer): MySql|PostgreSql|MongoDb
    {
        return match ($databaseServer->engine()) {
            DatabaseServer::ENGINE_POSTGRESQL => $this->postgreSql,
            DatabaseServer::ENGINE_MONGODB => $this->mongoDb,
            DatabaseServer::ENGINE_MYSQL, DatabaseServer::ENGINE_MARIADB => $this->mySql,
            default => throw new \RuntimeException('Desteklenmeyen veritabanı sunucusu.'),
        };
    }
}
