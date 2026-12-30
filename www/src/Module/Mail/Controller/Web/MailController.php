<?php

declare(strict_types=1);

namespace App\Module\Mail\Controller\Web;

use App\Module\Account\Entity\Account;
use App\Module\Mail\Entity\MailAlias;
use App\Module\Mail\Entity\MailDomain;
use App\Module\Mail\Entity\Mailbox;
use App\Module\Mail\Service\DeliverySummary;
use App\Module\Mail\Service\MailHelperClient;
use App\Module\Mail\Service\MailQueueParser;
use App\Module\Mail\Service\MailValidator;
use App\Module\Mail\Service\Verification\MailSetupConfig;
use App\Module\Monitoring\Service\LogPage;
use App\Module\Monitoring\Service\LogReader;
use App\Module\Panel\Entity\Config;
use App\Module\Panel\Service\EventQueue;
use App\Module\Panel\Service\ModuleDirectory;
use App\Module\Site\Entity\Domain;
use App\Shared\Database\Uuid;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/**
 * Mail yönetimi.
 * Tablolar panel DB'sinde; postfix/dovecot lookup'ları bunları okur.
 */
class MailController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MailHelperClient $mailHelperClient,
        private readonly LogReader $logReader,
        private readonly MailQueueParser $queueParser,
    ) {
    }

    /**
     * Mail modülü özeti.
     */
    public function index(Request $request, ModuleDirectory $directory): Response
    {
        if (!$request->attributes->has('account') && $request->query->get('view') === 'directory') {
            return $this->render('web/Panel/directory.html.twig', [
                'heading' => 'E-posta',
                'description' => 'E-posta kullanan hesaplar · Alan adlarını yönetmek için bir hesap seçin.',
                'management' => 'Tüm e-posta alanları',
                'target' => 'panelix_account_mail',
                'accounts' => $directory->mailAccounts(),
            ]);
        }

        return $this->overview($request);
    }

    private function overview(Request $request): Response
    {
        $selected = $request->attributes->get('owner');
        $names = $selected ? $this->names($selected) : null;
        $domains = $this->domains($names);
        $counts = $this->entityManager->getRepository(Mailbox::class)->createQueryBuilder('m')
            ->select('d.domain AS domain, COUNT(m.id) AS total')
            ->join('m.mailDomain', 'd')
            ->groupBy('d.domain');
        if (null !== $names) {
            $counts->where('LOWER(d.domain) IN (:names)')->setParameter('names', array_keys($names));
        }

        $totals = array_column($counts->getQuery()->getArrayResult(), 'total', 'domain');
        $aliases = $this->entityManager->getRepository(MailAlias::class);
        $web = $selected ? array_keys($names) : array_column(
            $this->entityManager->createQuery('SELECT d.domainName FROM '.Domain::class.' d')->getScalarResult(),
            'domainName',
        );
        $available = $names ?? [];
        foreach ($domains as $mail) {
            unset($available[strtolower($mail->domain())]);
        }

        $queue = $selected ? $this->domainQueue(null, $names) : null;

        return $this->render('web/Mail/index.html.twig', [
            'selectedAccount' => $selected,
            'mailboxCounts' => $totals,
            'mailboxCount' => array_sum($totals),
            'aliasCount' => $selected ? ($domains ? $aliases->count(['mailDomain' => $domains]) : 0) : $aliases->count([]),
            'webDomains' => $web,
            'available' => $available,
            'mailDomains' => $domains,
            'queueCount' => $selected ? ($queue === null ? null : count($queue)) : $this->helperOrNull(fn () => $this->mailHelperClient->queueCount()),
        ]);
    }

    private function domains(?array $names, bool $active = false): array
    {
        $query = $this->entityManager->getRepository(MailDomain::class)->createQueryBuilder('d')
            ->orderBy('d.domain', 'ASC');
        if (null !== $names) {
            $query->andWhere('LOWER(d.domain) IN (:names)')->setParameter('names', array_keys($names));
        }
        if ($active) {
            $query->andWhere('d.active = true');
        }

        return $query->getQuery()->getResult();
    }

    #[IsCsrfTokenValid('panelix_mail_domain_new', tokenKey: '_csrf_token')]
    public function newDomain(Request $request): Response
    {
        $this->register(strtolower(trim($request->request->getString('domain'))));

        return $this->redirectToRoute('panelix_mail');
    }

    public function newSiteMail(Request $request, Domain $site): Response
    {
        $owner = $site->account();
        $token = 'mail-new-'.$owner->uuid().'-'.$site->uuid();
        if (!$this->isCsrfTokenValid($token, $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        $this->register($site->getDomainName());

        return $this->redirectToRoute('panelix_domain_mail', ['account' => $owner->uuid(), 'domain' => $site->getDomainName()]);
    }

    private function register(string $domain): void
    {
        if (!MailValidator::validDomain($domain)) {
            $this->addFlash('danger', 'Geçersiz e-posta alan adı.');

            return;
        }

        if ($this->entityManager->getRepository(MailDomain::class)->count(['domain' => $domain])) {
            $this->addFlash('danger', 'Bu e-posta alan adı zaten kayıtlı.');

            return;
        }

        $site = $this->entityManager->getRepository(Domain::class)->findOneBy(['domainName' => $domain]);
        if ($site && !$site->account()?->active()) {
            $this->addFlash('danger', 'Askıdaki hesap için e-posta alan adı eklenemez.');

            return;
        }

        $mail = new MailDomain();
        $mail->setDomain($domain);
        $this->entityManager->persist($mail);
        $this->entityManager->flush();

        EventQueue::addEvent(EventQueue::EVENT_MAIL_DOMAIN_ADD, $this->getUser(), ['domain' => $domain, 'uuid' => $mail->uuid()]);
        $this->addFlash('success', 'E-posta alan adı eklendi.');
    }

    private function mailDestination(Request $request, string $domain, ?string $tab = null, bool $deleted = false): Response
    {
        $site = $request->attributes->get('site');
        $params = ['domain' => $domain];
        if ($tab !== null) {
            $params['tab'] = $tab;
        }
        if ($site instanceof Domain) {
            return $this->redirectToRoute('panelix_domain_mail', $params + ['account' => $site->account()->uuid()]);
        }

        return $deleted ? $this->redirectToRoute('panelix_mail') : $this->redirectToRoute('panelix_mail_domain', $params);
    }

    public function status(Request $request, string $domain, string $action): Response
    {
        $mail = $this->managedDomain($request, $domain);
        $mail->setActive('enable' === $action);
        $this->entityManager->flush();

        EventQueue::addEvent(EventQueue::EVENT_MAIL_DOMAIN_UPDATE, $this->getUser(), [
            'domain' => $domain, 'uuid' => $mail->uuid(), 'action' => $action,
        ]);
        $this->addFlash('success', $mail->active() ? 'E-posta alan adı etkinleştirildi.' : 'E-posta alan adı devre dışı bırakıldı.');

        return $this->mailDestination($request, $domain);
    }

    public function deleteDomain(Request $request, string $domain): Response
    {
        $mailDomain = $this->managedDomain($request, $domain);
        if ($this->entityManager->getRepository(Mailbox::class)->count(['mailDomain' => $mailDomain])) {
            $this->addFlash('danger', 'Alan adını silmeden önce posta kutularını kaldırın.');

            return $this->mailDestination($request, $domain, 'boxes');
        }

        $this->entityManager->remove($mailDomain);
        $this->entityManager->flush();

        EventQueue::addEvent(EventQueue::EVENT_MAIL_DOMAIN_DELETE, $this->getUser(), ['domain' => $domain, 'uuid' => $mailDomain->uuid()]);
        $this->addFlash('success', 'E-posta alan adı silindi.');

        return $this->mailDestination($request, $domain, deleted: true);
    }

    /**
     * Domain mail sayfası: mailbox + alias listesi + DKIM bilgisi.
     */
    public function domain(string $domain, Request $request, MailSetupConfig $setup,
        \App\Module\Mail\Service\Verification\VerificationRunner $runner,
        \App\Module\Monitoring\Service\SystemInfo $info): Response
    {
        $selected = $request->attributes->get('site');
        if ($selected instanceof Domain && !$this->entityManager->getRepository(MailDomain::class)->count(['domain' => $selected->getDomainName()])) {
            return $this->render('web/Mail/activate.html.twig', ['domain' => $selected]);
        }
        $mailDomain = $this->mailDomain($domain);
        $site = $this->entityManager->getRepository(Domain::class)->findOneBy(['domainName' => $domain]);
        $tab = $request->query->getString('tab', 'overview');
        $context = ['scopeDomain' => $site, 'mailTab' => $tab, 'mailDomain' => $mailDomain];
        if (in_array($tab, ['boxes', 'aliases', 'routing', 'details'], true)) {
            if ($tab === 'details') {
                $context += ['hostname' => $setup->mailHostname(), 'imap' => $setup->portImaps(), 'smtp' => $setup->portSubmission()];
            }

            return $this->mailListing($request, $context);
        }
        if ($tab === 'queue') {
            return $this->queueView($context);
        }
        if ($tab === 'logs') {
            return $this->logView($request, $context);
        }
        if ($tab !== 'overview') {
            throw $this->createNotFoundException();
        }

        $queue = $this->domainQueue($domain);
        $hostname = $setup->mailHostname();
        $ip = (string) $info->publicIpAddress();
        $records = $setup->expectedRecords($domain, $hostname, $ip);
        $verification = new \App\Module\Mail\Service\Verification\VerificationContext($domain, $hostname, $ip);
        $context['dnsVerified'] = $records !== [];
        foreach ($records as $record) {
            if ($runner->run($record['key'], $verification)->status() !== 'verified') {
                $context['dnsVerified'] = false;
                break;
            }
        }

        return $this->render('web/Mail/domain.html.twig', $context + [
            'pending' => $queue === null ? null : count($queue),
            'entries' => array_slice($queue ?? [], 0, 5),
            'delivery' => DeliverySummary::fromRows(
                $this->mailRows(2000, $domain),
                $request->query->getInt('days', 7),
                new \DateTimeImmutable(),
            ),
            'mailboxes' => $this->entityManager->getRepository(Mailbox::class)->findBy(['mailDomain' => $mailDomain], ['localPart' => 'ASC']),
            'aliases' => $this->entityManager->getRepository(MailAlias::class)->findBy(['mailDomain' => $mailDomain], ['sourceLocalPart' => 'ASC']),
            'dkim' => $this->mailHelperClient->dkimInfo($domain),
        ]);
    }

    /**
     * Mail sunucusu işlemleri (reboot).
     */
    #[IsCsrfTokenValid('panelix_mail_server_reboot', tokenKey: '_csrf_token', methods: ['POST'])]
    public function reboot(Request $request): Response
    {
        if (!$request->isMethod('POST')) {
            return new JsonResponse(['status' => 'POST required']);
        }

        $this->mailHelperClient->reboot();

        EventQueue::addEvent(EventQueue::EVENT_SERVICE_RESTART, $this->getUser(), ['service' => 'mail-server']);
        $this->addFlash('success', 'Yeniden başlatma başlatıldı');

        return $this->redirectToRoute('panelix_mail');
    }

    // -------------------------------------------------------------------------
    // Posta kutuları, kuyruk, yönlendirme ve günlükler
    // -------------------------------------------------------------------------

    /**
     * Tum domainlerdeki mailbox + alias listesi.
     */
    public function mailboxes(Request $request): Response
    {
        return $this->mailListing($request);
    }

    private function mailListing(Request $request, array $context = []): Response
    {
        if ($context) {
            $query = ['domain' => $context['mailDomain']->domain(), 'tab' => $context['mailTab']];
            $detail = null;
            if ($context['mailTab'] === 'details') {
                $detail = $this->mailbox($context['mailDomain'], $request->query->getString('mailbox'));
            }
            if ($detail) {
                $lines = LogPage::size($request);
                $logs = LogPage::select($request, $this->mailRows(LogPage::WINDOW, $query['domain'], $detail->email()));
                if ($logs instanceof Response) {
                    return $logs;
                }
                $context += ['detail' => $detail, 'lines' => $lines] + $logs;
            }
            $request = $request->duplicate($query);
        }
        $selected = $request->attributes->get('owner');
        $name = $request->query->has('domain') ? $request->query->getString('domain') : null;
        $domains = $this->entityManager->getRepository(MailDomain::class)->createQueryBuilder('d')
            ->orderBy('d.domain', 'ASC');
        if (null !== $selected) {
            $domains->join(Domain::class, 'site', 'WITH', 'site.domainName = d.domain')
                ->andWhere('site.account = :owner')
                ->setParameter('owner', $selected);
        }
        if (null !== $name) {
            $domains->andWhere('d.domain = :name')->setParameter('name', $name);
        }

        $availableDomains = $domains->getQuery()->getResult();
        if (null !== $name) {
            if (!$availableDomains) {
                throw $this->createNotFoundException();
            }
        }

        $criteria = null !== $selected || null !== $name ? ['mailDomain' => $availableDomains] : [];
        $mailboxes = $availableDomains ? $this->entityManager->getRepository(Mailbox::class)
            ->findBy($criteria, ['localPart' => 'ASC']) : [];
        $aliases = $availableDomains ? $this->entityManager->getRepository(MailAlias::class)
            ->findBy($criteria, ['sourceLocalPart' => 'ASC']) : [];

        $aliasCounts = [];

        foreach ($aliases as $alias) {
            $key = $alias->sourceLocalPart() . '@' . ($alias->domain()?->domain() ?? '');

            $aliasCounts[$key] = ($aliasCounts[$key] ?? 0) + 1;
        }

        return $this->render('web/Mail/mailboxes.html.twig', $context + [
            'selectedAccount' => $selected,
            'mailDomains' => $availableDomains,
            'showAliases' => in_array($request->query->get('tab'), ['aliases', 'routing'], true),
            'mailboxes' => $mailboxes,
            'aliases' => $aliases,
            'aliasCounts' => $aliasCounts,
            'usedBytes' => array_sum(array_map(fn ($b) => $b->quotaBytes(), $mailboxes)),
        ]);
    }

    /**
     * postqueue bekleyen iletiler.
     */
    public function queue(Request $request): Response
    {
        return $this->queueView($this->accountContext($request));
    }

    /** @return array<string, string> */
    private function names(Account $account): array
    {
        $names = [];
        foreach ($account->domains() as $site) {
            $names[strtolower($site->getDomainName())] = $site->uuid();
        }

        return $names;
    }

    private function accountContext(Request $request): array
    {
        $account = $request->attributes->get('owner');
        if (null === $account) {
            return [];
        }
        $names = $this->names($account);
        $count = $this->entityManager->getRepository(Mailbox::class)->createQueryBuilder('m')
            ->select('COUNT(m.id)')->join('m.mailDomain', 'd')->where('LOWER(d.domain) IN (:names)')
            ->setParameter('names', array_keys($names))->getQuery()->getSingleScalarResult();

        return ['selectedAccount' => $account, 'mailboxCount' => (int) $count, 'mailNames' => $names];
    }

    private static function addressInScope(string $address, array $names): bool
    {
        $suffix = strrchr($address, '@');

        return $suffix !== false && isset($names[strtolower(substr($suffix, 1))]);
    }

    private function domainQueue(?string $name, ?array $names = null): ?array
    {
        $raw = $this->helperOrNull(fn () => $this->mailHelperClient->queueList());
        if (null === $raw) {
            return null;
        }
        $entries = $this->queueParser->parse($raw);
        if ($name !== null) {
            $names = [strtolower($name) => true];
        }
        if ($names === null) {
            return $entries;
        }

        $visible = [];
        foreach ($entries as $entry) {
            if (self::addressInScope($entry['sender'], $names)) {
                $visible[] = $entry;
                continue;
            }

            $recipients = array_filter($entry['recipients'], static fn (string $address): bool => self::addressInScope($address, $names));
            if (!$recipients) {
                continue;
            }

            // Postfix deletes the entire message, including deliveries outside this scope.
            if (count($recipients) !== count($entry['recipients'])) {
                $entry['recipients'] = array_values($recipients);
                $entry['reason'] = null;
                $entry['shared'] = true;
            }
            $visible[] = $entry;
        }

        return $visible;
    }

    private function queueView(array $context = []): Response
    {
        $entries = $this->domainQueue(isset($context['mailDomain']) ? $context['mailDomain']->domain() : null, $context['mailNames'] ?? null);

        return $this->render('web/Mail/queue.html.twig', $context + [
            'entries' => $entries ?? [],
            'queueCount' => count($entries ?? []),
            'queueAvailable' => $entries !== null,
        ]);
    }

    #[IsCsrfTokenValid('mail-queue-retry', tokenKey: '_csrf_token')]
    public function retryQueue(): Response
    {
        try {
            $this->mailHelperClient->flushQueue();
            $this->addFlash('success', 'Bekleyen iletiler için yeniden gönderim başlatıldı.');
        } catch (\Exception) {
            $this->addFlash('danger', 'Yeniden gönderim başlatılamadı.');
        }

        return $this->redirectToRoute('panelix_mail_queue');
    }

    #[IsCsrfTokenValid('mail-queue-clear', tokenKey: '_csrf_token')]
    public function clearQueue(): Response
    {
        try {
            $this->mailHelperClient->deleteQueueAll();
            $this->addFlash('success', 'Kuyruk temizlendi.');
        } catch (\Exception) {
            $this->addFlash('danger', 'Kuyruk temizlenemedi.');
        }

        return $this->redirectToRoute('panelix_mail_queue');
    }

    public function deleteMessage(Request $request, string $message, ?string $domain = null): Response
    {
        $owner = $request->attributes->get('owner');
        $mail = null === $domain ? null : $this->mailDomain($domain);
        $scope = $owner?->uuid() ?? $mail?->uuid() ?? 'root';
        if (!$this->isCsrfTokenValid('mail-queue-delete-'.$scope.'-'.$message, $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        $names = $owner ? $this->names($owner) : null;
        $entries = $this->domainQueue($domain, $names);
        if (null === $entries) {
            throw new ServiceUnavailableHttpException(null, 'Posta kuyruğu okunamadı.');
        }
        $entry = array_column($entries, null, 'message')[$message] ?? null;
        if (null === $entry || ($entry['shared'] ?? false)) {
            throw $this->createNotFoundException();
        }

        try {
            $this->mailHelperClient->deleteQueueMessage($message);
            $this->addFlash('success', 'İleti kuyruktan silindi.');
        } catch (\Exception) {
            $this->addFlash('danger', 'İleti kuyruktan silinemedi.');
        }

        if ($owner) {
            return $this->redirectToRoute('panelix_account_mail_queue', ['account' => $owner->uuid()]);
        }
        if ($mail) {
            return $this->redirectToRoute('panelix_mail_domain', ['domain' => $mail->domain(), 'tab' => 'queue']);
        }

        return $this->redirectToRoute('panelix_mail_queue');
    }

    /**
     * Yönlendirme kuralları ve Postfix taşıma tablosu.
     */
    public function routing(Request $request): Response
    {
        $context = $this->accountContext($request);
        $names = $context['mailNames'] ?? null;
        $domains = $this->domains($names, true);
        $query = $this->entityManager->getRepository(MailAlias::class)->createQueryBuilder('a')
            ->select('a', 'd')->join('a.mailDomain', 'd')->orderBy('a.sourceLocalPart', 'ASC');
        if (null !== $names) {
            $query->where('LOWER(d.domain) IN (:names)')->setParameter('names', array_keys($names));
        }
        $aliases = $query->getQuery()->getResult();

        return $this->render('web/Mail/routing.html.twig', $context + [
            'aliases' => $aliases,
            'domains' => $domains,
        ]);
    }

    /**
     * Relay ayarlarini Config tablosuna kaydet; helper varsa postfix reload dener.
     */
    #[IsCsrfTokenValid('panelix_mail_relay_save', tokenKey: '_csrf_token', methods: ['POST'])]
    public function relaySave(Request $request): Response
    {
        if (!$request->isMethod('POST')) {
            $config = $this->configuration();

            return $this->render('web/Mail/smtp.html.twig', [
                'relayHost' => $config['relay_host'] ?? '',
                'relayUser' => $config['relay_user'] ?? '',
                'relayTls' => ($config['relay_tls'] ?? '1') === '1',
            ]);
        }

        $host = trim($request->request->getString('relayHost'));
        $user = trim($request->request->getString('relayUser'));
        $password = $request->request->getString('relayPassword');
        if (($host !== '' && (!preg_match('/^([A-Za-z0-9.-]+):([0-9]{1,5})$/D', $host, $parts)
            || !filter_var($parts[1], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            || (int) $parts[2] < 1 || (int) $parts[2] > 65535))
            || preg_match('/[\r\n\x00]/', $user.$password)
            || ($host === '' && ($user !== '' || $password !== ''))) {
            $this->addFlash('danger', 'SMTP sunucusunu, bağlantı noktasını ve kullanıcı bilgilerini kontrol edin.');
            return $this->redirectToRoute('panelix_integration_smtp');
        }

        $existing = $this->configuration();
        $sameAccount = ($existing['relay_host'] ?? '') === $host && ($existing['relay_user'] ?? '') === $user;
        $this->setConfig('relay_host', $host);
        $this->setConfig('relay_user', $user);
        if ($password !== '' || !$sameAccount || $host === '') {
            $this->setConfig('relay_password', $password);
        }
        $this->setConfig('relay_tls', $request->request->getBoolean('relayTls') ? '1' : '0');
        $this->entityManager->flush();

        $reloaded = false;

        try {
            $this->mailHelperClient->reboot();
            $reloaded = true;
        } catch (\Exception $e) {
            // Helper yok — ayar yine de kaydedildi
        }

        $this->addFlash($reloaded ? 'success' : 'warning', $reloaded
            ? 'SMTP ayarları kaydedildi. Posta servisine yeniden başlatma isteği gönderildi.'
            : 'SMTP ayarları kaydedildi. Posta servisi yeniden başlatılamadı.');

        return $this->redirectToRoute('panelix_integration_smtp');
    }

    /**
     * mail.log akisi — seviye etiketli satirlar.
     */
    public function logs(Request $request): Response
    {
        return $this->logView($request, $this->accountContext($request));
    }

    private function logView(Request $request, array $context = []): Response
    {
        $lines = LogPage::size($request);
        $rows = $this->mailRows(LogPage::WINDOW, isset($context['mailDomain']) ? $context['mailDomain']->domain() : null);
        if (isset($context['mailNames'])) {
            $names = $context['mailNames'];
            $rows = array_filter($rows, static fn (array $row) => self::addressInScope($row['from'], $names) || self::addressInScope($row['to'], $names));
        }
        $result = LogPage::select($request, $rows);
        if ($result instanceof Response) {
            return $result;
        }

        return $this->render('web/Mail/logs.html.twig', $context + ['lines' => $lines] + $result);
    }

    private function mailRows(int $lines, ?string $domain, ?string $email = null): array
    {
        $content = $this->logReader->readSystemLog('mail', $lines);

        $rows = [];
        $senders = [];
        foreach (preg_split('/\r?\n/', rtrim($content)) as $line) {
            if ($line === '') {
                continue;
            }
            preg_match('/\b(\d{2}:\d{2}:\d{2})|T(\d{2}:\d{2}:\d{2})/', $line, $clock);
            preg_match('/postfix\/(\w+)\[\d+\]: ([A-Za-z0-9]+):/', $line, $event);
            preg_match('/\bfrom=<([^>]*)>/i', $line, $from);
            preg_match('/\bto=<([^>]*)>/i', $line, $to);
            preg_match('/\b([245]\d{2})[ -]\d\.\d/', $line, $code);
            $id = $event[2] ?? null;
            if ($id && $id !== 'NOQUEUE' && isset($from[1])) {
                $senders[$id] = $from[1];
            }
            $direction = match ($event[1] ?? '') {
                'smtpd', 'local', 'virtual', 'lmtp' => 'Gelen',
                'smtp' => 'Giden',
                default => '—',
            };
            $status = match (true) {
                preg_match('/status=deferred|timeout/i', $line) === 1 => 'Ertelendi',
                preg_match('/blocked|spam/i', $line) === 1 => 'Engellendi',
                preg_match('/status=bounced|reject/i', $line) === 1 => 'Reddedildi',
                str_contains($line, 'status=delivered') => 'Teslim edildi',
                str_contains($line, 'status=sent') => $direction === 'Gelen' ? 'Teslim edildi' : 'Gönderildi',
                str_contains($line, 'queue active') => 'Bekliyor',
                default => '—',
            };
            $rows[] = [
                'time' => $clock[2] ?? $clock[1] ?? '—', 'direction' => $direction,
                'from' => $from[1] ?? $senders[$id] ?? '—', 'to' => $to[1] ?? '—',
                'status' => $status, 'code' => $code[1] ?? null, 'msg' => $line,
            ];
        }

        if ($domain !== null) {
            $rows = array_filter($rows, static function (array $row) use ($domain, $email): bool {
                foreach ([$row['from'], $row['to']] as $address) {
                    if ($email !== null ? strcasecmp($address, $email) === 0 : str_ends_with(strtolower($address), '@'.strtolower($domain))) {
                        return true;
                    }
                }

                return false;
            });
        }

        return array_reverse($rows);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Mail helper çağrıları sunucuda çalışır (sudo + helper script); erişilemez
     * ortamlarda (geliştirme/Windows) null döner — sayfa 500 yerine açılır.
     */
    private function helperOrNull(callable $call): mixed
    {
        try {
            return $call();
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Panel config satırları (anahtar=değer) — relay ayarları ve genel ayarlar için.
     */
    private function configuration(): array
    {
        $map = [];

        foreach ($this->entityManager->getRepository(Config::class)->findAll() as $config) {
            $map[$config->configKey()] = $config->configValue();
        }

        return $map;
    }

    private function setConfig(string $key, string $value): void
    {
        $config = $this->entityManager->getRepository(Config::class)->findOneBy(['configKey' => $key]);

        if ($config === null) {
            $config = new Config();
            $config->setConfigKey($key);
            $this->entityManager->persist($config);
        }

        $config->setConfigValue($value);
    }

    private function managedDomain(Request $request, string $domain): MailDomain
    {
        $mail = $this->mailDomain($domain);
        $token = $request->attributes->getString('_route').'-'.$mail->uuid();
        if (!$this->isCsrfTokenValid($token, $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        return $mail;
    }

    private function mailDomain(string $domainName): MailDomain
    {
        $mailDomain = $this->entityManager->getRepository(MailDomain::class)->findOneBy(['domain' => $domainName]);

        if ($mailDomain === null) {
            throw $this->createNotFoundException();
        }

        return $mailDomain;
    }

    private function mailbox(MailDomain $domain, string $uuid): Mailbox
    {
        return $this->entityManager->getRepository(Mailbox::class)->findOneBy([
            'mailDomain' => $domain,
            'uuid' => Uuid::parse($uuid) ?? throw $this->createNotFoundException(),
        ]) ?? throw $this->createNotFoundException();
    }
}
