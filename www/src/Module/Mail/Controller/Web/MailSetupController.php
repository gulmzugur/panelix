<?php

declare(strict_types=1);

namespace App\Module\Mail\Controller\Web;

use App\Module\Mail\Entity\MailDomain;
use App\Module\Mail\Service\Verification\MailSetupConfig;
use App\Module\Mail\Service\Verification\VerificationContext;
use App\Module\Mail\Service\Verification\VerificationResult;
use App\Module\Mail\Service\Verification\VerificationRunner;
use App\Module\Monitoring\Service\SystemInfo;
use App\Module\Site\Entity\Domain;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mail kurulum rehberi: SPF/DKIM/DMARC DNS
 * kayıt önerileri ve doğrulama kontrolleri: A/AAAA/MX/SPF/DKIM/DMARC/PTR + SMTP port
 * testleri — hepsi canlı DNS/SMTP üzerinden.
 */
final class MailSetupController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MailSetupConfig $setupConfig,
        private readonly VerificationRunner $verificationRunner,
        private readonly SystemInfo $systemInfo,
    ) {
    }

    /**
     * Domain için gerekli DNS kayıt önerileri (A/AAAA/MX/SPF/DKIM/DMARC/PTR)
     * — değerler canlı sunucu yapılandırmasından türetilir.
     */
    public function domain(Request $request, string $domain, \App\Module\Cloudflare\Service\Cloudflare $api): Response
    {
        if (!$this->entityManager->getRepository(MailDomain::class)->count(['domain' => $domain])) {
            $selected = $request->attributes->get('site');
            if ($selected instanceof Domain && $request->isMethod('GET')) {
                return $this->redirectToRoute('panelix_domain_mail', [
                    'account' => $selected->account()->uuid(),
                    'domain' => $selected->getDomainName(),
                ]);
            }
            throw $this->createNotFoundException();
        }

        $publicIp = $this->resolveServerIp();
        $mailHostname = $this->setupConfig->mailHostname();

        $records = $this->setupConfig->expectedRecords($domain, $mailHostname, (string)$publicIp);

        // Geriye dönük uyumluluk: eski düz dnsRecords şekli de dönülmeye devam eder.
        $dnsRecords = [];

        foreach ($records as $record) {
            $fields = array_column($record['fields'], 'value', 'label');
            $name = $fields['Host'] ?? '';
            $dnsRecords[] = [
                'type' => $record['type'],
                'name' => $name !== '' ? $name : $domain,
                'value' => $fields['Value'] ?? '',
            ];
        }

        $site = $this->entityManager->getRepository(Domain::class)->findOneBy(['domainName' => $domain]);
        $zone = $site?->cloudflareZone();
        if ($request->isMethod('POST')) {
            $this->denyAccessUnlessGranted('ROLE_ADMIN');
            if (!$zone || $zone->zoneName() !== $domain || !$this->isCsrfTokenValid('mail-dns-'.$domain, $request->request->getString('_csrf_token'))) {
                throw $this->createAccessDeniedException();
            }
            $created = 0;
            try {
                $existing = $api->listDnsRecords($zone->zoneId());
                foreach ($dnsRecords as $record) {
                    $type = $record['type'];
                    $value = trim($record['value']);
                    if (!in_array($type, ['MX', 'TXT', 'A', 'AAAA'], true) || !$value || $value[0] === '(') {
                        continue;
                    }
                    $name = rtrim($record['name'], '.');
                    if ($name === '@') {
                        $name = $domain;
                    } elseif ($name !== $domain && !str_ends_with($name, '.'.$domain)) {
                        $name .= '.'.$domain;
                    }
                    if ($type === 'A' || $type === 'AAAA') {
                        $name = $mailHostname;
                        if (!str_ends_with($name, '.'.$domain) || !filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                            continue;
                        }
                    }
                    if ($type === 'TXT' && !preg_match('/^v=(spf1|DKIM1|DMARC1)\b/i', $value)) {
                        continue;
                    }
                    foreach ($existing as $row) {
                        if ($row['name'] !== $name) {
                            continue;
                        }
                        if ($row['type'] === 'CNAME' || ($row['type'] === $type && ($type !== 'TXT' || $name !== $domain || str_contains(strtolower($row['content']), 'v=spf1')))) {
                            continue 2;
                        }
                    }
                    $api->saveDnsRecord($zone->zoneId(), null, $type, $name, $value, 1, false, 10);
                    ++$created;
                }
                $this->addFlash('success', sprintf('%d kayıt eklendi. Mevcut kayıtlara dokunulmadı.', $created));
            } catch (\Throwable) {
                $this->addFlash('danger', sprintf('%d kayıt eklendi. Cloudflare bağlantısını ve DNS yazma iznini kontrol edin.', $created));
            }

            return $site ? $this->redirectToRoute('panelix_domain_mail_setup', ['account' => $site->account()->uuid(), 'domain' => $domain])
                : $this->redirectToRoute('panelix_mail_setup_domain', ['domain' => $domain]);
        }

        $results = $this->verifyRecords(new VerificationContext($domain, $mailHostname, (string)$publicIp), 'all');

        return $this->render('web/Mail/setup-domain.html.twig', [
            'mailName' => $domain,
            'mailTab' => 'setup',
            'scopeDomain' => $this->entityManager->getRepository(Domain::class)->findOneBy(['domainName' => $domain]),
            'results' => $results,
            'mailHostname' => $mailHostname,
            'publicIp' => $publicIp,
            'dnsRecords' => $dnsRecords,
            'expectedRecords' => $records,
            'ports' => $this->setupConfig->ports(),
        ]);
    }

    /**
     * Doğrulama: testKey='all' tüm testleri çalıştırır; tek key verilirse
     * yalnızca o test çalıştırılır. Sonuçlar her koşulda JSON döner (5xx yok).
     */
    public function verify(string $domain, string $test): JsonResponse
    {
        $this->requireDomain($domain);

        $context = new VerificationContext(
            $domain,
            $this->setupConfig->mailHostname(),
            (string)$this->resolveServerIp()
        );

        $results = $this->verifyRecords($context, $test);

        $counts = array_count_values(array_column($results, 'status'));
        $verifiedCount = $counts[VerificationResult::STATUS_VERIFIED] ?? 0;

        return new JsonResponse([
            'domain' => $domain,
            'testKey' => $test,
            'verified' => $verifiedCount === count($results) && $results !== [],
            'summary' => [
                'total' => count($results),
                'verified' => $verifiedCount,
                'failed' => $counts[VerificationResult::STATUS_FAILED] ?? 0,
                'warning' => $counts[VerificationResult::STATUS_WARNING] ?? 0,
            ],
            'results' => $results,
        ]);
    }

    private function requireDomain(string $domain): void
    {
        if (!$this->entityManager->getRepository(MailDomain::class)->count(['domain' => $domain])) {
            throw $this->createNotFoundException();
        }
    }

    private function resolveServerIp(): ?string
    {
        $ip = $this->systemInfo->publicIpAddress();
        if ($ip !== null) {
            return $ip;
        }

        $host = gethostname();
        $resolved = $host ? gethostbyname($host) : null;

        return filter_var($resolved, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? $resolved : null;
    }

    private function verifyRecords(VerificationContext $context, string $testKey): array
    {
        $results = $testKey === 'all'
            ? $this->verificationRunner->runAll($context)
            : [$testKey => $this->verificationRunner->run($testKey, $context)];

        return array_map(static fn (VerificationResult $result): array => $result->toArray(), $results);
    }
}
