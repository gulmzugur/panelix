<?php

declare(strict_types=1);

namespace App\Module\Firewall\Controller\Web;

use App\Module\Firewall\Entity\FirewallRule;
use App\Module\Firewall\Service\Firewall;
use App\Module\Monitoring\Service\LogReader;
use App\Module\Panel\Entity\Event;
use App\Module\Panel\Service\EventQueue;
use App\Module\Site\Entity\Domain;
use App\Module\WebServer\Entity\BlockedIp;
use App\Module\WebServer\Service\Waf;
use App\Shared\Database\Uuid;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[IsCsrfTokenValid(new Expression('request.getBaseUrl() ~ request.getPathInfo()'), tokenKey: '_csrf_token', methods: ['POST'])]
final class FirewallController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Firewall $firewall,
    ) {
    }

    private function countEvents(string $log, string $pattern, int $since): ?string
    {
        if (trim($log) === '') {
            return null;
        }
        $lines = explode("\n", rtrim($log));
        $count = 0;
        $earliest = null;
        foreach ($lines as $line) {
            if (!preg_match('/^(?:[A-Za-z]{3}\s+\d{1,2}\s+\d{2}:\d{2}:\d{2}|\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2})/', $line, $date)) {
                continue;
            }
            $timestamp = strtotime($date[0]);
            if ($timestamp === false) {
                continue;
            }
            if ($timestamp > time() + 86400 && !is_numeric($date[0][0])) {
                $timestamp = strtotime('-1 year', $timestamp);
            }
            $earliest ??= $timestamp;
            if ($timestamp >= $since && preg_match($pattern, $line)) {
                ++$count;
            }
        }
        if ($earliest === null) {
            return null;
        }

        return number_format($count).(count($lines) >= 2000 && $earliest > $since ? '+' : '');
    }

    public function index(Request $request, LogReader $logs): Response
    {
        $download = $request->query->get('format') === 'archive';
        if ($download) {
            $this->denyAccessUnlessGranted('ROLE_ADMIN');
        }

        $events = $this->entityManager
            ->getRepository(Event::class)
            ->findBy(['event' => [
                EventQueue::EVENT_FAIL2BAN_BAN, EventQueue::EVENT_FAIL2BAN_UNBAN,
                EventQueue::EVENT_FIREWALL_RULE_ADD, EventQueue::EVENT_FIREWALL_RULE_UPDATE,
                EventQueue::EVENT_FIREWALL_RULE_DELETE, EventQueue::EVENT_BLOCKED_IP_ADD,
                EventQueue::EVENT_BLOCKED_IP_DELETE, EventQueue::EVENT_BLOCKED_BOT_ADD,
                EventQueue::EVENT_BLOCKED_BOT_DELETE, EventQueue::EVENT_MFA_ENABLE,
                EventQueue::EVENT_MFA_DISABLE, EventQueue::EVENT_USER_LOGIN, EventQueue::EVENT_SSH_USER_ADD,
                EventQueue::EVENT_SSH_USER_DELETE, EventQueue::EVENT_SSL_CERTIFICATE_INSTALL,
                EventQueue::EVENT_SSL_CERTIFICATE_DELETE, EventQueue::EVENT_SSL_CERTIFICATE_RENEWAL,
            ]], ['createdAt' => 'DESC', 'id' => 'DESC'], 100);
        if ($download) {
            $entries = array_map(static fn (Event $event): array => [
                'created' => $event->created()?->format(DATE_ATOM),
                'event' => $event->event(),
                'actor' => $event->user(),
                'target' => $event->targetLabel(),
                'result' => $event->result(),
            ], $events);
            $archive = gzencode(json_encode($entries, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
            if ($archive === false) {
                throw new \RuntimeException('Güvenlik arşivi oluşturulamadı.');
            }

            return new Response($archive, Response::HTTP_OK, [
                'Content-Type' => 'application/gzip',
                'Content-Disposition' => 'attachment; filename="security-events-'.date('Y-m-d').'.json.gz"',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        $inventory = $this->inventory();

        $sites = $this->entityManager->createQuery(
            'SELECT d.domainName, a.uuid AS account, d.wafEnabled, d.wafRulesEnabled, d.rateLimitEnabled FROM '.Domain::class.' d JOIN d.account a ORDER BY d.domainName'
        )->getArrayResult();

        $today = new \DateTimeImmutable('today');
        $days = [];
        $labels = ['Pzt', 'Sal', 'Çar', 'Per', 'Cum', 'Cmt', 'Paz'];
        for ($i = 6; $i >= 0; --$i) {
            $day = $today->modify('-'.$i.' days');
            $days[$day->format('Y-m-d')] = ['label' => $labels[(int) $day->format('N') - 1], 'count' => 0];
        }
        foreach ($events as $event) {
            $date = $event->created()?->format('Y-m-d');
            if (isset($days[$date])) {
                ++$days[$date]['count'];
            }
        }
        $peak = max(1, ...array_column($days, 'count'));
        $activity = array_map(static fn (array $day) => $day + [
            'height' => round(100 * $day['count'] / $peak),
        ], array_values($days));

        return $this->render('web/Firewall/index.html.twig', [
            'activity' => $activity,
            'blockedToday' => $this->countEvents($logs->readSystemLog('ufw', 2000), '/\[UFW BLOCK\]/', strtotime('today')),
            'bannedLastDay' => $this->countEvents($logs->readSystemLog('fail2ban', 2000), '/\bBan\s+/', time() - 86400),
            ...$inventory,
            'types' => FirewallRule::TYPES,
            'blockedCount' => $this->entityManager->getRepository(BlockedIp::class)->count([]),
            'events' => $events,
            'protectionSites' => $sites,
            'modsecurity' => Waf::modsecurityAvailable() && is_file(Waf::MODSEC_CONFIG_FILE),
        ]);
    }

    public function ruleNew(Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $input = $request->request;

        try {
            $rule = new FirewallRule(
                $input->getString('type', FirewallRule::DEFAULT_TYPE),
                trim($input->getString('port')),
                strtolower($input->getString('protocol', FirewallRule::PROTOCOL_TCP)),
                trim($input->getString('sourceIp')),
            );
        } catch (\InvalidArgumentException) {
            $this->addFlash('danger', 'Geçersiz kural parametreleri.');

            return $this->redirectToRoute('panelix_firewall');
        }

        $comment = trim($input->getString('comment'));
        if (strlen($comment) > 128 || preg_match('/[[:cntrl:]]/', $comment)) {
            return $this->warning('Açıklama tek satır olmalı ve 128 baytı aşmamalıdır.');
        }
        if (Firewall::protectsPanel($rule)) {
            return $this->warning('8443 Panelix için ayrılmıştır.');
        }
        $rule->setComment($comment);
        $inventory = $this->inventory();
        if (!$inventory['ufwActive']) {
            return $this->warning('Önce UFW durumunu kontrol edin.');
        }
        foreach ($inventory['rules'] as $row) {
            if ($row['action'] === 'ALLOW' && $row['direction'] === 'IN' && $row['port'] === $rule->port()
                && $row['source'] === $rule->sourceIp() && $row['protocol'] === $rule->protocol()) {
                return $this->warning('Bu izin zaten kayıtlı.');
            }
        }
        $existing = $this->entityManager->getRepository(FirewallRule::class)->findOneBy([
            'protocol' => $rule->protocol(),
            'port' => $rule->port(),
            'sourceIp' => $rule->sourceIp(),
        ]);
        if ($existing) {
            return $this->warning('Bu kural zaten kayıtlı.');
        }

        // Reserve the unique rule before changing UFW. Failed additions stay available for retry.
        try {
            $this->entityManager->persist($rule);
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            return $this->warning('Bu kural zaten kayıtlı.');
        }

        return $this->change($rule, EventQueue::EVENT_FIREWALL_RULE_ADD);
    }

    private function inventory(): array
    {
        return $this->firewall->inventory($this->entityManager
            ->getRepository(FirewallRule::class)->findBy([], ['id' => 'ASC']));
    }

    public function editRule(Request $request, string $key): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $inventory = $this->inventory();
        $current = null;
        foreach ($inventory['rules'] as $row) {
            if ($row['manageable'] && $row['action'] === 'ALLOW' && hash_equals($row['key'], $key)) {
                $current = $row;
                break;
            }
        }
        if (!$current) {
            return $this->warning('Durum değişti. Liste yenilendi.');
        }
        $input = $request->request;
        $comment = trim($input->getString('comment'));
        try {
            $next = new FirewallRule('custom', trim($input->getString('port')), $input->getString('protocol'), trim($input->getString('sourceIp')));
        } catch (\InvalidArgumentException) {
            return $this->warning('Geçersiz kural parametreleri.');
        }
        if (Firewall::protectsPanel($next)) {
            return $this->warning('8443 Panelix için ayrılmıştır.');
        }
        if (strlen($comment) > 128 || preg_match('/[[:cntrl:]]/', $comment)) {
            return $this->warning('Açıklama tek satır olmalı ve 128 baytı aşmamalıdır.');
        }
        $next->setComment($comment);
        $old = $current['rule'];
        $same = $old->port() === $next->port() && $old->protocol() === $next->protocol() && $old->sourceIp() === $next->sourceIp();
        foreach ($inventory['rules'] as $row) {
            if ($row['key'] !== $current['key'] && $row['direction'] === 'IN' && $row['port'] === $next->port()
                && $row['protocol'] === $next->protocol() && $row['source'] === $next->sourceIp()) {
                return $this->warning('Bu kural zaten kayıtlı.');
            }
        }
        $added = $removed = false;
        $old->setComment($current['live'] ? $current['comment'] : ($old->comment() ?? ''));
        if ($same && $next->comment() === $old->comment()) {
            return $this->redirectToRoute('panelix_firewall');
        }
        try {
            if ($current['live']) {
                if ($same) {
                    $this->firewall->updateComment($next);
                } else {
                    // Install the replacement before withdrawing the old permission.
                    $this->firewall->allow($next);
                    $added = true;
                    $this->firewall->remove($old);
                    $removed = true;
                }
                $next->toggle();
            }
            $saved = $current['entry'] ?? $next;
            if ($saved !== $next) {
                $saved->replaceWith($next);
            }
            $this->entityManager->persist($saved);
            $this->entityManager->flush();
        } catch (\Throwable) {
            try {
                if ($removed) {
                    $this->firewall->allow($old);
                }
                if ($added) {
                    $this->firewall->remove($next);
                }
                if ($same && $current['live']) {
                    $this->firewall->updateComment($old);
                }
            } catch (\Throwable) {
                return $this->warning('UFW durumu doğrulanamadı. Kuralları kontrol edin.');
            }
            return $this->warning('UFW kuralı değiştirilemedi.');
        }
        $this->record(EventQueue::EVENT_FIREWALL_RULE_UPDATE, $saved);
        $this->addFlash('success', 'Kural güncellendi.');

        return $this->redirectToRoute('panelix_firewall');
    }

    public function liveRule(string $key, string $operation): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        foreach ($this->inventory()['rules'] as $row) {
            if (!$row['live'] || !$row['manageable'] || !hash_equals($row['key'], $key)) {
                continue;
            }
            if ($operation === 'pause' && $row['action'] !== 'ALLOW') {
                return $this->warning('Bu kural duraklatılamaz.');
            }
            $rule = $row['entry'] ?? $row['rule'];
            $event = $operation === 'pause' ? EventQueue::EVENT_FIREWALL_RULE_UPDATE : EventQueue::EVENT_FIREWALL_RULE_DELETE;
            try {
                $this->firewall->removeIncoming($rule, $row['action']);
            } catch (\RuntimeException) {
                $this->record($event, $rule, false);

                return $this->warning('UFW kuralı değiştirilemedi.');
            }
            if ($operation === 'pause') {
                $rule->setComment($row['comment']);
                if ($rule->active()) {
                    $rule->toggle();
                }
                $this->entityManager->persist($rule);
            } elseif ($row['entry']) {
                $this->entityManager->remove($rule);
            }
            $this->entityManager->flush();
            $this->record($event, $rule);
            $this->addFlash('success', $operation === 'pause' ? 'Kural duraklatıldı.' : 'Kural silindi.');

            return $this->redirectToRoute('panelix_firewall');
        }

        return $this->warning('Kural değişmiş veya yönetim erişimi için korunuyor. Liste yenilendi.');
    }

    public function ruleToggle(string $rule): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $entry = $this->rule($rule);
        if (Firewall::protectsPanel($entry)) {
            return $this->warning('8443 Panelix için ayrılmıştır.');
        }
        foreach ($this->inventory()['rules'] as $row) {
            if ($row['entry'] === $entry && !$row['live'] && $row['manageable']) {
                if ($entry->active()) {
                    $entry->toggle();
                }

                return $this->change($entry, EventQueue::EVENT_FIREWALL_RULE_UPDATE);
            }
        }

        return $this->warning('Durum değişti. Liste yenilendi.');
    }

    private function change(FirewallRule $rule, string $event): Response
    {
        try {
            $this->firewall->allow($rule);
        } catch (\RuntimeException) {
            $this->record($event, $rule, false);

            return $this->warning('Kural uygulanamadı. UFW durumunu ve mevcut kuralları kontrol edin.');
        }

        $rule->toggle();
        $this->entityManager->flush();
        $this->record($event, $rule);
        $this->addFlash('success', 'Kural etkinleştirildi.');

        return $this->redirectToRoute('panelix_firewall');
    }

    public function ruleDelete(string $rule): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $entry = $this->rule($rule);
        if (Firewall::protectsPanel($entry)) {
            return $this->warning('8443 Panelix için ayrılmıştır.');
        }
        $inventory = $this->inventory();
        if (!$inventory['ufwActive']) {
            return $this->warning('UFW etkin değil.');
        }
        foreach ($inventory['rules'] as $row) {
            if ($row['entry'] === $entry && $row['live']) {
                return $this->warning('Durum değişti. Liste yenilendi.');
            }
        }
        $this->entityManager->remove($entry);
        $this->entityManager->flush();
        $this->record(EventQueue::EVENT_FIREWALL_RULE_DELETE, $entry);
        $this->addFlash('success', 'Kural silindi.');

        return $this->redirectToRoute('panelix_firewall');
    }

    private function record(string $event, FirewallRule $rule, bool $success = true): void
    {
        EventQueue::addEvent($event, $this->getUser(), [
            'uuid' => $rule->uuid(),
            'port' => $rule->port(),
            'protocol' => $rule->protocol(),
            'sourceIp' => $rule->sourceIp(),
            'active' => $rule->active() && !($success && $event === EventQueue::EVENT_FIREWALL_RULE_DELETE),
        ], meta: ['result' => $success ? 'succeeded' : 'failed']);
    }

    private function warning(string $message): Response
    {
        $this->addFlash('warning', $message);

        return $this->redirectToRoute('panelix_firewall');
    }

    public function enable(): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        try {
            $this->firewall->enable();
            $this->addFlash('success', 'Güvenlik duvarı etkinleştirildi');
        } catch (\RuntimeException) {
            $this->addFlash('danger', 'UFW durumu değiştirilemedi.');
        }

        return $this->redirectToRoute('panelix_firewall');
    }

    public function disable(): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        try {
            $this->firewall->disable();
            $this->addFlash('success', 'Güvenlik duvarı devre dışı bırakıldı');
        } catch (\RuntimeException) {
            $this->addFlash('danger', 'UFW durumu değiştirilemedi.');
        }

        return $this->redirectToRoute('panelix_firewall');
    }

    private function rule(string $value): FirewallRule
    {
        $uuid = Uuid::parse($value) ?? throw $this->createNotFoundException();

        return $this->entityManager->getRepository(FirewallRule::class)->findOneBy(['uuid' => $uuid])
            ?? throw $this->createNotFoundException();
    }
}
