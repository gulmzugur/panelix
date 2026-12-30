<?php

declare(strict_types=1);

namespace App\Module\Site\Controller\Web;

use App\Module\Account\Entity\Account;
use App\Module\Account\Service\Accounts;
use App\Module\Panel\Service\EventQueue;
use App\Module\Site\Deleter\DomainDeleter;
use App\Module\Site\Entity\Domain;
use App\Module\Site\Entity\Subdomain;
use App\Module\Site\PhpFpm\Modules;
use App\Module\Site\PhpFpm\PoolCreator;
use App\Module\Site\Service\Ports;
use App\Module\Site\Service\RuntimeConfig;
use App\Module\Site\Subdomain\Subdomains;
use App\Module\WebServer\Nginx\Vhosts;
use App\Module\WebServer\Service\Waf;
use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/**
 * Domain detay — overview, nginx/vhost, subdomain, htaccess, php sekmeleri.
 */
class DomainController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Accounts $accounts,
        private readonly Subdomains $subdomains,
        private readonly PoolCreator $poolCreator,
        private readonly CommandExecutor $commandExecutor,
        private readonly Vhosts $vhosts,
        private readonly Waf $waf,
    ) {
    }

    #[IsCsrfTokenValid(new Expression('request.getBaseUrl() ~ request.getPathInfo()'), tokenKey: '_csrf_token')]
    public function optimize(Domain $site): Response
    {
        try {
            $this->addFlash('success', $this->vhosts->optimize($site, fn () => $this->entityManager->flush()));
        } catch (\DomainException $error) {
            $this->addFlash('warning', $error->getMessage());
        } catch (\Exception) {
            $this->addFlash('danger', 'Site optimizasyonu başarısız oldu. Nginx yapılandırmasını kontrol edin.');
        }

        return $this->redirectToRoute('panelix_domain', [
            'account' => $site->account()->uuid(),
            'domain' => $site->getDomainName(),
        ]);
    }

    // -------------------------------------------------------------------------
    // Overview / settings
    // -------------------------------------------------------------------------

    public function view(Domain $site, \App\Module\Monitoring\Service\LogReader $logs): Response
    {
        $hour = (new \DateTimeImmutable())->setTime((int)date('H'), 0);
        $buckets = [];
        for ($i = 23; $i >= 0; --$i) {
            $buckets[$hour->modify("-$i hours")->getTimestamp()] = 0;
        }
        $raw = $logs->readDomainLog($site, 'access', 2000);
        foreach (explode("\n", $raw) as $line) {
            if (!preg_match('/\[([^\]]+)\] "[^"]*" \d{3} (\d+)/', $line, $matches)) {
                continue;
            }
            $date = \DateTimeImmutable::createFromFormat('d/M/Y:H:i:s O', $matches[1]);
            if ($date) {
                $bucket = $date->setTime((int)$date->format('H'), 0)->getTimestamp();
                if (isset($buckets[$bucket])) {
                    $buckets[$bucket] += (int)$matches[2];
                }
            }
        }
        $deployments = $this->entityManager->getRepository(\App\Module\Deploy\Entity\Deployment::class);

        return $this->render('web/Domain/view.html.twig', [
            'domain' => $site,
            'deployments' => $deployments->findBy(['domain' => $site], ['createdAt' => 'DESC'], 4),
            'hours' => array_map(static fn ($stamp) => date('H:i', $stamp), array_keys($buckets)),
            'bytes' => array_values($buckets),
        ]);
    }

    /**
     * Tüm siteler (tüm hesaplardaki domainler).
     */
    public function sites(?Request $request = null, ?Account $owner = null): Response
    {
        $uuid = $request?->query->getString('account') ?? '';
        if ($owner === null && $uuid !== '') {
            $owner = $this->accounts->find($uuid)
                ?? throw $this->createNotFoundException();
        }
        $query = $this->entityManager->createQueryBuilder()
            ->select('d', 'a', 'zone')
            ->from(Domain::class, 'd')
            ->leftJoin('d.account', 'a')
            ->leftJoin('d.cloudflareZone', 'zone')
            ->orderBy('d.domainName', 'ASC');
        $releaseQuery = $this->entityManager->createQueryBuilder()
            ->select('site.uuid AS siteUuid, MAX(r.createdAt) AS published')
            ->from(\App\Module\Deploy\Entity\Deployment::class, 'r')
            ->join('r.domain', 'site')
            ->where('r.status = :success')
            ->setParameter('success', \App\Module\Deploy\Entity\Deployment::STATUS_SUCCESSFUL)
            ->groupBy('site.uuid');
        if ($owner) {
            $query->where('d.account = :account')->setParameter('account', $owner);
            $releaseQuery->andWhere('site.account = :account')->setParameter('account', $owner);
        }
        $domains = $query->getQuery()->getResult();
        $releases = $releaseQuery->getQuery()->getArrayResult();

        $owners = [];
        foreach ($domains as $site) {
            $owners[$site->getDomainName()] = $site->account()?->id();
        }
        $children = $roots = [];
        foreach ($domains as $site) {
            $parent = explode('.', $site->getDomainName(), 2)[1] ?? '';
            if (isset($owners[$parent]) && $owners[$parent] === $site->account()?->id()) {
                $children[$parent][] = $site;
            } else {
                $roots[] = $site;
            }
        }

        return $this->render('web/Domain/sites.html.twig', [
            'roots' => $roots,
            'children' => $children,
            'domains' => $domains,
            'published' => array_column($releases, 'published', 'siteUuid'),
            'account' => $owner,
            'accounts' => $owner ? [$owner] : $this->entityManager->getRepository(Account::class)->findBy([], ['name' => 'ASC']),
        ]);

    }

    /**
     * Websites & Domains — hiyerarşik liste.
     * Hiyerarşi alan adından
     * türetilir: adı mevcut bir domainle biten kayıt onun altında gösterilir.
     */
    public function domains(): Response
    {
        $all = $this->entityManager->getRepository(Domain::class)->findBy([], ['domainName' => 'ASC']);

        $byName = [];

        foreach ($all as $domain) {
            $byName[strtolower((string) $domain->getDomainName())] = $domain;
        }

        $roots = [];

        foreach ($all as $domain) {
            $name = strtolower((string) $domain->getDomainName());
            $parent = null;
            $parts = explode('.', $name, 2);

            if (count($parts) === 2 && isset($byName[$parts[1]])) {
                $parent = $byName[$parts[1]];
            }

            if ($parent !== null) {
                $roots[$parent->getDomainName()]['children'][] = $domain;
            } else {
                $roots[$name]['domain'] = $domain;
                $roots[$name]['children'] = $roots[$name]['children'] ?? [];
            }
        }

        ksort($roots);

        return $this->render('web/Domain/domains.html.twig', ['roots' => $roots]);
    }

    #[IsCsrfTokenValid(new Expression('request.getBaseUrl() ~ request.getPathInfo()'), tokenKey: '_csrf_token', methods: ['POST'])]
    public function settings(Request $request, Domain $site): Response
    {
        $domain = $site->getDomainName();
        if ($request->isMethod('GET') && $request->query->get('view') === 'nginx') {
            return $this->redirectToRoute('panelix_domain_nginx_settings', [
                'account' => $site->account()->uuid(), 'domain' => $domain,
            ]);
        }
        if ($request->isMethod('POST') && $request->request->has('siteAccess')) {
            $this->denyAccessUnlessGranted('ROLE_ADMIN');
            $choice = $request->request->getString('siteAccess');
            if (!in_array($choice, ['suspend', 'resume'], true)) {
                throw $this->createNotFoundException();
            }
            $content = $this->readVhost('/etc/nginx/sites-enabled/'.$domain.'.conf');
            if (!$content || !hash_equals(hash('sha256', $content), $request->request->getString('revision'))) {
                $this->addFlash('danger', 'Site yapılandırması değişti veya okunamadı. Sayfayı yenileyin.');
                return $this->redirectToRoute('panelix_domain_settings', ['account' => $request->attributes->get('account'), 'domain' => $domain]);
            }
            $site->setWebSuspended($choice === 'suspend');
            try {
                $this->vhosts->update($site, $content, fn () => $this->entityManager->flush());
            } catch (\Throwable) {
                $this->entityManager->clear();
                $this->addFlash('danger', 'Web erişimi değiştirilemedi. NGINX yapılandırmasını kontrol edin.');
                return $this->redirectToRoute('panelix_domain_settings', ['account' => $request->attributes->get('account'), 'domain' => $domain]);
            }
            EventQueue::addEvent(EventQueue::EVENT_DOMAIN_UPDATE, $this->getUser(), ['domainName' => $domain, 'action' => $choice]);
            $this->addFlash('success', $choice === 'suspend' ? 'Site askıya alındı.' : 'Site yeniden etkinleştirildi.');

            return $this->redirectToRoute('panelix_domain_settings', ['account' => $request->attributes->get('account'), 'domain' => $domain]);
        }

        if ($request->isMethod('POST')) {
            $single = $request->request->getString('singleSetting');
            if ($single !== '') {
                $enabled = $request->request->getBoolean('enabled');
                match ($single) {
                    'https' => $site->setHttpToHttps($enabled),
                    'www' => $site->setWwwRedirect($enabled),
                    'isolation' => $site->setSiteIsolationEnabled($enabled),
                    'pagespeed' => $site->setPageSpeedEnabled($enabled),
                    default => throw $this->createNotFoundException(),
                };
            } else {
                $site->setHttpToHttps($request->request->getBoolean('httpToHttps', false));
            }
            if ($single === '' && !$request->request->getBoolean('redirectOnly')) {
                $site->setWwwRedirect($request->request->getBoolean('wwwRedirect', false));
                $site->setSiteIsolationEnabled($request->request->getBoolean('siteIsolation', false));
                $site->setAllowTrafficFromCloudflareOnly($request->request->getBoolean('cloudflareOnly', false));
                $site->setPageSpeedEnabled($request->request->getBoolean('pageSpeed', false));

                if ($request->request->get('pageSpeedSettings') !== null) {
                    $site->setPageSpeedSettings((string)$request->request->get('pageSpeedSettings'));
                }
            }

            try {
                $this->vhosts->update($site, null, fn () => $this->entityManager->flush());
            } catch (\Throwable) {
                $this->entityManager->clear();
                $this->addFlash('danger', 'NGINX değişikliği uygulanamadı. Kuralları kontrol edin.');
                return $this->redirectToRoute('panelix_domain_settings', ['account' => $request->attributes->get('account'), 'domain' => $domain]);
            }

            EventQueue::addEvent(EventQueue::EVENT_DOMAIN_UPDATE, $this->getUser(), ['domainName' => $domain, 'action' => 'settings']);
            $this->addFlash('success', 'Alan adı ayarları güncellendi');

            return $this->redirectToRoute('panelix_domain', ['account' => $request->attributes->get('account'), 'domain' => $domain]);
        }

        $content = ($this->isGranted('ROLE_ADMIN') || $this->isGranted('ROLE_SUPER_ADMIN'))
            ? $this->readVhost('/etc/nginx/sites-enabled/'.$domain.'.conf')
            : null;

        $mailboxes = $this->entityManager->getRepository(\App\Module\Mail\Entity\Mailbox::class)
            ->createQueryBuilder('m')->select('COUNT(m.id)')->join('m.mailDomain', 'md')
            ->where('md.domain = :name')->setParameter('name', $domain)->getQuery()->getSingleScalarResult();

        return $this->render('web/Domain/settings.html.twig', [
            'mailboxCount' => $mailboxes,
            'domain' => $site, 'vhost' => $content, 'revision' => hash('sha256', $content ?? ''),
        ]);
    }

    private function readVhost(string $file): ?string
    {
        $command = new \App\Shared\System\Command\CatFileCommand();
        $command->setFile($file);
        try {
            $this->commandExecutor->execute($command, 20);

            return $command->output();
        } catch (\Exception) {
            return null;
        }
    }

    // -------------------------------------------------------------------------
    // Nginx vhost (görüntüleme + düzenleme)
    // -------------------------------------------------------------------------

    #[IsCsrfTokenValid(new Expression('request.getBaseUrl() ~ request.getPathInfo()'), tokenKey: '_csrf_token', methods: ['POST'])]
    public function vhost(Request $request, Domain $site): Response
    {
        $domain = $site->getDomainName();
        $file = '/etc/nginx/sites-enabled/' . $domain . '.conf';

        if (!$this->isGranted('ROLE_ADMIN') && !$this->isGranted('ROLE_SUPER_ADMIN')) {
            throw $this->createAccessDeniedException();
        }
        $previous = $this->readVhost($file);
        if ($previous === null) {
            return new JsonResponse(['error' => 'Vhost file not found'], 404);
        }
        if (!$request->isMethod('POST')) {
            return new JsonResponse(['domainName' => $domain, 'file' => $file, 'content' => $previous]);
        }
        $content = $request->request->getString('content');
        if (trim($content) === '' || !hash_equals(hash('sha256', $previous), $request->request->getString('revision'))) {
            $this->addFlash('danger', 'Yapılandırma boş veya başka bir oturumda değiştirildi.');
        } else {
            try {
                $this->vhosts->update($site, $content);
                EventQueue::addEvent(EventQueue::EVENT_DOMAIN_UPDATE, $this->getUser(), ['domainName' => $domain, 'action' => 'vhost']);
                $this->addFlash('success', 'NGINX yapılandırması kaydedildi.');
            } catch (\Exception) {
                $this->addFlash('danger', 'NGINX yapılandırması uygulanamadı.');
            }
        }

        return $this->redirectToRoute('panelix_domain_nginx_settings', ['account' => $site->account()->uuid(), 'domain' => $domain]);
    }

    // -------------------------------------------------------------------------
    // Subdomain yönetimi
    // -------------------------------------------------------------------------

    public function subdomains(Domain $site): Response
    {
        return $this->render('web/Domain/subdomains.html.twig', ['domain' => $site]);
    }

    public function newSubdomain(Request $request, Domain $site): Response
    {
        $input = $request->request;
        if (!$this->isCsrfTokenValid('subdomain-new-'.$site->uuid(), $input->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        try {
            if ($input->has('prefix')) {
                $prefix = strtolower(trim($input->getString('prefix')));
                if (!preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D', $prefix)) {
                    throw new \InvalidArgumentException('Yalnızca alt alan adı önekini girin.');
                }
                $input->set('host', $prefix.'.'.$site->getDomainName());
            }
            $record = $this->subdomains->create($site, [
                'host' => $input->getString('host'),
                'type' => $input->getString('type', Subdomain::TYPE_APPLICATION),
                'rootDirectory' => $input->getString('rootDirectory'),
                'redirectUrl' => $input->getString('redirectUrl'),
                'reverseProxyUrl' => $input->getString('reverseProxyUrl'),
                'httpToHttps' => $input->getBoolean('httpToHttps', true),
            ]);
            EventQueue::addEvent(EventQueue::EVENT_SUBDOMAIN_ADD, $this->getUser(), [
                'domainName' => $site->getDomainName(),
                'host' => $record->host(),
            ]);
            $this->addFlash('success', 'Alt alan adı oluşturuldu. DNS ve sertifika durumunu SSL Sertifikaları bölümünden takip edebilirsiniz.');
        } catch (\InvalidArgumentException $error) {
            $this->addFlash('danger', $error->getMessage());
        } catch (\Exception) {
            $this->addFlash('danger', 'Alt alan adı oluşturulamadı.');
        }

        return $this->redirectToRoute('panelix_domain_subdomains', [
            'account' => $site->account()->uuid(),
            'domain' => $site->getDomainName(),
        ]);
    }

    public function deleteSubdomain(Request $request, Domain $site, string $subdomain): Response
    {
        $domain = $site->getDomainName();
        $record = $this->entityManager->getRepository(Subdomain::class)->findOneBy([
            'domain' => $site,
            'uuid' => strtolower($subdomain),
        ]) ?? throw $this->createNotFoundException();

        if (!$this->isCsrfTokenValid('subdomain-delete-'.$record->uuid(), $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        $this->subdomains->delete($record);
        EventQueue::addEvent(EventQueue::EVENT_SUBDOMAIN_DELETE, $this->getUser(), ['domainName' => $domain, 'host' => $record->host()]);
        $this->addFlash('success', 'Alt alan adı silindi.');

        return $this->redirectToRoute('panelix_domain_subdomains', ['account' => $site->account()->uuid(), 'domain' => $domain]);
    }

    // -------------------------------------------------------------------------
    // .htaccess
    // -------------------------------------------------------------------------

    #[IsCsrfTokenValid(new Expression('request.getBaseUrl() ~ request.getPathInfo()'), tokenKey: '_csrf_token', methods: ['POST'])]
    public function htaccess(Request $request, Domain $site): Response
    {
        $domain = $site->getDomainName();
        if ($request->isMethod('POST')) {
            $site->setHtaccessRules((string)$request->request->get('htaccessRules'));
            $site->setHtaccessEnabled($request->request->getBoolean('htaccessEnabled', false));
            try {
                $this->vhosts->update($site, null, fn () => $this->entityManager->flush());
            } catch (\Throwable) {
                $this->entityManager->clear();
                $this->addFlash('danger', 'NGINX değişikliği uygulanamadı. Kuralları kontrol edin.');
                return $this->redirectToRoute('panelix_domain_nginx_settings', ['account' => $request->attributes->get('account'), 'domain' => $domain, '_fragment' => 'htaccess']);
            }

            EventQueue::addEvent(EventQueue::EVENT_DOMAIN_UPDATE, $this->getUser(), ['domainName' => $domain, 'action' => 'htaccess']);
            $this->addFlash('success', 'Htaccess kuralları kaydedildi');

            return $this->redirectToRoute('panelix_domain_nginx_settings', ['account' => $request->attributes->get('account'), 'domain' => $domain, '_fragment' => 'htaccess']);
        }

        return new JsonResponse([
            'domainName' => $domain,
            'htaccessEnabled' => $site->htaccessEnabled(),
            'htaccessRules' => $site->htaccessRules(),
        ]);
    }

    // -------------------------------------------------------------------------
    // PHP
    // -------------------------------------------------------------------------

    private function changePhpRuntime(Domain $site, string $target, string $version, int $port): void
    {
        $previous = clone $site;
        $previous->setPhpSettings(clone $site->phpSettings());
        $php = $site->phpSettings();
        if ($target === 'php') {
            if ($php->phpVersion() === $version) {
                throw new \InvalidArgumentException('Farklı bir PHP sürümü seçin.');
            }
            $php->setPhpVersion($version);
            $php->setPoolPort($this->poolCreator->nextPoolPort());
        } else {
            if ($site->deploySettings() || !$site->deployments()->isEmpty()) {
                throw new \InvalidArgumentException('Yayın geçmişi olan uygulamalarda ayrı bir geçiş planı gerekir.');
            }
            Ports::check($this->entityManager->getConnection(), $port);
            $this->entityManager->remove($php);
            $site->setPhpSettings(null);
            $site->setWebSuspended(true);
            $site->setType($target);
            $site->setVhostTemplate($target);
            $site->setRuntimeOptions(['version' => $version]);
            if ($target === 'nodejs') {
                $node = new \App\Module\Site\Entity\NodejsSettings();
                $node->setNodejsVersion($version);
                $node->setPort($port);
                $node->setNpmStartCommand('PATH=/opt/panelix-runtimes/node-'.$version.'/bin:/usr/local/bin:/usr/bin:/bin npm start');
                $site->setNodejsSettings($node);
            } elseif ($target === 'python') {
                $python = new \App\Module\Site\Entity\PythonSettings();
                $python->setPythonVersion($version);
                $python->setPort($port);
                $python->setStartCommand('gunicorn app:app');
                $site->setPythonSettings($python);
            } else {
                if ($port < 20000 || $port > 29999) {
                    throw new \InvalidArgumentException('Go portu 20000–29999 aralığında olmalı.');
                }
                $site->setGoPort($port);
            }
        }

        try {
            if ($target === 'php') {
                $this->poolCreator->createPool($site);
            }
            $this->vhosts->update($site, null, fn () => $this->entityManager->flush());
        } catch (\Throwable $exception) {
            if ($target === 'php') {
                $this->poolCreator->deletePool($site);
            }
            throw $exception;
        }
        try {
            $this->poolCreator->deletePool($previous);
        } catch (\Throwable) {
            $this->addFlash('warning', 'Eski PHP havuzunun kaldırıldığını doğrulayın.');
        }
    }

    public function php(Domain $site, \App\Module\Panel\Service\RuntimeVersion $versions): Response
    {
        $version = $site->phpSettings()?->phpVersion();

        $vhost = null;
        if (in_array($site->type(), ['static', 'reverse-proxy'], true) && $this->isGranted('ROLE_ADMIN')) {
            $vhost = $this->readVhost('/etc/nginx/sites-enabled/'.$site->getDomainName().'.conf');
        }

        $info = \App\Module\Site\Service\RuntimeInfo::fields($site, $vhost);
        $installed = in_array($site->type(), ['nodejs', 'python', 'go', 'php'], true) ? $versions->installed($site->type()) : [];
        $current = $site->nodejsSettings()?->nodejsVersion() ?? $site->pythonSettings()?->pythonVersion();

        return $this->render('web/Domain/runtime.html.twig', [
            'info' => $info,
            'values' => RuntimeConfig::values($site, $info),
            'versions' => array_unique(array_filter([...$installed, $current])),
            'domain' => $site,
            'modules' => Modules::list($version),
            'goVersion' => $site->type() === 'go' ? ($site->runtimeOptions()['version'] ?? $versions->preferred('go')) : null,
        ]);
    }

    public function phpSettings(Request $request, Domain $site, \App\Module\Panel\Service\RuntimeVersion $versions): Response
    {
        $domain = $site->getDomainName();
        $phpSettings = $site->phpSettings();

        if ($request->isMethod('POST') && $request->request->has('targetRuntime')) {
            $this->denyAccessUnlessGranted('ROLE_ADMIN');
            if (!$this->isCsrfTokenValid('runtime-change-'.$site->uuid(), $request->request->getString('_csrf_token'))
                || !$request->request->getBoolean('confirmRuntime')) {
                throw $this->createAccessDeniedException();
            }
            try {
                [$target, $version] = array_pad(explode(':', $request->request->getString('targetRuntime'), 2), 2, '');
                if (!$phpSettings || $site->type() !== 'php' || !$site->account()->active()
                    || !in_array($target, ['php', 'nodejs', 'python', 'go'], true)
                    || !in_array($version, $versions->installed($target), true)
                    || !$site->subdomains()->isEmpty() || !$site->supervisorProcesses()->isEmpty()) {
                    throw new \InvalidArgumentException('Sürümü doğrulayın. Bağlı alt alan adları veya çalışan süreçler ayrı geçiş gerektirir.');
                }
                $this->changePhpRuntime($site, $target, $version, $request->request->getInt('port'));
                EventQueue::addEvent(EventQueue::EVENT_DOMAIN_UPDATE, $this->getUser(), ['domainName' => $domain, 'action' => 'runtime-change', 'runtime' => $target, 'version' => $version]);
                $this->addFlash('success', $target === 'php' ? 'PHP sürümü değiştirildi.' : 'Tür değiştirildi. Uygulamayı yayımlayıp site erişimini yeniden açın.');
            } catch (\Throwable $error) {
                error_log(sprintf('Runtime transition failed for %s (%s in %s:%d)', $domain, $error::class, basename($error->getFile()), $error->getLine()));
                $this->entityManager->clear();
                $this->addFlash('danger', $error instanceof \InvalidArgumentException ? $error->getMessage() : 'Geçiş tamamlanamadı. Site yapılandırmasını kontrol edin.');
            }
            return $this->redirectToRoute('panelix_domain_php', ['account' => $request->attributes->get('account'), 'domain' => $domain]);
        }

        if ($request->isMethod('POST') && $request->request->has('modulesVersion')) {
            $this->denyAccessUnlessGranted('ROLE_ADMIN');
            $version = $phpSettings?->phpVersion();
            if (!$version || $version !== $request->request->getString('modulesVersion')
                || !$this->isCsrfTokenValid('modules-'.$domain.'-'.$version, $request->request->getString('_csrf_token'))) {
                throw $this->createAccessDeniedException();
            }

            try {
                $changes = $request->request->all('changes');
                Modules::update($this->commandExecutor, $version, $changes);
                EventQueue::addEvent(EventQueue::EVENT_PHP_SETTINGS_UPDATE, $this->getUser(), [
                    'domainName' => $domain, 'version' => $version, 'modules' => $changes,
                ]);
                $this->addFlash('success', 'PHP-FPM eklentileri güncellendi.');
            } catch (\InvalidArgumentException|\RuntimeException) {
                $this->addFlash('danger', 'Eklentiler güncellenemedi. Modül durumlarını ve PHP-FPM hizmetini kontrol edin.');
            }

            return $this->redirectToRoute('panelix_domain_php', [
                'account' => $site->account()->uuid(), 'domain' => $domain, '_fragment' => 'modules',
            ]);
        }

        if ($phpSettings === null) {
            $this->denyAccessUnlessGranted('ROLE_ADMIN');
            if (!$request->isMethod('POST') || !$this->isCsrfTokenValid('runtime-'.$domain, $request->request->getString('_csrf_token'))) {
                throw $this->createAccessDeniedException();
            }
            $type = $site->type();
            try {
                $installed = in_array($type, ['nodejs', 'python', 'go', 'php'], true) ? $versions->installed($type) : [];
                $version = $site->nodejsSettings()?->nodejsVersion() ?? $site->pythonSettings()?->pythonVersion();
                $data = RuntimeConfig::parse($site, $request->request, array_filter([...$installed, $version]));
                $old = RuntimeConfig::values($site, []);
                if (isset($data['port']) && $old['port'] !== $data['port']) {
                    Ports::check($this->entityManager->getConnection(), $data['port'], $site->id());
                }
                if ($type === 'go' && $old['service'] !== $data['service']) {
                    foreach ($site->supervisorProcesses() as $process) {
                        if (in_array($process->name(), [$old['service'], $data['service']], true)) {
                            throw new \InvalidArgumentException('Etkin Supervisor servisi yeniden adlandırılamaz.');
                        }
                    }
                }
                if (isset($data['port'])) {
                    $activePort = $old['activePort'] ?? $old['port'];
                    if ($activePort !== $data['port']) {
                        $data['activePort'] = $activePort;
                    }
                }
                RuntimeConfig::apply($site, $data);
                if (isset($data['port'])) {
                    $this->entityManager->flush();
                } else {
                    $this->vhosts->update($site, null, fn () => $this->entityManager->flush());
                }
                EventQueue::addEvent(EventQueue::EVENT_DOMAIN_UPDATE, $this->getUser(), ['domainName' => $domain, 'action' => 'runtime']);
                $this->addFlash('success', isset($data['port'])
                    ? 'Uygulama ayarları kaydedildi. Değişiklikler sonraki yayında uygulanacak.'
                    : 'Çalışma ortamı kaydedildi ve NGINX güncellendi.');
            } catch (\InvalidArgumentException $e) {
                $this->entityManager->clear();
                $this->addFlash('danger', $e->getMessage());
            } catch (\Throwable) {
                $this->entityManager->clear();
                $this->addFlash('danger', 'Çalışma ortamı uygulanamadı. Site ayarlarını ve NGINX hizmetini kontrol edin.');
            }

            return $this->redirectToRoute('panelix_domain_php', ['account' => $request->attributes->get('account'), 'domain' => $domain]);
        }

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('runtime-'.$domain, $request->request->getString('_csrf_token'))) {
                throw $this->createAccessDeniedException();
            }
            foreach (['memoryLimit', 'uploadMaxFileSize', 'postMaxSize'] as $field) {
                if ($request->request->has($field) && !preg_match('/^(?:-1|[0-9]+[KMG]?)$/iD', $request->request->getString($field))) {
                    throw new \Symfony\Component\HttpKernel\Exception\BadRequestHttpException('Geçersiz PHP limiti.');
                }
            }
            $phpSettings->setPmMaxChildren(max(1, $request->request->getInt('pmMaxChildren', $phpSettings->pmMaxChildren())));
            $phpSettings->setPmMaxRequests(max(0, $request->request->getInt('pmMaxRequests', $phpSettings->pmMaxRequests())));
            $phpSettings->setPmProcessIdleTimeout(max(1, $request->request->getInt('pmProcessIdleTimeout', $phpSettings->pmProcessIdleTimeout())));
            $phpSettings->setOpcacheEnable($request->request->getBoolean('opcacheEnable', $phpSettings->opcacheEnable()));
            $phpSettings->setMemoryLimit((string)$request->request->get('memoryLimit', $phpSettings->memoryLimit()));
            $phpSettings->setMaxExecutionTime((int)$request->request->get('maxExecutionTime', $phpSettings->maxExecutionTime()));
            $phpSettings->setMaxInputTime((int)$request->request->get('maxInputTime', $phpSettings->maxInputTime()));
            $phpSettings->setMaxInputVars((int)$request->request->get('maxInputVars', $phpSettings->maxInputVars()));
            $phpSettings->setPostMaxSize((string)$request->request->get('postMaxSize', $phpSettings->postMaxSize()));
            $phpSettings->setUploadMaxFileSize((string)$request->request->get('uploadMaxFileSize', $phpSettings->uploadMaxFileSize()));
            $phpSettings->setAdditionalConfiguration($request->request->get('additionalConfiguration') !== null ? (string)$request->request->get('additionalConfiguration') : $phpSettings->additionalConfiguration());

            $this->entityManager->flush();

            $this->poolCreator->updatePool($site);

            EventQueue::addEvent(EventQueue::EVENT_PHP_SETTINGS_UPDATE, $this->getUser(), ['domainName' => $domain]);
            $this->addFlash('success', 'Çalışma ortamı kaydedildi.');

            return $this->redirectToRoute('panelix_domain_php', ['account' => $request->attributes->get('account'), 'domain' => $domain]);
        }

        return $this->redirectToRoute('panelix_domain_php', ['account' => $request->attributes->get('account'), 'domain' => $domain]);
    }

    #[IsCsrfTokenValid(new Expression('request.getBaseUrl() ~ request.getPathInfo()'), tokenKey: '_csrf_token', methods: ['POST'])]
    public function phpFpm(Request $request, Domain $site): Response
    {
        $domain = $site->getDomainName();
        $phpSettings = $site->phpSettings();

        if ($phpSettings === null) {
            return new JsonResponse(['error' => 'Domain is not a PHP site'], 400);
        }

        if ($request->isMethod('POST')) {
            $phpSettings->setPmMaxChildren((int)$request->request->get('pmMaxChildren', $phpSettings->pmMaxChildren()));
            $phpSettings->setPmProcessIdleTimeout((int)$request->request->get('pmProcessIdleTimeout', $phpSettings->pmProcessIdleTimeout()));
            $phpSettings->setPmMaxRequests((int)$request->request->get('pmMaxRequests', $phpSettings->pmMaxRequests()));

            $this->entityManager->flush();
            $this->poolCreator->updatePool($site);

            EventQueue::addEvent(EventQueue::EVENT_PHP_SETTINGS_UPDATE, $this->getUser(), ['domainName' => $domain, 'action' => 'fpm']);
            $this->addFlash('success', 'PHP-FPM havuzu güncellendi');

            return $this->redirectToRoute('panelix_domain', ['account' => $request->attributes->get('account'), 'domain' => $domain]);
        }

        return $this->redirectToRoute('panelix_domain_php', ['account' => $request->attributes->get('account'), 'domain' => $domain]);
    }

    #[IsCsrfTokenValid(new Expression('request.getBaseUrl() ~ request.getPathInfo()'), tokenKey: '_csrf_token', methods: ['POST'])]
    public function phpIni(Request $request, Domain $site): Response
    {
        $domain = $site->getDomainName();
        $phpSettings = $site->phpSettings();

        if ($phpSettings === null) {
            return new JsonResponse(['error' => 'Domain is not a PHP site'], 400);
        }

        if ($request->isMethod('POST')) {
            $phpSettings->setAdditionalConfiguration((string)$request->request->get('additionalConfiguration'));
            $this->entityManager->flush();
            $this->poolCreator->updatePool($site);

            EventQueue::addEvent(EventQueue::EVENT_PHP_SETTINGS_UPDATE, $this->getUser(), ['domainName' => $domain, 'action' => 'ini']);
            $this->addFlash('success', 'PHP ini güncellendi');

            return $this->redirectToRoute('panelix_domain', ['account' => $request->attributes->get('account'), 'domain' => $domain]);
        }

        return $this->redirectToRoute('panelix_domain_php', ['account' => $request->attributes->get('account'), 'domain' => $domain]);
    }

    public function delete(Request $request, Domain $site, DomainDeleter $deleter): Response
    {
        $domain = $site->getDomainName();
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('delete-site-'.$domain, $request->request->getString('_csrf_token'))
                || $request->request->getString('confirm') !== $domain) {
                throw $this->createAccessDeniedException();
            }
            $account = $request->attributes->getString('account');
            try {
                $deleter->delete($site);
                $this->entityManager->remove($site);
                $this->entityManager->flush();
            } catch (\DomainException $error) {
                $this->addFlash('danger', $error->getMessage());

                return $this->redirectToRoute('panelix_domain', ['account' => $account, 'domain' => $domain]);
            } catch (\Throwable) {
                $this->addFlash('danger', 'Silme tamamlanamadı. Site kaynaklarını kontrol edin.');

                return $this->redirectToRoute('panelix_domain', ['account' => $account, 'domain' => $domain]);
            }
            EventQueue::addEvent(EventQueue::EVENT_DOMAIN_DELETE, $this->getUser(), ['domainName' => $domain]);
            $this->addFlash('success', 'Site silindi.');

            return $this->redirectToRoute('panelix_account', ['account' => $account]);
        }

        return $this->render('web/Domain/delete.html.twig', [
            'domain' => $site,
        ]);
    }

    #[IsCsrfTokenValid(new Expression('request.getBaseUrl() ~ request.getPathInfo()'), tokenKey: '_csrf_token', methods: ['POST'])]
    public function nginxSettings(Request $request, Domain $site, \App\Module\WebServer\Nginx\Renderer $renderer): Response
    {
        $domain = $site->getDomainName();
        if ($request->isMethod('POST')) {
            if (!$this->isGranted('ROLE_ADMIN') && !$this->isGranted('ROLE_SUPER_ADMIN')) {
                throw $this->createAccessDeniedException();
            }
            $site->setAdditionalNginxSettings((string)$request->request->get('additionalNginxSettings'));
            $site->setHttpToHttps($request->request->getBoolean('httpToHttps', false));

            try {
                $this->vhosts->update($site, null, fn () => $this->entityManager->flush());
            } catch (\Throwable) {
                $this->entityManager->clear();
                $this->addFlash('danger', 'NGINX değişikliği uygulanamadı. Kuralları kontrol edin.');
                return $this->redirectToRoute('panelix_domain_nginx_settings', ['account' => $request->attributes->get('account'), 'domain' => $domain]);
            }

            EventQueue::addEvent(EventQueue::EVENT_DOMAIN_UPDATE, $this->getUser(), ['domainName' => $domain, 'action' => 'nginx-settings']);
            $this->addFlash('success', 'Nginx ayarları güncellendi');

            return $this->redirectToRoute('panelix_domain_nginx_settings', ['account' => $request->attributes->get('account'), 'domain' => $domain]);
        }

        $file = '/etc/nginx/sites-enabled/'.$domain.'.conf';
        $templates = [];
        $content = null;
        if ($this->isGranted('ROLE_ADMIN') || $this->isGranted('ROLE_SUPER_ADMIN')) {
            $content = $this->readVhost($file);
            foreach (['static' => 'Statik site', 'spa' => 'Tek sayfa uygulaması', 'reverse-proxy' => 'Ters proxy', 'generic' => 'PHP-FPM'] as $type => $label) {
                $preview = clone $site;
                $preview->setVhostTemplate($type === 'spa' ? 'static' : $type);
                try {
                    $template = $renderer->render($preview);
                    if ($type === 'spa') {
                        $template = str_replace('index index.html;', 'index index.html;'.PHP_EOL.'  location / { try_files $uri $uri/ /index.html; }', $template);
                    }
                    $templates[$label] = $template;
                } catch (\RuntimeException|\InvalidArgumentException) {
                    // Bazı kurulumlarda yalnız kullanılan uygulamanın şablonu bulunur.
                }
            }
        }

        return $this->render('web/Domain/nginx-settings.html.twig', [
            'domain' => $site, 'vhost' => $content, 'file' => $file, 'templates' => $templates,
            'revision' => hash('sha256', $content ?? ''),
        ]);
    }

    // -------------------------------------------------------------------------
    // Serialize helpers
    // -------------------------------------------------------------------------

    private function serializeDomain(Domain $domain): array
    {
        return [
            'uuid' => $domain->uuid(),
            'domainName' => $domain->getDomainName(),
            'type' => $domain->type(),
            'user' => $domain->user(),
            'userHome' => $domain->userHome(),
            'rootDirectory' => $domain->root(),
            'httpToHttps' => $domain->httpToHttps(),
            'wwwRedirect' => $domain->wwwRedirect(),
            'siteIsolationEnabled' => $domain->siteIsolationEnabled(),
            'pageSpeedEnabled' => $domain->pageSpeedEnabled(),
            'htaccessEnabled' => $domain->htaccessEnabled(),
            'vhostTemplate' => $domain->template(),
            'subdomainCount' => $domain->subdomains()->count(),
            'databaseCount' => $domain->databases()->count(),
            'cronJobCount' => $domain->cronJobs()->count(),
            'createdAt' => $domain->created()?->format(\DateTimeInterface::ATOM),
        ];
    }

    private function serializePhpSettings(\App\Module\Site\Entity\PhpSettings $phpSettings): array
    {
        return [
            'phpVersion' => $phpSettings->phpVersion(),
            'poolPort' => $phpSettings->poolPort(),
            'memoryLimit' => $phpSettings->memoryLimit(),
            'maxExecutionTime' => $phpSettings->maxExecutionTime(),
            'maxInputTime' => $phpSettings->maxInputTime(),
            'maxInputVars' => $phpSettings->maxInputVars(),
            'postMaxSize' => $phpSettings->postMaxSize(),
            'uploadMaxFileSize' => $phpSettings->uploadMaxFileSize(),
            'pmMaxChildren' => $phpSettings->pmMaxChildren(),
            'pmProcessIdleTimeout' => $phpSettings->pmProcessIdleTimeout(),
            'pmMaxRequests' => $phpSettings->pmMaxRequests(),
            'opcacheEnable' => $phpSettings->opcacheEnable(),
        ];
    }

    // -------------------------------------------------------------------------
    // Gelişmiş ayarlar: WAF, rate limit, error pages, headers, compression
    // -------------------------------------------------------------------------

    /**
     * Gelişmiş web ayarları (headless JSON).
     */
    public function advancedSettings(Request $request, Domain $site): Response
    {
        $domain = $site->getDomainName();
        if ($request->getPreferredFormat('json') === 'html') {
            return $this->render('web/Domain/advanced.html.twig', [
                'domain' => $site, 'modsecurity' => Waf::modsecurityAvailable(),
            ]);
        }

        return new JsonResponse([
            'domainName' => $domain,
            'waf' => [
                'modsecurityAvailable' => Waf::modsecurityAvailable(),
                'enabled' => $site->wafEnabled(),
                'managedRulesEnabled' => $site->wafRulesEnabled(),
            ],
            'rateLimit' => [
                'enabled' => $site->rateLimitEnabled(),
                'requests' => $site->rateLimitRequests(),
                'burst' => $site->rateLimitBurst(),
            ],
            'errorPages' => [
                'enabled' => $site->errorPagesEnabled(),
                'pages' => $site->errorPages(),
            ],
            'customHeaders' => [
                'enabled' => $site->customHeadersEnabled(),
                'headers' => $site->customHeaders(),
            ],
            'compression' => [
                'gzip' => $site->gzipEnabled(),
                'brotli' => $site->brotliEnabled(),
            ],
        ]);
    }

    /**
     * Gelişmiş ayarları kaydeder (POST): vhost'u yeniden üretir
     * (nginx -t + rollback), WAF/rate-limit dosyalarını yazar, nginx reload.
     */
    public function advancedSettingsSave(Request $request, Domain $site): Response
    {
        $domain = $site->getDomainName();
        if (!$request->isMethod('POST')) {
            return new JsonResponse(['status' => 'POST required']);
        }

        if (!$this->isCsrfTokenValid('advanced:'.$domain, $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
        $previous = clone $site;
        $data = $request->request;
        foreach (['wafEnabled', 'wafRulesEnabled', 'rateLimitEnabled', 'errorPagesEnabled', 'customHeadersEnabled', 'gzipEnabled', 'brotliEnabled'] as $field) {
            if ($data->has($field)) {
                if ($field === 'wafEnabled' && $data->getBoolean($field) && !Waf::modsecurityAvailable()) {
                    throw new \Symfony\Component\HttpKernel\Exception\BadRequestHttpException();
                }
                $site->{'set'.ucfirst($field)}($data->getBoolean($field));
            }
        }
        foreach (['rateLimitRequests' => 1, 'rateLimitBurst' => 0] as $field => $minimum) {
            if ($data->has($field)) {
                $value = $data->getInt($field);
                if ($value < $minimum || $value > 1000000) {
                    throw new \Symfony\Component\HttpKernel\Exception\BadRequestHttpException();
                }
                $site->{'set'.ucfirst($field)}($value);
            }
        }
        foreach (['errorPages', 'customHeaders'] as $field) {
            if (!$data->has($field)) {
                continue;
            }
            $entries = json_decode($data->getString($field), true);
            if (!is_array($entries) || count($entries) > 64) {
                throw new \Symfony\Component\HttpKernel\Exception\BadRequestHttpException();
            }
            foreach ($entries as $code => $entry) {
                $valid = $field === 'errorPages'
                    ? (is_int($code) && $code >= 400 && $code <= 599 && is_string($entry)
                        && preg_match('#^/[a-zA-Z0-9._/-]{1,200}$#D', $entry) && !str_contains($entry, '..'))
                    : (is_array($entry) && is_string($entry['name'] ?? null) && is_string($entry['value'] ?? null)
                        && preg_match('/^[A-Za-z0-9-]{1,64}$/D', $entry['name'])
                        && preg_match('/^[^\x00-\x1f;"\'$\\\\{}]{1,200}$/D', $entry['value']));
                if (!$valid) {
                    throw new \Symfony\Component\HttpKernel\Exception\BadRequestHttpException();
                }
            }
            $site->{'set'.ucfirst($field)}($entries);
        }

        try {
            $this->waf->apply($site);
            $this->vhosts->update($site, null, fn () => $this->entityManager->flush());
            EventQueue::addEvent(EventQueue::EVENT_DOMAIN_UPDATE, $this->getUser(), ['domainName' => $domain, 'type' => 'advanced-settings']);
            $this->addFlash('success', 'Web koruması ve HTTP ayarları kaydedildi.');
        } catch (\Throwable) {
            $this->entityManager->clear();
            $this->waf->apply($previous);
            $this->vhosts->update($previous);
            $this->addFlash('danger', 'Ayarlar uygulanamadı. Önceki yapılandırma geri yüklendi.');
        }

        $params = ['account' => $request->attributes->get('account'), 'domain' => $domain];
        if ($request->request->getString('from') === 'firewall') {
            $params['from'] = 'firewall';
        }

        return $this->redirectToRoute('panelix_domain_advanced_settings', $params);
    }
}
