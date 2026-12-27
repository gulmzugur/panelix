<?php

declare(strict_types=1);

namespace App\Module\Cloudflare\Controller\Web;

use App\Module\Cloudflare\Entity\CloudflareZone;
use App\Module\Cloudflare\Service\Cloudflare;
use App\Module\Cloudflare\Service\Zones;
use App\Module\Panel\Service\EventQueue;
use App\Module\Site\Entity\Domain;
use App\Shared\Database\Uuid;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/**
 * Cloudflare entegrasyonu.
 */
#[IsCsrfTokenValid(new Expression('request.getBaseUrl() ~ request.getPathInfo()'), tokenKey: '_csrf_token', methods: ['POST'])]
final class CloudflareController extends AbstractController
{
    private const FAILURE = 'Cloudflare isteği tamamlanamadı. Bağlantıyı ve erişim izinlerini kontrol edin.';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Cloudflare $api,
        private readonly Zones $zones,
    ) {
    }

    private function zone(string $uuid): CloudflareZone
    {
        $uuid = Uuid::parse($uuid) ?? throw $this->createNotFoundException();

        return $this->entityManager->getRepository(CloudflareZone::class)->findOneBy(['uuid' => $uuid])
            ?? throw $this->createNotFoundException();
    }

    private function record(CloudflareZone $zone, string $action): void
    {
        EventQueue::addEvent(EventQueue::EVENT_CLOUDFLARE_ZONE, $this->getUser(), [
            'uuid' => $zone->uuid(),
            'domain' => $zone->domain()?->uuid(),
            'account' => $zone->domain()?->account()?->uuid(),
            'action' => $action,
        ]);
    }

    public function index(): Response
    {
        $zones = $this->entityManager->getRepository(CloudflareZone::class)->findBy([], ['zoneName' => 'ASC']);
        $connected = $this->api->connected();
        $domains = $connected ? $this->entityManager->getRepository(Domain::class)->findBy([], ['domainName' => 'ASC']) : [];

        return $this->render('web/Cloudflare/index.html.twig', [
            'connected' => $connected,
            'zones' => $zones,
            'domains' => $domains,
        ]);
    }

    public function connect(Request $request): Response
    {
        $apiToken = $request->request->getString('apiToken');

        try {
            $this->api->connect($apiToken);
            EventQueue::addEvent(EventQueue::EVENT_CLOUDFLARE_CONNECT, $this->getUser(), []);
            $this->addFlash('success', 'Cloudflare bağlantısı kuruldu.');
        } catch (\Exception) {
            $this->addFlash('danger', self::FAILURE);
        }

        return $this->redirectToRoute('panelix_cloudflare');
    }

    public function disconnect(): Response
    {
        $this->api->disconnect();
        EventQueue::addEvent(EventQueue::EVENT_CLOUDFLARE_DISCONNECT, $this->getUser(), []);
        $this->addFlash('success', 'Cloudflare bağlantısı kaldırıldı.');

        return $this->redirectToRoute('panelix_cloudflare');
    }

    public function dns(string $zone): Response
    {
        $entry = $this->zone($zone);

        $records = [];
        $apiError = null;

        try {
            $records = $this->api->listDnsRecords($entry->zoneId());
        } catch (\Exception) {
            $apiError = self::FAILURE;
        }

        return $this->render('web/Cloudflare/dns.html.twig', [
            'scopeDomain' => $entry->domain(),
            'zone' => $entry,
            'records' => $records,
            'dnssec' => $apiError === null ? $this->api->dnssecStatus($entry->zoneId()) : null,
            'apiError' => $apiError,
            'connected' => $this->api->connected(),
        ]);
    }

    public function linkZone(Request $request): Response
    {
        $uuid = Uuid::parse($request->request->getString('domain')) ?? throw $this->createNotFoundException();
        $domain = $this->entityManager->getRepository(Domain::class)->findOneBy(['uuid' => $uuid])
            ?? throw $this->createNotFoundException();

        try {
            $zone = $this->zones->link($domain);
            $this->record($zone, 'link');
            $this->addFlash('success', sprintf('Zone %s bağlandı', $zone->zoneName()));

            return $this->redirectToRoute('panelix_cloudflare_dns', ['zone' => $zone->uuid()]);
        } catch (\Exception) {
            $this->addFlash('danger', self::FAILURE);

            return $this->redirectToRoute('panelix_cloudflare');
        }
    }

    public function unlinkZone(string $zone): Response
    {
        $entry = $this->zone($zone);
        $this->zones->unlink($entry);
        $this->record($entry, 'unlink');
        $this->addFlash('success', sprintf('Zone %s ayrıldı', $entry->zoneName() ?? $zone));

        return $this->redirectToRoute('panelix_cloudflare');
    }

    public function saveDnsRecord(Request $request, string $zone, ?string $record = null): Response
    {
        $entry = $this->zone($zone);
        $input = $request->request;

        try {
            $name = strtolower(trim($input->getString('name')));
            $root = strtolower($entry->zoneName());
            if ($name === '@') {
                $name = $root;
            } elseif ($name !== '' && !str_contains($name, '.')) {
                $name .= '.'.$root;
            }
            if (($name !== $root && !str_ends_with($name, '.'.$root)) || strlen($name) > 253
                || !preg_match('/^(?:\*\.)?[a-z0-9_-]+(?:\.[a-z0-9_-]+)*$/D', $name)) {
                throw new \InvalidArgumentException('Invalid DNS name.');
            }

            $this->api->saveDnsRecord(
                $entry->zoneId(),
                $record,
                $input->getString('type'),
                $name,
                $input->getString('content'),
                $input->getInt('ttl', 1),
                $input->getBoolean('proxied', false),
                $input->getInt('priority', 10),
            );
            $this->record($entry, $record === null ? 'dns.create' : 'dns.edit');
            $this->addFlash('success', $record === null ? 'DNS kaydı oluşturuldu.' : 'DNS kaydı güncellendi.');
        } catch (\InvalidArgumentException) {
            $this->addFlash('danger', 'DNS kaydının adını ve değerlerini kontrol edin.');
        } catch (\Exception) {
            $this->addFlash('danger', self::FAILURE);
        }

        return $this->redirectToRoute('panelix_cloudflare_dns', ['zone' => $entry->uuid()]);
    }

    public function deleteDnsRecord(string $zone, string $record): Response
    {
        $entry = $this->zone($zone);

        try {
            $this->api->deleteDnsRecord($entry->zoneId(), $record);
            $this->record($entry, 'dns.delete');
            $this->addFlash('success', 'DNS kaydı silindi.');
        } catch (\Exception) {
            $this->addFlash('danger', self::FAILURE);
        }

        return $this->redirectToRoute('panelix_cloudflare_dns', ['zone' => $zone]);
    }

    public function toggleDnsRecordProxy(Request $request, string $zone, string $record): Response
    {
        $entry = $this->zone($zone);

        try {
            $this->api->toggleDnsRecordProxy($entry->zoneId(), $record, $request->request->getBoolean('proxied', false));
            $this->record($entry, 'dns.proxy');
            $this->addFlash('success', 'Proxy durumu güncellendi.');
        } catch (\Exception) {
            $this->addFlash('danger', self::FAILURE);
        }

        return $this->redirectToRoute('panelix_cloudflare_dns', ['zone' => $zone]);
    }

    public function settings(Request $request, string $zone): Response
    {
        $entry = $this->zone($zone);

        if ($request->isMethod('POST')) {
            try {
                $this->zones->update($entry, $request->request->all());
                $this->record($entry, 'settings');
                $this->addFlash('success', 'Bölge ayarları güncellendi.');
            } catch (\Exception) {
                $this->addFlash('danger', self::FAILURE);
            }

            return $this->redirectToRoute('panelix_cloudflare_dns', ['zone' => $zone]);
        }

        $dnssec = $this->api->dnssecStatus($entry->zoneId());

        return new JsonResponse([
            'uuid' => $entry->uuid(),
            'settings' => [
                'sslMode' => $entry->sslMode(),
                'alwaysUseHttps' => $entry->alwaysUseHttps(),
                'automaticHttpsRewrites' => $entry->automaticHttpsRewrites(),
                'developmentMode' => $entry->developmentMode(),
                'dnssecEnabled' => isset($dnssec['status']) ? $dnssec['status'] === 'active' : $entry->dnssecEnabled(),
                'dnssec' => $dnssec,
            ],
        ]);
    }

    public function purgeCache(Request $request, string $zone): Response
    {
        $entry = $this->zone($zone);
        $scope = $request->request->getString('scope');
        if (!in_array($scope, ['files', 'all'], true) || ($scope === 'all' && $request->request->has('urls'))) {
            throw new \Symfony\Component\HttpKernel\Exception\BadRequestHttpException('Önbellek kapsamı geçersiz.');
        }

        try {
            $files = $scope === 'files' ? Cloudflare::purgeUrls((string) $entry->zoneName(), $request->request->getString('urls')) : [];
            $this->api->purgeCache($entry->zoneId(), $scope === 'all', $files);
            $this->record($entry, 'cache.'.$scope);
            $this->addFlash('success', $files ? count($files).' URL için önbellek temizlendi.' : 'Bölge önbelleği temizlendi.');
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('danger', $e->getMessage());
        } catch (\Exception) {
            $this->addFlash('danger', self::FAILURE);
        }

        return $this->redirectToRoute($request->request->has('dns') ? 'panelix_cloudflare_dns' : 'panelix_cloudflare_analytics', ['zone' => $zone]);
    }

    public function analytics(Request $request, string $zone): Response
    {
        $entry = $this->zone($zone);

        $range = (string) $request->query->get('range', '24h');

        if (!in_array($range, ['24h', '7d', '30d'], true)) {
            $range = '24h';
        }

        $until = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $since = $until->modify(match ($range) {
            '7d' => '-7 days',
            '30d' => '-30 days',
            default => '-1 day',
        });

        $connected = $this->api->connected();
        $analytics = $connected ? $this->api->analytics($entry->zoneId(), $since, $until) : [];

        return $this->render('web/Cloudflare/analytics.html.twig', [
            'scopeDomain' => $entry->domain(),
            'zone' => $entry,
            'range' => $range,
            'hasMeasurements' => isset($analytics['totals']),
            'totals' => $analytics['totals'] ?? array_fill_keys(['requests', 'cached', 'bandwidth', 'threats', 'uniques'], 0),
            'timeseries' => $analytics['timeseries'] ?? [],
            'zoneSettings' => $connected ? $this->api->zoneSettings($entry->zoneId()) : [],
            'dnssec' => $connected ? $this->api->dnssecStatus($entry->zoneId()) : null,
            'connected' => $connected,
        ]);
    }
}
