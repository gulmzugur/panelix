<?php

declare(strict_types=1);

namespace App\Module\Database\Controller\Web;

use App\Module\Account\Entity\Account;
use App\Module\Database\Entity\Database;
use App\Module\Database\Entity\DatabaseServer;
use App\Module\Database\Entity\DatabaseUser;
use App\Module\Database\Service\Databases;
use App\Module\Database\Service\Installer;
use App\Module\Panel\Service\EventQueue;
use App\Module\Panel\Service\ModuleDirectory;
use App\Module\Site\Entity\Domain;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Veritabanı yönetimi.
 * phpMyAdmin signon: session'a kimlik yazılır, /phpmyadmin/login.php'ye yönlenilir.
 */
final class DatabaseController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Databases $databases,
        private readonly Installer $installer,
    ) {
    }

    // -------------------------------------------------------------------------
    // Listeleme
    // -------------------------------------------------------------------------

    public function index(Request $request, ModuleDirectory $directory, ?Account $owner = null): Response
    {
        if (null === $owner && $request->query->get('view') !== 'details') {
            return $this->render('web/Panel/directory.html.twig', [
                'heading' => 'Veritabanları',
                'description' => 'Devam etmek için bir hesap seçin.',
                'management' => 'Tüm veritabanları',
                'target' => 'panelix_account_databases',
                'accounts' => $directory->accounts(),
            ]);
        }

        $query = $this->entityManager->createQueryBuilder()->select('db', 'd', 'u', 's')
            ->from(Database::class, 'db')->leftJoin('db.domain', 'd')
            ->leftJoin('db.users', 'u')->leftJoin('db.databaseServer', 's')->orderBy('db.name', 'ASC');
        if (null !== $owner) {
            $query->where('d.account = :account')->setParameter('account', $owner);
        }
        return $this->render('web/Database/index.html.twig', [
            'account' => $owner,
            'databases' => $query->getQuery()->getResult(),
            'phpMyAdminInstalled' => $owner === null && $this->installer->installed(),
        ]);
    }

    public function databases(Domain $site): Response
    {
        return $this->render('web/Domain/databases.html.twig', [
            'databases' => $site->databases(),
            'scopeDomain' => $site,
            'phpMyAdminInstalled' => $this->installer->installed(),
        ]);
    }

    // -------------------------------------------------------------------------
    // CRUD
    // -------------------------------------------------------------------------

    public function newDatabase(Request $request, Domain $site): Response
    {
        $domain = $site->getDomainName();
        if (!$request->isMethod('POST')) {
            return new JsonResponse([
                'types' => [Database::TYPE_MYSQL, Database::TYPE_MARIADB, Database::TYPE_POSTGRESQL, Database::TYPE_MONGODB],
                'servers' => $this->serializeServers(),
            ]);
        }

        $this->checkWrite($request);
        $name = $request->request->getString('databaseName');
        $type = $request->request->getString('type', Database::TYPE_MYSQL);
        $member = '' !== $request->request->getString('databaseUserName') ? $this->registration($request) : null;

        try {
            $database = $this->databases->create($site, $name, $type, $member);
        } catch (\InvalidArgumentException $error) {
            throw new BadRequestHttpException($error->getMessage(), $error);
        } catch (\DomainException $error) {
            $this->addFlash('danger', $error->getMessage());

            return $this->listing($site);
        } catch (\Exception) {
            $this->addFlash('danger', 'Veritabanı işlemi uygulanamadı.');

            return $this->listing($site);
        }

        EventQueue::addEvent(EventQueue::EVENT_DATABASE_ADD, $this->getUser(), [
            'uuid' => $database->uuid(),
            'domainName' => $domain,
            'databaseName' => $name,
        ]);
        $this->addFlash('success', 'Veritabanı oluşturuldu.');

        return $this->listing($site);
    }

    public function optimize(Request $request, Domain $site, string $database): Response
    {
        $this->checkWrite($request);
        $record = $this->database($site, $database);
        try {
            $this->addFlash('success', $this->databases->optimize($record));
        } catch (\DomainException|\RuntimeException $error) {
            $this->addFlash('danger', $error->getMessage());
        }

        return $this->listing($site);
    }

    public function deleteDatabase(Request $request, Domain $site, string $database): Response
    {
        $db = $this->database($site, $database);
        $this->checkWrite($request);
        if ($request->request->get('confirm') !== $db->name()) {
            throw $this->createAccessDeniedException();
        }
        try {
            $this->databases->delete($db);
        } catch (\Throwable) {
            $this->addFlash('danger', 'Veritabanı silinemedi. Sunucu bağlantısını ve izinleri kontrol edin.');

            return $this->listing($site);
        }

        EventQueue::addEvent(EventQueue::EVENT_DATABASE_DELETE, $this->getUser(), ['databaseName' => $db->name()]);
        $this->addFlash('success', 'Veritabanı silindi');

        return $this->listing($site);
    }

    public function newDatabaseUser(Request $request, Domain $site, string $database): Response
    {
        $db = $this->database($site, $database);
        if (!$request->isMethod('POST')) {
            return $this->permissions();
        }

        $this->checkWrite($request);
        $member = $this->registration($request);
        $member->setDatabase($db);

        return $this->save($site, $member);
    }

    public function editDatabaseUser(Request $request, Domain $site, string $database, string $user): Response
    {
        $member = $this->member($site, $database, $user);
        if (!$request->isMethod('POST')) {
            return $this->permissions();
        }

        $this->checkWrite($request);
        $password = $request->request->getString('databaseUserPassword');
        if ('' !== $password) {
            if (strlen($password) < 12) {
                throw new BadRequestHttpException('Parola en az 12 karakter olmalıdır.');
            }
            $member->setPassword($password);
        }
        $member->setPermissions($request->request->getString('permissions', $member->permissions()));

        return $this->save($site, $member);
    }

    public function deleteDatabaseUser(Request $request, Domain $site, string $database, string $user): Response
    {
        $this->checkWrite($request);
        $databaseUser = $this->member($site, $database, $user);
        $db = $databaseUser->database();
        $server = $db->server();
        if (!$server?->active()) {
            throw $this->createNotFoundException();
        }

        try {
            $this->databases->manager($server)->deleteUser($server, $databaseUser);
        } catch (\Exception) {
            $this->addFlash('danger', 'Kullanıcı işlemi uygulanamadı.');

            return $this->listing($site);
        }

        $this->entityManager->remove($databaseUser);
        $this->entityManager->flush();

        EventQueue::addEvent(EventQueue::EVENT_DATABASE_USER_DELETE, $this->getUser(), ['userName' => $databaseUser->user()]);
        $this->addFlash('success', 'Veritabanı kullanıcısı silindi.');

        return $this->listing($site);
    }

    // -------------------------------------------------------------------------
    // phpMyAdmin (signon)
    // -------------------------------------------------------------------------

    public function phpMyAdmin(Request $request, ?Domain $site = null, ?string $database = null, ?string $user = null): Response
    {
        if ($user === null || $database === null || $site === null) {
            return $this->redirectToRoute('panelix_databases');
        }
        if (!$this->isCsrfTokenValid($request->getBaseUrl().$request->getPathInfo(), $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
        $databaseUser = $this->member($site, $database, $user);
        $db = $databaseUser->database();
        $server = $db->server();
        if (Database::TYPE_MYSQL !== $db->type() || !$server?->active() || !$this->installer->installed()) {
            throw $this->createNotFoundException();
        }
        $password = $databaseUser->plain();
        if (!$password) {
            throw $this->createNotFoundException();
        }

        $request->getSession()->set('panelix-pma', [
            'host' => $server->host(), 'port' => $server->port(),
            'userName' => $databaseUser->user(), 'password' => $password, 'expires' => time() + 60,
        ]);

        return new RedirectResponse('/phpmyadmin/login.php');
    }

    public function phpMyAdminLogout(Request $request): Response
    {
        $session = $request->getSession();
        $session->remove('panelix-pma');

        $response = new RedirectResponse('/pma');
        $response->headers->clearCookie('SignonSession');
        $response->headers->clearCookie('pmaAuth-1_https');
        $response->headers->clearCookie('phpMyAdmin_https');

        return $response;
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function listing(Domain $site): RedirectResponse
    {
        return $this->redirectToRoute('panelix_domain_databases', [
            'account' => $site->account()->uuid(),
            'domain' => $site->getDomainName(),
        ]);
    }

    private function permissions(): JsonResponse
    {
        return new JsonResponse(['permissions' => [DatabaseUser::PERMISSIONS_READ_WRITE, DatabaseUser::PERMISSIONS_READ_ONLY]]);
    }

    private function save(Domain $site, DatabaseUser $member): RedirectResponse
    {
        $database = $member->database();
        $server = $database->server();
        if (!$server?->active()) {
            throw $this->createNotFoundException();
        }

        $new = null === $member->id();
        try {
            $this->databases->manager($server)->createUser($server, $member, $database);
        } catch (\Exception) {
            if (!$new) {
                $this->entityManager->refresh($member);
            }
            $this->addFlash('danger', 'Kullanıcı işlemi uygulanamadı.');

            return $this->listing($site);
        }

        if ($new) {
            $this->entityManager->persist($member);
        }
        $this->entityManager->flush();
        $event = $new ? EventQueue::EVENT_DATABASE_USER_ADD : EventQueue::EVENT_DATABASE_USER_UPDATE;
        EventQueue::addEvent($event, $this->getUser(), ['databaseName' => $database->name(), 'userName' => $member->user()]);
        $this->addFlash('success', $new ? 'Veritabanı kullanıcısı oluşturuldu.' : 'Veritabanı kullanıcısı güncellendi.');

        return $this->listing($site);
    }

    private function registration(Request $request): DatabaseUser
    {
        try {
            return $this->databases->member(
                $request->request->getString('databaseUserName'),
                $request->request->getString('databaseUserPassword'),
                $request->request->getString('permissions', DatabaseUser::PERMISSIONS_READ_WRITE),
            );
        } catch (\InvalidArgumentException $error) {
            throw new BadRequestHttpException($error->getMessage(), $error);
        }
    }

    private function checkWrite(Request $request): void
    {
        if ($request->request->has('permissions') && !in_array($request->request->getString('permissions'), [DatabaseUser::PERMISSIONS_READ_WRITE, DatabaseUser::PERMISSIONS_READ_ONLY], true)) {
            throw new BadRequestHttpException('Geçersiz izin.');
        }
        if (!$request->isMethod('POST') || !$this->isCsrfTokenValid($request->getBaseUrl().$request->getPathInfo(), $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
    }

    private function database(Domain $site, string $uuid): Database
    {
        return $this->databases->find($site, $uuid) ?? throw $this->createNotFoundException();
    }

    private function member(Domain $site, string $database, string $user): DatabaseUser
    {
        return $this->entityManager->createQueryBuilder()
            ->select('u', 'db', 's')
            ->from(DatabaseUser::class, 'u')
            ->join('u.database', 'db')
            ->leftJoin('db.databaseServer', 's')
            ->where('db.domain = :site')
            ->andWhere('db.uuid = :database')
            ->andWhere('u.uuid = :user')
            ->setParameter('site', $site)
            ->setParameter('database', strtolower($database))
            ->setParameter('user', strtolower($user))
            ->getQuery()->getOneOrNullResult() ?? throw $this->createNotFoundException();
    }

    private function serializeServers(): array
    {
        $servers = $this->entityManager->getRepository(DatabaseServer::class)->findBy([], ['host' => 'ASC']);
        $result = [];

        foreach ($servers as $server) {
            $result[] = [
                'uuid' => $server->uuid(),
                'engine' => $server->engine(),
                'host' => $server->host(),
                'port' => $server->port(),
                'isActive' => $server->active(),
            ];
        }

        return $result;
    }
}
