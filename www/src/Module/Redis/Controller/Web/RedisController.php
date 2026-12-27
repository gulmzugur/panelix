<?php

declare(strict_types=1);

namespace App\Module\Redis\Controller\Web;

use App\Module\Monitoring\Service\SystemInfo;
use App\Module\Panel\Service\EventQueue;
use App\Module\Panel\Service\ModuleDirectory;
use App\Module\Redis\Entity\RedisProfile;
use App\Module\Redis\Service\RedisClient;
use App\Module\Redis\Service\SiteRedis;
use App\Module\Site\Entity\Domain;
use App\Shared\Database\Uuid;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/**
 * Redis yönetimi: overview sayfası (INFO), config
 * editörü (?pattern= ile JSON), FLUSHDB, servis restart.
 * POST aksiyonlar redirect+flash döner.
 */
final class RedisController extends AbstractController
{
    public function __construct(
        private readonly RedisClient $redisClient,
        private readonly SystemInfo $systemInfo,
    ) {
    }

    /**
     * Redis özet sayfası: sunucu, bellek, istatistik, persistence, keyspace.
     */
    public function index(Request $request, ModuleDirectory $directory, EntityManagerInterface $em, ?Domain $site = null): Response
    {
        if (null === $site && $request->query->get('view') === 'directory') {
            return $this->render('web/Panel/directory.html.twig', [
                'heading' => 'Redis',
                'description' => 'İşlem yapmak istediğiniz siteyi seçin.',
                'management' => 'Sunucu genelinde Redis',
                'target' => 'panelix_domain_redis',
                'sites' => $directory->sites(),
            ]);
        }

        if (null !== $site) {
            return $this->render('web/Redis/index.html.twig', [
                'scopeDomain' => $site,
                'profiles' => $em->getRepository(RedisProfile::class)->findBy(['domain' => $site], ['name' => 'ASC']),
            ]);
        }
        try {
            $info = $this->redisClient->ping() ? $this->redisClient->info() : [];
        } catch (\RuntimeException) {
            $info = [];
        }

        if (!$info) {
            return $this->render('web/Redis/index.html.twig', [
                'scopeDomain' => $site,
                'available' => false,
                'server' => null,
                'memory' => null,
                'stats' => null,
                'persistence' => null,
                'keyspace' => [],
            ]);
        }

        $config = [];
        foreach (RedisClient::SETTINGS as $name) {
            try {
                $config[$name] = $this->redisClient->config($name)[$name] ?? null;
            } catch (\Exception) {
                $config[$name] = null;
            }
        }
        $server = $info['server'] ?? [];
        $memory = $info['memory'] ?? [];
        $stats = $info['stats'] ?? [];
        $persistence = $info['persistence'] ?? [];

        $totalCommands = (int)($stats['total_commands_processed'] ?? 0);
        $hits = (int)($stats['keyspace_hits'] ?? 0);
        $misses = (int)($stats['keyspace_misses'] ?? 0);

        return $this->render('web/Redis/index.html.twig', [
            'scopeDomain' => $site,
            'available' => true,
            'config' => $config,
            'server' => [
                'version' => $server['redis_version'] ?? null,
                'os' => $server['os'] ?? null,
                'uptimeSeconds' => (int)($server['uptime_in_seconds'] ?? 0),
            ],
            'memory' => [
                'used' => $memory['used_memory'] ?? '0',
                'usedHuman' => $memory['used_memory_human'] ?? null,
                'peak' => $memory['used_memory_peak'] ?? '0',
                'peakHuman' => $memory['used_memory_peak_human'] ?? null,
                'maxmemory' => $memory['maxmemory'] ?? '0',
                'policy' => $memory['maxmemory_policy'] ?? null,
                'rss' => $memory['used_memory_rss'] ?? null,
            ],
            'stats' => [
                'connectedClients' => (int)($info['clients']['connected_clients'] ?? 0),
                'totalConnections' => (int)($stats['total_connections_received'] ?? 0),
                'totalCommands' => $totalCommands,
                'opsPerSecond' => (int)($stats['instantaneous_ops_per_sec'] ?? 0),
                'keyspaceHits' => $hits,
                'keyspaceMisses' => $misses,
                'hitRatio' => ($hits + $misses) > 0 ? round($hits / ($hits + $misses), 4) : null,
                'rejectedConnections' => (int)($stats['rejected_connections'] ?? 0),
            ],
            'persistence' => [
                'rdbLastSaveTimestamp' => (int)($persistence['rdb_last_save_time'] ?? 0),
                'rdbChangesSinceLastSave' => (int)($persistence['rdb_changes_since_last_save'] ?? 0),
                'aofEnabled' => ($persistence['aof_enabled'] ?? '0') === '1',
                'aofRewriteInProgress' => (int)($persistence['aof_rewrite_in_progress'] ?? 0) === 1,
            ],
            'keyspace' => $this->redisClient->keyspace($info['keyspace'] ?? []),
        ]);
    }

    /**
     * Config GET: config editörü ?pattern= ile JSON alır; patternsiz çıplak
     * tarayıcı GET'i Redis sayfasına yönlenir.
     */
    public function config(Request $request): Response
    {
        if (!$request->query->has('pattern')) {
            return $this->redirectToRoute('panelix_redis');
        }

        $pattern = (string)$request->query->get('pattern');

        try {
            $config = $this->redisClient->config($pattern);
        } catch (\Exception) {
            // Redis erişilemiyor veya pattern geçersiz — HTML 500 yerine JSON hata
            return new JsonResponse(['error' => 'Redis ayarları okunamadı.'], 503);
        }

        return new JsonResponse([
            'pattern' => $pattern,
            'config' => $config,
        ]);
    }

    /**
     * Config SET (çalışma zamanı).
     */
    #[IsCsrfTokenValid('panelix_redis_config_set', tokenKey: '_csrf_token', methods: ['POST'])]
    public function configSet(Request $request): Response
    {
        $name = trim((string)$request->request->get('name'));
        if (!in_array($name, RedisClient::SETTINGS, true) || !$request->request->has('value')) {
            throw new BadRequestHttpException('Invalid Redis setting.');
        }
        $value = $request->request->getString('value');

        try {
            $this->redisClient->setConfig($name, $value);
            EventQueue::addEvent(EventQueue::EVENT_SERVICE_RESTART, null, ['type' => 'redis-config-set', 'name' => $name]);
            $this->addFlash('success', sprintf('Redis config updated: %s', $name));
        } catch (\Exception) {
            $this->addFlash('danger', 'Redis işlemi tamamlanamadı.');
        }

        return $this->redirectToRoute('panelix_redis');
    }

    /**
     * FLUSHDB — yıkıcı; confirm=evet parametresi zorunlu.
     */
    public function flush(Request $request): Response
    {
        try {
            $db = RedisClient::index($request->request->getString('db'));
        } catch (\InvalidArgumentException $exception) {
            throw new BadRequestHttpException($exception->getMessage(), $exception);
        }

        if (!$this->isCsrfTokenValid('redis-flush-'.$db, $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        if ((string)$request->request->get('confirm') !== 'evet') {
            $this->addFlash('danger', 'Onay verilmediği için temizleme iptal edildi.');

            return $this->redirectToRoute('panelix_redis');
        }

        try {
            $this->redisClient->flushDb($db);
            EventQueue::addEvent(EventQueue::EVENT_SERVICE_RESTART, null, ['type' => 'redis-flush', 'db' => $db]);
            $this->addFlash('success', sprintf('Redis DB %d flushed', $db));
        } catch (\Exception) {
            $this->addFlash('danger', 'Redis işlemi tamamlanamadı.');
        }

        return $this->redirectToRoute('panelix_redis');
    }

    /**
     * redis-server servisini yeniden başlatır.
     */
    #[IsCsrfTokenValid('panelix_redis_restart', tokenKey: '_csrf_token', methods: ['POST'])]
    public function restart(Request $request): Response
    {
        try {
            $this->systemInfo->restartService('redis-server');
            EventQueue::addEvent(EventQueue::EVENT_SERVICE_RESTART, null, ['service' => 'redis-server']);
            $this->addFlash('success', 'Redis yeniden başlatıldı');
        } catch (\Exception) {
            $this->addFlash('danger', 'Redis işlemi tamamlanamadı.');
        }

        return $this->redirectToRoute('panelix_redis');
    }

    #[IsCsrfTokenValid(new Expression('request.getBaseUrl() ~ request.getPathInfo()'), tokenKey: '_csrf_token', methods: ['POST'])]
    public function profile(Request $request, EntityManagerInterface $em, SiteRedis $redis, Domain $site, string $action, ?string $profile = null): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $repo = $em->getRepository(RedisProfile::class);
        if ($action === 'create') {
            $profile = new RedisProfile($site);
        } else {
            $uuid = Uuid::parse($profile ?? '') ?? throw $this->createNotFoundException();
            $profile = $repo->findOneBy(['uuid' => $uuid, 'domain' => $site]) ?? throw $this->createNotFoundException();
        }

        if ($action === 'test') {
            try {
                $ok = $redis->test($site, $profile);
                $this->addFlash($ok ? 'success' : 'error', $ok ? 'Redis bağlantısı doğrulandı.' : 'Redis bağlantısı doğrulanamadı.');
            } catch (\RuntimeException $e) {
                $this->addFlash('error', 'Redis uzantısını, servis durumunu ve bağlantı bilgilerini kontrol edin.');
            }
        } elseif ($action === 'delete') {
            $em->remove($profile);
            $em->flush();
            $this->addFlash('success', 'Bağlantı kaldırıldı. Redis verileri korundu.');
        } elseif (in_array($action, ['create', 'edit'], true)) {
            try {
                $duplicate = $repo->findOneBy(['domain' => $site, 'name' => trim($request->request->getString('name'))]);
                if ($duplicate && $duplicate !== $profile) {
                    throw new \DomainException('Bu site için aynı adla kayıtlı bir bağlantı var.');
                }
                $redis->configure($profile, $request->request);
                $em->persist($profile);
                $em->flush();
                $this->addFlash('success', 'Redis bağlantısı kaydedildi.');
            } catch (\InvalidArgumentException $error) {
                throw new BadRequestHttpException($error->getMessage(), $error);
            } catch (\DomainException $error) {
                $this->addFlash('error', $error->getMessage());
            } catch (UniqueConstraintViolationException) {
                $this->addFlash('error', 'Bu site için aynı adla kayıtlı bir bağlantı var.');
            } catch (\RuntimeException) {
                $this->addFlash('error', 'Redis bağlantısı kaydedilemedi. Panel yapılandırmasını kontrol edin.');
            }
        } else {
            throw new BadRequestHttpException('Geçersiz işlem.');
        }

        return $this->redirectToRoute('panelix_domain_redis', ['account' => $site->account()->uuid(), 'domain' => $site->getDomainName()]);
    }
}
