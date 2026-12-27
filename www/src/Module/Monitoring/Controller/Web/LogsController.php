<?php

declare(strict_types=1);

namespace App\Module\Monitoring\Controller\Web;

use App\Module\Monitoring\Service\LogPage;
use App\Module\Monitoring\Service\LogReader;
use App\Module\Site\Entity\Domain;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Log uçları. Canlı takip API'de (ApiController tail).
 */
class LogsController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly LogReader $logReader,
    ) {
    }

    /**
     * Sistem kayıtları sayfası: kaynak seçimi + satır limitli
     * içerik; filtreleme istemci tarafında (Alpine).
     */
    public function systemLogs(Request $request): Response
    {
        $logs = $this->logReader->availableSystemLogs();
        $type = (string)$request->query->get('type', $logs[0]['key'] ?? 'system');
        $lines = min(2000, max(10, $request->query->getInt('lines', 200)));

        $path = $this->logReader->systemLogPath($type) ?? throw $this->createNotFoundException();
        $content = $this->logReader->readSystemLog($type, $lines);

        // Satırlara ayır + satır başındaki syslog zaman damgasını kopar;
        // seviyeyi anahtar kelimeden tahmin et (hata/uyarı vurgusu için).
        $rows = [];

        foreach (preg_split('/\r?\n/', rtrim($content)) as $line) {
            if ($line === '') {
                continue;
            }

            $time = '';
            $msg = $line;

            if (preg_match('/^(\w{3}\s+\d{1,2}\s+\d{2}:\d{2}:\d{2})\s+(.*)$/', $line, $m)) {
                $time = $m[1];
                $msg = $m[2];
            } elseif (preg_match('/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2}:\d{2})(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})?\s+(.*)$/', $line, $m)) {
                $time = $m[1].' '.$m[2];
                $msg = $m[3];
            }

            $lower = strtolower($msg);

            if (str_contains($lower, 'error') || str_contains($lower, 'fail') || str_contains($lower, 'fatal')) {
                $level = 'err';
            } elseif (str_contains($lower, 'warn') || str_contains($lower, 'blocked') || str_contains($lower, 'ban')) {
                $level = 'warn';
            } else {
                $level = 'info';
            }

            $rows[] = ['raw' => $line, 'time' => $time, 'msg' => $msg, 'level' => $level];
        }

        $result = LogPage::select($request, $rows);
        if ($result instanceof Response) {
            return $result;
        }

        return $this->render('web/Logs/system.html.twig', [
            'logs' => $logs,
            'type' => $type,
            'lines' => $lines,
            'fileSize' => $this->logReader->fileSize($path),
        ] + $result);
    }

    /**
     * Domain log listesi.
     */
    public function index(Request $request, Domain $site): Response
    {
        $domain = $site->getDomainName();
        $sources = ['access' => 'NGINX erişim', 'error' => 'NGINX hata', 'php' => 'PHP-FPM kayıtları', 'deploy' => 'Yayın geçmişi'];
        $admin = $this->isGranted('ROLE_ADMIN') || $this->isGranted('ROLE_SUPER_ADMIN');
        if ($admin && $this->entityManager->getRepository(\App\Module\Mail\Entity\MailDomain::class)->findOneBy(['domain' => $domain])) {
            $sources['mail'] = 'E-posta';
        }
        $source = $request->query->getString('source', 'access');
        if (!isset($sources[$source])) {
            throw $this->createNotFoundException();
        }
        $limit = min(2000, max(10, $request->query->getInt('lines', 200)));
        $rows = [];
        if ($source === 'deploy') {
            $deployments = $this->entityManager->getRepository(\App\Module\Deploy\Entity\Deployment::class)
                ->findBy(['domain' => $site], ['id' => 'DESC'], $limit);
            foreach ($deployments as $deploy) {
                $rows[] = [
                    'time' => $deploy->created()?->format('H:i:s'),
                    'raw' => $deploy->status().' · '.($deploy->commitMessage() ?: $deploy->trigger()),
                ];
            }
        } else {
            $content = $source === 'mail' ? $this->logReader->readSystemLog('mail', $limit)
                : $this->logReader->readDomainLog($site, $source, $limit);
            foreach (array_reverse(preg_split('/\r?\n/', trim($content))) as $line) {
                if ($line === '' || ($source === 'mail' && !str_contains(strtolower($line), '@'.strtolower($domain).'>'))) {
                    continue;
                }
                preg_match('/(?<!\d)(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d/', $line, $time);
                $row = ['raw' => $line, 'time' => $time[0] ?? '—'];
                if ($source === 'access' && preg_match('/^(\S+) .*?\] "([A-Z]+) (\S+) [^"]+" (\d{3}) (?:\d+|-)(?: "[^"]*" "[^"]*")?(?: (?:rt=)?(\d+(?:\.\d+)?))?/', $line, $m)) {
                    $row += ['ip' => $m[1], 'method' => $m[2], 'path' => $m[3], 'code' => (int)$m[4],
                        'ms' => isset($m[5]) ? round((float)$m[5] * 1000) : null];
                }
                $rows[] = $row;
            }
        }

        $result = LogPage::select($request, $rows);
        if ($result instanceof Response) {
            return $result;
        }

        return $this->render($request->isXmlHttpRequest() ? 'web/Domain/_log_rows.html.twig' : 'web/Domain/logs.html.twig', [
            'domain' => $site, 'sources' => $sources, 'source' => $source, 'lines' => $limit, 'limit' => $limit,
        ] + $result);
    }

    /**
     * Domain log dosyası içeriği (satır limitli + filtreli).
     */
    public function logFileContent(Request $request, Domain $site): Response
    {
        $type = (string)$request->query->get('type', 'access');
        $lines = (int)$request->query->get('lines', 100);

        if ($this->logReader->domainLogPath($site, $type) === null) {
            throw $this->createNotFoundException();
        }
        $content = $this->logReader->readDomainLog($site, $type, $lines);

        // Log Arama & Filtreleme
        $filtered = $this->logReader->filterLines(
            $content,
            (string)$request->query->get('search', ''),
            (string)$request->query->get('statusCode', ''),
            (string)$request->query->get('ip', '')
        );

        return new JsonResponse([
            'type' => $type,
            'content' => $content,
            'filteredLines' => $filtered,
        ]);
    }

    /**
     * Servis bazlı log yükleme (nginx/php/mysql vb.).
     */
    public function loadLogfilesForService(Request $request, Domain $site): Response
    {
        $service = (string)$request->query->get('service', 'nginx');
        $lines = (int)$request->query->get('lines', 100);

        $types = match ($service) {
            'nginx' => ['access', 'error'],
            'php' => ['php'],
            default => throw $this->createNotFoundException(),
        };
        $logs = [];
        foreach ($types as $type) {
            $path = $this->logReader->domainLogPath($site, $type) ?? throw $this->createNotFoundException();
            $content = $this->logReader->readDomainLog($site, $type, $lines);
            $logs[] = compact('type', 'path', 'content');
        }

        return new JsonResponse(['service' => $service, 'logs' => $logs]);
    }
}
