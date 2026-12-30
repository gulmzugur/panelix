<?php

declare(strict_types=1);

namespace App\Module\Account\Controller\Web;

use App\Module\Account\Entity\Account;
use App\Module\Account\Entity\AccountUser;
use App\Module\Account\Service\Accounts;
use App\Module\Account\Service\Usage;
use App\Module\Deploy\Entity\Deployment;
use App\Module\Monitoring\Service\AccessLogAnalyzer;
use App\Module\Monitoring\Service\LogReader;
use App\Module\Panel\Entity\Event;
use App\Module\Panel\Service\EventQueue;
use App\Shared\Security\Credentials;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

final class AccountController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Usage $usage,
        private readonly Credentials $credentials,
    ) {
    }

    public function index(CacheInterface $cache): Response
    {
        $accounts = $this->entityManager->createQueryBuilder()
            ->select('a', 'd')
            ->from(Account::class, 'a')
            ->leftJoin('a.domains', 'd')
            ->orderBy('a.id', 'ASC')
            ->getQuery()->getResult();

        // İki koleksiyonu aynı sorguda birleştirmek her site için üyeleri tekrarlar.
        if ($accounts) {
            $this->entityManager->createQueryBuilder()
                ->select('a', 'u')
                ->from(Account::class, 'a')
                ->leftJoin('a.accountUsers', 'u')
                ->getQuery()->getResult();
        }

        return $this->render('web/Account/index.html.twig', [
            'accounts' => $accounts,
            'usage' => $this->usage->summary($accounts, $cache),
        ]);
    }

    public function new(Request $request): Response
    {
        if (!$request->isMethod('POST')) {
            return $this->redirectToRoute('panelix_accounts', ['new' => 1]);
        }

        $input = $request->request;
        if (!$this->isCsrfTokenValid('create-account', $input->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        $name = trim($input->getString('name'));
        $email = Credentials::email($input->getString('email'));
        $password = $input->getString('password');
        $status = $input->getString('status', Account::STATUS_ACTIVE);
        $values = compact('name', 'email', 'status');
        $invalid = !in_array($status, [Account::STATUS_ACTIVE, Account::STATUS_SUSPENDED], true)
            || '' === $name || mb_strlen($name) > 48 || !Credentials::valid($password)
            || !$this->credentials->available($email);

        $defaults = ['bandwidthLimitGB' => '500', 'maxDatabases' => '10'];
        foreach (['diskQuotaGB', 'bandwidthLimitGB', 'maxDomains', 'maxMailboxes', 'maxDatabases'] as $field) {
            if ($input->getBoolean('unlimited_'.$field)) {
                $values[$field] = null;
                continue;
            }
            $values[$field] = $input->getString($field, $defaults[$field] ?? '');
            if (!filter_var($values[$field], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000]])) {
                $invalid = true;
            }
        }
        if ($invalid) {
            $request->getSession()->getFlashBag()->set('account_input', [$values]);

            return $this->redirectToRoute('panelix_accounts', ['new' => 1]);
        }

        $account = new Account();
        $account->setName($name);
        $account->setStatus($status);
        $account->setMaxDatabases($values['maxDatabases'] === null ? null : (int) $values['maxDatabases']);
        $account->setDiskQuotaBytes($values['diskQuotaGB'] === null ? null : (int) $values['diskQuotaGB'] * 1073741824);
        $account->setBandwidthLimitBytes($values['bandwidthLimitGB'] === null ? null : (int) $values['bandwidthLimitGB'] * 1073741824);
        $account->setMaxDomains($values['maxDomains'] === null ? null : (int) $values['maxDomains']);
        $account->setMaxMailboxes($values['maxMailboxes'] === null ? null : (int) $values['maxMailboxes']);
        $account->setPreferences(['contact' => $email]);

        $owner = new AccountUser();
        $owner->setRole(AccountUser::ROLE_OWNER);
        $owner->setFirstName($name);
        $owner->setLastName('');
        $owner->setEmail($email);
        $owner->setPassword(Credentials::hash($password));
        $account->addAccountUser($owner);
        $this->entityManager->persist($account);
        $this->entityManager->flush();

        EventQueue::account(EventQueue::EVENT_ACCOUNT_ADD, $account, $this->getUser());
        $this->addFlash('success', 'Hesap oluşturuldu.');

        return $this->redirectToRoute('panelix_accounts');
    }

    private function latestResources(Account $account): array
    {
        return $this->entityManager->getConnection()->fetchAllAssociativeIndexed(
            <<<'SQL'
                SELECT d.uuid, u.id, u.cpu_percent AS cpu, u.memory_bytes AS ram, u.process_count AS processes
                FROM domain d
                JOIN domain_resource_usage u ON u.id = (
                    SELECT MAX(m.id) FROM domain_resource_usage m WHERE m.domain_id = d.id
                )
                WHERE d.account_id = ?
                SQL,
            [$account->id()],
        );
    }

    private function resourceChanges(Account $account, array $resources): array
    {
        if (!$resources || count($resources) !== $account->domains()->count()) {
            return [];
        }
        // Compare the same sites and anchor the previous sample to the one displayed.
        $previous = $this->entityManager->getConnection()->fetchAssociative(
            'SELECT COUNT(*) AS samples, SUM(p.cpu_percent) AS cpu, SUM(p.memory_bytes) AS ram
             FROM domain_resource_usage c JOIN domain d ON d.id = c.domain_id
             JOIN domain_resource_usage p ON p.id = (
                SELECT MAX(u.id) FROM domain_resource_usage u
                WHERE u.domain_id = c.domain_id AND u.id < c.id
             ) WHERE d.account_id = ? AND c.id IN (?)',
            [$account->id(), array_column($resources, 'id')],
            [ParameterType::INTEGER, ArrayParameterType::INTEGER]
        );
        if ((int) $previous['samples'] !== count($resources)) {
            return [];
        }

        $changes = [];
        foreach (['cpu', 'ram'] as $key) {
            if ($previous[$key] > 0) {
                $value = array_sum(array_column($resources, $key));
                $changes[$key] = round(100 * ($value - $previous[$key]) / $previous[$key], 1);
            }
        }

        return $changes;
    }

    private function availability(Account $account): ?array
    {
        $summary = $this->entityManager->getConnection()->fetchAssociative(
            'SELECT COUNT(*) AS samples,
                SUM(CASE WHEN s.http_status BETWEEN 200 AND 399 THEN 1 ELSE 0 END) AS successful
             FROM site_check s JOIN domain d ON d.id = s.domain_id
             WHERE d.account_id = ? AND s.measured_at BETWEEN ? AND ?',
            [$account->id(), time() - 30 * 86400, time()]
        );
        if (!$summary['samples']) {
            return null;
        }

        return [
            'percent' => round(100 * $summary['successful'] / $summary['samples'], 2),
            'failed' => $summary['samples'] - $summary['successful'],
            'samples' => $summary['samples'],
        ];
    }

    public function view(Account $owner, CacheInterface $cache, LogReader $logs, AccessLogAnalyzer $analyzer, Request $request): Response
    {
        if ($request->query->get('view') === 'services') {
            $this->denyAccessUnlessGranted('ROLE_ADMIN');

            return $this->render('web/Panel/directory.html.twig', [
                'heading' => 'Hesap Servisleri',
                'description' => 'Ayrıntıları görmek için bir kayıt seçin.',
                'account' => $owner,
                'serviceMenu' => true,
                'shortcuts' => [
                    ['Worker süreçleri', 'Supervisor', 'panelix_account', ['account' => $owner->uuid()], '#supervisor'],
                    ['Zamanlanmış Görevler', 'Cron', 'panelix_account', ['account' => $owner->uuid()], '#cron_jobs'],
                    ['Konteynerler', 'Docker', 'panelix_account_docker', ['account' => $owner->uuid(), 'section' => 'containers']],
                ],
            ]);
        }

        $resources = $this->latestResources($owner);
        $requests = $errors = $previous = 0;
        $complete = true;
        $available = false;
        foreach ($owner->domains() as $site) {
            $data = $cache->get('panel.access.'.$site->uuid(), function (ItemInterface $item) use ($site, $logs, $analyzer): array {
                $item->expiresAfter(60);

                return $analyzer->hourly($logs->readDomainLog($site, 'access', 2000));
            });
            $available = $available || $data['total'] !== null;
            $complete = $complete && $data['previous'] !== null;
            $requests += $data['total'] ?? 0;
            $previous += $data['previous'] ?? 0;
            $errors += $data['errors'];
        }

        $releases = $this->entityManager->createQueryBuilder()
            ->select('d.uuid AS siteUuid, MAX(r.createdAt) AS published')
            ->from(Deployment::class, 'r')
            ->join('r.domain', 'd')->where('d.account = :owner AND r.status = :success')
            ->setParameter('owner', $owner)
            ->setParameter('success', Deployment::STATUS_SUCCESSFUL)
            ->groupBy('d.uuid')->getQuery()->getArrayResult();

        return $this->render('web/Account/view.html.twig', [
            'releases' => array_column($releases, 'published', 'siteUuid'),
            'events' => $this->entityManager->getRepository(Event::class)->findBy(
                ['targetType' => 'account', 'targetId' => $owner->id()], ['id' => 'DESC'], 5
            ),
            'resources' => $resources,
            'resourceChanges' => $this->resourceChanges($owner, $resources),
            'availability' => $this->availability($owner),
            'requests' => $available ? $requests : null,
            'errors' => $errors,
            'requestChange' => $complete && $previous ? round(100 * ($requests - $previous) / $previous, 1) : null,
            'account' => $owner,
            'traffic' => $this->usage->daily($owner),
            'usage' => $this->usage->summary([$owner], $cache),
        ]);
    }

    /**
     * Kaynak Limitleri: hesap kota tanımları + domain
     * bazlı gerçek kullanım. Disk kullanımı DomainStatistics'ten (du), bant
     * genişliği DomainBandwidth toplayıcısından gelir; ölçülemeyen alan
     * "—" olarak basılır, uydurulmaz.
     */
    public function limits(Account $owner): Response
    {
        return $this->render('web/Account/limits.html.twig', [
            'resources' => $this->latestResources($owner),
            'account' => $owner,
        ] + $this->usage->limits($owner));
    }

    public function saveLimits(Request $request, Account $owner): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $input = $request->request;
        if (!$this->isCsrfTokenValid('account-limits-'.$owner->uuid(), $input->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        // Eksik alan korunur. Bilerek boş gönderilen alanın limiti kaldırılır.
        $values = [];
        foreach (['cores' => 100, 'ramMB' => 1048576, 'processes' => 1, 'diskGB' => 1073741824, 'bandwidthGB' => 1073741824] as $key => $scale) {
            if ($input->getBoolean('unlimited_'.$key)) {
                $values[$key] = null;
                continue;
            }
            if (!$input->has($key)) {
                continue;
            }
            $values[$key] = $this->limit($input->getString($key), $scale);
        }

        foreach ($values as $key => $value) {
            match ($key) {
                'cores' => $owner->setCpuQuotaPercent($value),
                'ramMB' => $owner->setRamQuotaBytes($value),
                'processes' => $owner->setMaxProcesses($value),
                'diskGB' => $owner->setDiskQuotaBytes($value),
                'bandwidthGB' => $owner->setBandwidthLimitBytes($value),
            };
        }

        $this->updated($owner, 'Kaynak limitleri kaydedildi.');

        return $this->redirectToRoute('panelix_account_limits', ['account' => $owner->uuid()]);
    }

    private function limit(string $value, int $scale): ?int
    {
        if ('' === $value) {
            return null;
        }

        $pattern = match ($scale) {
            100 => '/^\d+(?:\.\d{1,2})?$/D',
            1073741824 => '/^\d+(?:\.\d+)?$/D',
            default => '/^\d+$/D',
        };
        if (!preg_match($pattern, $value)) {
            throw new BadRequestHttpException('Geçersiz limit.');
        }

        $scaled = round((float) $value * $scale);
        if ($scaled < 1 || $scaled >= ($scale <= 100 ? 2147483648 : PHP_INT_MAX)) {
            throw new BadRequestHttpException('Geçersiz limit.');
        }

        return (int) $scaled;
    }

    public function settings(Request $request, Account $owner): Response
    {
        if (!$request->isMethod('POST')) {
            return $this->render('web/Account/settings.html.twig', ['account' => $owner]);
        }

        $input = $request->request;
        if (!$this->isCsrfTokenValid('account-settings-'.$owner->uuid(), $input->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
        if ($input->has('limits')) {
            throw new BadRequestHttpException('Kaynak limitlerini limitler sayfasından güncelleyin.');
        }

        $name = trim($input->getString('name', $owner->name()));
        if ('' === $name || mb_strlen($name) > 120) {
            throw new BadRequestHttpException('Geçersiz hesap adı.');
        }

        $preferences = $this->defaults($input, $owner);
        $quotas = $this->quotas($input);
        $status = $input->getString('status', $owner->status());
        if ($input->has('status')) {
            $this->denyAccessUnlessGranted('ROLE_ADMIN');
            if (!in_array($status, [Account::STATUS_ACTIVE, Account::STATUS_SUSPENDED], true)) {
                throw new BadRequestHttpException('Geçersiz hesap durumu.');
            }
        }

        if ($input->has('ownerEmail')) {
            $this->denyAccessUnlessGranted('ROLE_ADMIN');
            $member = $owner->owner();
            $email = Credentials::email($input->getString('ownerEmail'));
            if (!$member || !$this->credentials->available($email, $member)) {
                throw new BadRequestHttpException('Yönetici e-postası geçersiz veya kullanımda.');
            }
            if (($preferences['contact'] ?? '') === $member->email()) {
                $preferences['contact'] = $email;
            }
            $member->setEmail($email);
        }

        $owner->setName($name);
        $owner->setPreferences($preferences);
        $owner->setStatus($status);
        foreach ($quotas as $setter => $value) {
            $owner->$setter($value);
        }
        $this->updated($owner, 'Hesap güncellendi.');
        if ($input->getString('returnTo') === 'accounts' && $this->isGranted('ROLE_ADMIN')) {
            return $this->redirectToRoute('panelix_accounts');
        }

        return $this->redirectToRoute('panelix_account', ['account' => $owner->uuid()]);
    }

    private function defaults(InputBag $input, Account $owner): array
    {
        $preferences = $owner->preferences();
        if (!$input->has('defaultType')) {
            return $preferences;
        }

        $contact = trim($input->getString('contact'));
        $type = $input->getString('defaultType');
        $backup = $input->getString('backupPlan');
        if (('' !== $contact && !filter_var($contact, FILTER_VALIDATE_EMAIL))
            || !in_array($type, ['php', 'nodejs', 'python', 'go', 'static', 'reverse-proxy'], true)
            || !in_array($backup, ['daily', 'weekly', 'off'], true)) {
            throw new BadRequestHttpException('Geçersiz hesap ayarları.');
        }

        return array_replace($preferences, compact('contact', 'type', 'backup'));
    }

    private function quotas(InputBag $input): array
    {
        $quotas = [];
        foreach ([
            'maxDomains' => 'setMaxDomains',
            'maxMailboxes' => 'setMaxMailboxes',
            'maxDatabases' => 'setMaxDatabases',
            'maxContainers' => 'setMaxContainers',
            'cpuQuotaPercent' => 'setCpuQuotaPercent',
            'maxProcesses' => 'setMaxProcesses',
            'diskQuotaGB' => 'setDiskQuotaBytes',
            'bandwidthLimitGB' => 'setBandwidthLimitBytes',
            'ramQuotaGB' => 'setRamQuotaBytes',
        ] as $field => $setter) {
            if ($input->getBoolean('unlimited_'.$field)) {
                $this->denyAccessUnlessGranted('ROLE_ADMIN');
                $quotas[$setter] = null;
                continue;
            }
            $value = $input->getString($field);
            if ('' === $value) {
                continue;
            }
            $this->denyAccessUnlessGranted('ROLE_ADMIN');
            $amount = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
            if (false === $amount) {
                throw new BadRequestHttpException('Geçersiz kota.');
            }

            if (str_ends_with($field, 'GB')) {
                if (0 === $amount) {
                    continue;
                }
                $amount *= 1073741824;
            }
            $quotas[$setter] = $amount;
        }

        return $quotas;
    }

    private function updated(Account $owner, string $message): void
    {
        $this->entityManager->flush();
        EventQueue::account(EventQueue::EVENT_ACCOUNT_UPDATE, $owner, $this->getUser());
        $this->addFlash('success', $message);
    }

    public function delete(Request $request, Account $owner, Accounts $accounts): Response
    {
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('delete-account-'.$owner->uuid(), $request->request->getString('_csrf_token'))
                || $request->request->getString('confirm') !== $owner->name()) {
                throw $this->createAccessDeniedException();
            }
            $id = $owner->id();
            try {
                $accounts->delete($owner);
            } catch (\DomainException $error) {
                $this->addFlash('danger', $error->getMessage());

                return $this->redirectToRoute('panelix_account', ['account' => $owner->uuid()]);
            }

            EventQueue::addEvent(EventQueue::EVENT_ACCOUNT_DELETE, $this->getUser(), ['uuid' => $owner->uuid()], meta: [
                'target' => ['type' => 'account', 'id' => $id, 'label' => $owner->name()],
            ]);
            $this->addFlash('success', 'Hesap silindi.');

            return $this->redirectToRoute('panelix_accounts');
        }

        return $this->render('web/Account/delete.html.twig', [
            'account' => $owner,
        ]);
    }

    /**
     * Hesap etkinliği: hesabı hedefleyen
     * olayların zaman çizelgesi. Audit görünümüyle aynı Event kaynağını
     * okur; kopya kayıt üretilmez.
     */
    public function tool(Account $owner, string $tool): Response
    {
        [$route, $label] = match ($tool) {
            'security' => ['panelix_domain_security', 'Güvenlik'],
            'logs' => ['panelix_domain_logs', 'Kayıtlar'],
            'terminal' => ['panelix_domain_terminal', 'Terminal'],
            'cron' => ['panelix_domain_cron_jobs', 'Zamanlanmış Görevler'],
            'processes' => ['panelix_domain_supervisor', 'Arka Plan Süreçleri'],
            'files' => ['panelix_domain_file_manager', 'Dosya Yöneticisi'],
            'backups' => ['panelix_domain_backups', 'Yedekler'],
            'access' => ['panelix_domain_users', 'SSH / SFTP / FTP'],
            'ssl' => ['panelix_domain_certificates', 'SSL'],
            default => throw $this->createNotFoundException(),
        };
        if ($tool === 'terminal') {
            $this->denyAccessUnlessGranted('ROLE_ADMIN');
        }

        return $this->render('web/Account/tool.html.twig', [
            'account' => $owner,
            'destination' => $route,
            'label' => $label,
        ]);
    }

    public function activity(Account $owner): Response
    {
        $events = $this->entityManager->getRepository(Event::class)->findBy(
            ['targetType' => 'account', 'targetId' => $owner->id()],
            ['id' => 'DESC'],
            200
        );

        return $this->render('web/Account/activity.html.twig', [
            'events' => $events,
            'account' => $owner,
        ]);
    }
}
