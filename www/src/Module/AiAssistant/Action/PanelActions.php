<?php

declare(strict_types=1);

namespace App\Module\AiAssistant\Action;

use App\Module\Account\Entity\Account;
use App\Module\Account\Entity\AccountUser;
use App\Module\AiAssistant\Application\WordPress;
use App\Module\AiAssistant\Platform\Platform;
use App\Module\AiAssistant\Provider\Gateway;
use App\Module\AiAssistant\Provider\Requests;
use App\Module\AiAssistant\Review\BackupReview;
use App\Module\AiAssistant\Review\LogSamples;
use App\Module\AiAssistant\Security\Ledger;
use App\Module\AiAssistant\Web\FileChanges;
use App\Module\AiAssistant\Web\LandingPage;
use App\Module\AiAssistant\Web\WebTarget;
use App\Module\Backup\Service\Archiver;
use App\Module\Database\Entity\Database;
use App\Module\Database\Service\Databases;
use App\Module\FileManager\Service\Files;
use App\Module\Panel\Entity\User;
use App\Module\Panel\Service\EventQueue;
use App\Module\Site\Entity\Domain;
use App\Module\Site\Service\Provisioning;
use App\Module\Site\Subdomain\Subdomains;
use App\Shared\Security\AccountPolicy;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\Security\Core\User\UserInterface;

final class PanelActions
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AccountPolicy $policy,
        private readonly Provisioning $provisioning,
        private readonly Files $files,
        private readonly Archiver $archiver,
        private readonly Databases $databases,
        private readonly Subdomains $subdomains,
        private readonly Platform $system,
        private readonly Ledger $ledger,
        private readonly Hosting $hosting,
        private readonly Administration $admin,
        private readonly FileChanges $changes,
        private readonly WordPress $wordpress,
        private readonly LogSamples $logs,
        private readonly Requests $requests,
        private readonly Gateway $gateway,
    ) {
    }

    public function owners(UserInterface $user): array
    {
        if ($user instanceof AccountUser && $user->account()?->active()) {
            return [$user->account()->uuid() => $user->account()];
        }
        $owners = [];
        if ($this->root($user)) {
            foreach ($this->em->getRepository(Account::class)->findBy(['status' => Account::STATUS_ACTIVE], ['name' => 'ASC']) as $account) {
                $owners[$account->uuid()] = $account;
            }
        }

        return $owners;
    }

    private function root(UserInterface $user): bool
    {
        return $user instanceof User && $user->enabled() && in_array(User::ROLE_SUPER_ADMIN, $user->getRoles(), true);
    }

    public function landing(string $question, array $sites, string $selected, UserInterface $user): ?array
    {
        if (!preg_match('/\b(co+ming\s*soon|yak[ıi]nda)\b/iu', $question, $match)
            || !preg_match('/\b(?:html|sayfa\w*|page)\b/iu', $question)
            || !preg_match('/\b(?:yapalım|yap|hazırla|oluştur|ekle|tasarla|create|build)\b/iu', $question)
            || preg_match('/\?|nasıl|örnek|taslak|yapma|oluşturma|sil\b|statik site|site ekle|yedek|dns\b/iu', $question)) {
            return null;
        }
        $title = preg_match('/^c/i', $match[1]) ? 'Coming Soon' : 'Yakında';
        $step = ['op' => 'page', 'name' => 'index.html', 'title' => $title];
        if (preg_match('~\b[\w-]+\.html\b~iu', $question, $file)) {
            if (str_contains($question, '/'.$file[0])) {
                return null;
            }
            $step['name'] = $file[0];
        }
        return $this->plan('[PANELIX:plan]'.json_encode([$step]), $question, $sites, $selected, $user);
    }

    public function plan(string $answer, string $question, array $sites, string $selected, UserInterface $user): ?array
    {
        if (!preg_match('/^\s*\[PANELIX:plan\]\s*(?:\x60{3}json)?(.*)$/is', $answer, $match)) {
            return null;
        }
        $steps = json_decode(trim($match[1], " \n\r\t\x60"), true, 8);
        if (!is_array($steps) || !array_is_list($steps) || !$steps || count($steps) > 6) {
            throw new \DomainException('İşlem planı okunamadı. Daha az adımla tekrar deneyin.');
        }
        foreach ($steps as &$step) {
            if (!is_array($step) || !is_string($step['op'] ?? null) || !is_string($step['name'] ?? '') || !is_string($step['text'] ?? '')) {
                throw new \DomainException('İşlem adı veya hedefi eksik.');
            }
            if ($step['op'] === 'file' && str_ends_with($step['name'] ?? '', '.html')) {
                if (str_contains((string) ($step['text'] ?? ''), '<')) {
                    throw new \DomainException('HTML kaynağı için kod taslağı isteyin. Yayınlamak için sayfa başlığını ve açıklamasını yazın.');
                }
                $step['op'] = 'page';
            }
            if ($step['op'] === 'page') {
                $step['name'] = ($step['name'] ?? '') ?: 'index.html';
                if (preg_match('/\b(art|sanat\w*|artistik|poster)\b/iu', $question)) {
                    $step['type'] = 'art';
                }
            }
        }
        unset($step);
        $web = WebTarget::bind($steps, $question, $sites, $selected);
        if (count($steps) > 6) {
            throw new \DomainException('Alt alan adı dahil en fazla altı adım seçin.');
        }
        $steps = array_map(Operations::normalize(...), $steps);
        $ops = array_column($steps, 'op');
        $target = 'site';
        if (array_intersect($ops, Operations::ROOT) && !$this->root($user)) {
            throw new \DomainException('Bu işlem root yetkisi gerektiriyor.');
        }
        if (count($steps) > 1 && (array_intersect($ops, ['restore', 'deleteSite', 'analyze', 'wordpress', 'verify'])
            || (in_array('site', $ops, true) && array_intersect($ops, Operations::SNAPSHOT)))) {
            throw new \DomainException('Bu işlem için ayrı plan oluşturun.');
        }
        if (array_intersect($ops, Operations::SERVER)) {
            if (count($steps) !== 1 || !$this->root($user)) {
                throw new \DomainException('Servis işlemleri yalnızca root tarafından tek adımda uygulanabilir.');
            }
            $target = 'server';
        } elseif (in_array('site', $ops, true)) {
            if ($ops[0] !== 'site' || count(array_keys($ops, 'site', true)) !== 1
                || !preg_match('~(?<![\w.-])'.preg_quote($steps[0]['name'], '~').'(?![\w-])~i', $question)) {
                throw new \DomainException('Yeni site için tam alan adını isteğinizde belirtin.');
            }
            $target = 'account';
        }
        if ($target === 'site' && !$sites) {
            throw new \DomainException('Önce bir site ekleyin.');
        }
        if ($target === 'site') {
            $matches = array_filter($sites, static fn (Domain $site) =>
                preg_match('~(?<![\w.-])'.preg_quote($site->getDomainName(), '~').'(?![\w-])~i', $question));
            if (count($matches) > 1 || ($matches && $selected && !isset($matches[$selected]))) {
                throw new \DomainException('Tek bir site belirtin ve seçili siteyi kontrol edin.');
            }
            if (count($matches) === 1) {
                $selected = array_key_first($matches);
            }
        }
        $bound = $target === 'site' && isset($sites[$selected]) ? $selected : '';
        $lines = array_map(static function (array $step): string {
            $label = match ($step['op']) {
                'verify' => 'Son yedek arşivini doğrula', 'backup' => 'Site yedeği oluştur ve doğrula', 'optimize' => 'Veritabanı istatistiklerini yenile',
                'site' => 'Site oluştur', 'page' => 'Sayfa oluştur', 'file' => 'Dosya oluştur',
                'folder' => 'Klasör oluştur', 'database' => 'Veritabanı oluştur',
                'subdomain' => 'Statik alt alan adı ekle', 'service' => 'Servis işlemi',
                default => Operations::LABELS[$step['op']],
            };
            return '['.Operations::risk($step).'] '.$label.' · '.$step['name'].($step['type'] ? ' · '.$step['type'] : '')
                .($step['title'] ? "\n".$step['title'] : '').($step['text'] !== '' ? "\n".$step['text'] : '');
        }, $steps);

        $risks = array_map(Operations::risk(...), $steps);
        $high = in_array('Yüksek', $risks, true);
        $password = (bool) array_filter($steps, static fn ($s) =>
            (in_array($s['op'], ['account', 'mail'], true) && $s['type'] === 'create')
            || ($s['op'] === 'wordpress' && $s['type'] === 'install'));
        if ($password && count($steps) !== 1) {
            throw new \DomainException('Parolalı işlemler tek adımda uygulanır.');
        }
        return [
            'local' => true, 'content' => 'Onay bekleyen işlemler'.($web ? ' · '.$web['host'] : '')."\n\n".implode("\n\n", $lines),
            'plan' => compact('web', 'target', 'steps', 'bound', 'high', 'password', 'risks') + [
                'previewRequired' => $web !== null || ($target === 'site' && in_array('page', $ops, true)) || (bool) array_intersect($ops, [...Operations::SNAPSHOT, 'analyze', 'verify']) || $high,
                'expires' => time() + 900],
        ];
    }

    private function resolve(array $plan, string $target, array $sites, UserInterface $user): array
    {
        $steps = array_map(Operations::normalize(...), $plan['steps']);
        $site = null;
        $account = null;
        if ($plan['target'] === 'account') {
            $account = $this->owners($user)[$target] ?? throw new \DomainException('Hesaba erişilemiyor.');
        } elseif ($plan['target'] === 'site') {
            if ($plan['bound'] !== '' && $plan['bound'] !== $target) {
                throw new \DomainException('Hedef site değişti.');
            }
            $site = $sites[$target] ?? throw new \DomainException('Siteye erişilemiyor.');
            $account = $site->account();
        }
        if (!$this->root($user) && (!$user instanceof AccountUser || !$user->enabled()
            || !$user->account()?->active() || $account?->uuid() !== $user->account()->uuid()
            || !$this->policy->allows($user, 'create') || !$this->policy->allows($user, 'files'))) {
            throw new \DomainException('Bu işlem için yetkiniz yok.');
        }
        if ($plan['target'] === 'server' && !$this->root($user)) {
            throw new \DomainException('Root yetkisi gerekiyor.');
        }
        $scope = $this->root($user) ? 'root:'.$user->uuid() : $account->uuid().':'.$user->uuid();
        foreach ($steps as $step) {
            if (in_array($step['op'], Operations::ROOT, true) && !$this->root($user)) {
                throw new \DomainException('Root yetkisi gerekiyor.');
            }
            $this->ledger->permit($scope, Operations::group($step));
            if ($step['op'] === 'edit' && preg_match('/\.(html|css)$/D', $step['name'])) {
                $this->ledger->permit($scope, 'code');
            }
        }
        $web = $plan['web'] ?? null;
        if ($site && (isset($plan['pages']) || in_array('page', array_column($steps, 'op'), true))) {
            if ($site->webSuspended()) {
                throw new \DomainException('Web erişimi askıda. Önce sitenin yayın durumunu kontrol edin.');
            }
            if (!$web && !in_array($site->type(), [Domain::TYPE_STATIC, Domain::TYPE_PHP], true)) {
                throw new \DomainException('Bu site uygulama veya proxy üzerinden yayın yapıyor. Statik bir site veya alt alan seçin.');
            }
        }
        if ($web) {
            if (!str_ends_with($web['host'], '.'.$site->getDomainName())) {
                throw new \DomainException('Ana alan adı değişti. Yeni plan oluşturun.');
            }
            $child = WebTarget::child($site, $web['host']);
            if ($child?->uuid() !== $web['id'] || (string) $child?->root() !== $web['root']
                || (!$child && $steps[0]['op'] !== 'subdomain')) {
                throw new \DomainException('Alt alan adı veya yayın dizini değişti. Yeni plan oluşturun.');
            }
        } elseif (count($steps) > 1 && in_array('subdomain', array_column($steps, 'op'), true)) {
            throw new \DomainException('Alt alan adını tam olarak belirterek yeni plan oluşturun.');
        }
        return [$steps, $site, $account, $scope];
    }

    public function preview(array $plan, string $target, array $sites, UserInterface $user): array
    {
        [$steps, $site, $account] = $this->resolve($plan, $target, $sites, $user);
        $plan['confirmedTarget'] = $target;
        $plan['confirmedOwner'] = $account?->uuid();
        $plan['resource'] = $plan['web']['host'] ?? $site?->getDomainName() ?? $account?->name() ?? 'Sunucu';
        $plan['snapshots'] = [];
        if ($site) {
            $plan['confirmedRoot'] = $site->root();
        }
        $plan['destinations'] = [];
        $pending = [];
        $web = $plan['web'] ?? null;
        $siteName = $web['host'] ?? $site?->getDomainName();
        foreach ($steps as $i => $step) {
            try {
                $name = $step['name'];
                if ($step['op'] === 'site') {
                    $siteName = $name;
                    \App\Module\Site\Service\HostNames::assertAvailable($this->em, strtolower($name), true);
                    if ($account->maxDomains() && $account->domains()->count() >= $account->maxDomains()) {
                        throw new \RuntimeException();
                    }
                }
                if ($step['op'] === 'subdomain' && $web) {
                    \App\Module\Site\Service\HostNames::assertAvailable($this->em, $web['host'], false);
                }
                $plan['destinations'][] = ($siteName ?: $plan['resource']).' → '.$name;
                if (in_array($step['op'], ['file', 'page', 'folder'], true)) {
                    $path = $site ? FileChanges::path($site, $name, $web) : 'htdocs/'.$name;
                    $exists = $site && (!$web || $web['id']) && !isset($pending[dirname($path)]) && $this->files->stat($site, $path);
                    if ($step['op'] === 'page') {
                        $html = LandingPage::render($step, $siteName);
                        $plan['pages'][$i] = $html;
                        if ($exists && !isset($pending[$path])) {
                            $step = ['op' => 'edit', 'name' => $name, 'text' => $html, 'type' => '', 'title' => ''];
                            $plan['steps'][$i] = $step;
                            $plan['high'] = true;
                            $plan['risks'][$i] = Operations::risk($step);
                            $plan['destinations'][$i] .= ' · Mevcut dosyanın üzerine yazılacak';
                            $this->resolve($plan, $target, $sites, $user);
                            $exists = false;
                        }
                    }
                    if (isset($pending[$path]) || $exists) {
                        throw new \RuntimeException();
                    }
                    $pending[$path] = true;
                }
                if (in_array($step['op'], Operations::SNAPSHOT, true)) {
                    $plan['snapshots'][$i] = $this->changes->preview($site, $step, $web);
                }
                if ($step['op'] === 'analyze') {
                    $plan['samples'] = $this->logs->samples($site);
                    if (!$plan['samples']) {
                        throw new \RuntimeException();
                    }
                }
                if ($step['op'] === 'verify') {
                    $plan['archive'] = BackupReview::archives($this->archiver, $site)[0]['file']
                        ?? throw new \DomainException('Bu site için doğrulanacak yerel yedek bulunamadı.');
                    $plan['destinations'][$i] = $siteName.' → '.$plan['archive'];
                }
                if ($step['op'] === 'restore' && !\App\Module\Backup\Service\ArchiveName::belongs($site, $step['name'])) {
                    throw new \RuntimeException();
                }
                if ($step['op'] === 'deleteSite' && $site->getDomainName() !== $step['name']) {
                    throw new \RuntimeException();
                }
            } catch (\DomainException $exception) {
                throw $exception;
            } catch (\Throwable) {
                throw new \DomainException('Önizleme hazırlanamadı. Hedefi, içeriği ve izinleri kontrol edin.');
            }
        }
        return $plan;
    }

    public function execute(array $plan, string $target, array $sites, UserInterface $user,
        array $connection, string $chat, string $approval, #[\SensitiveParameter] string $password = '',
        array $lines = [], bool $rollback = false): array
    {
        [$steps, $site, $account, $scope] = $this->resolve($plan, $target, $sites, $user);
        $resource = $plan['web']['host'] ?? $site?->getDomainName() ?? $account?->name() ?? 'Sunucu';
        if (($plan['previewRequired'] ?? true) && !isset($plan['confirmedTarget'])) {
            throw new \DomainException('Önizleme gerekli.');
        }
        if (isset($plan['confirmedTarget']) && ($plan['confirmedTarget'] !== $target || $plan['resource'] !== $resource
            || $plan['confirmedOwner'] !== $account?->uuid()
            || (array_key_exists('confirmedRoot', $plan) && $plan['confirmedRoot'] !== $site?->root()))) {
            throw new \DomainException('Hedef değişti. Yeni plan oluşturun.');
        }
        $report = [];
        $undo = [];
        $undoEntries = [];
        foreach ($steps as $i => $step) {
            ['name' => $name, 'type' => $type, 'op' => $op] = $step;
            $beforeUndo = count($undo);
            $entry = null;
            $state = 'ok';
            $params = ['name' => $name, 'type' => $type, 'titleHash' => hash('sha256', $step['title']),
                'textHash' => hash('sha256', $step['text']), 'targetId' => $target, 'step' => $i+1, 'rollback' => $rollback];
            if (in_array($op, ['site', 'restore', 'mail', 'account', 'firewall', 'cron', 'git', 'dns'], true)) {
                $params['argument'] = match ($op) {
                    'dns' => $step['title'], 'mail', 'account' => str_contains($step['text'], '@') ? '[email]' : $step['text'],
                    default => $step['text'],
                };
            }
            if ($op === 'cron') {
                $params['schedule'] = $step['title'];
            }
            if ($op === 'analyze') {
                $params['lines'] = array_keys(array_intersect_key($plan['samples'] ?? [], array_flip(array_filter($lines, 'is_string'))));
            }
            try {
                $entry = $this->ledger->begin($scope, $connection, $chat, $op, $plan['web']['host'] ?? $site?->getDomainName() ?? $resource, $approval, $params);
                if (in_array($op, ['docker', 'account', 'firewall'], true)) {
                    $report[] = $this->admin->run($step, $password);
                    continue;
                }
                if ($op === 'service' && $this->root($user)) {
                    $report[] = $this->service($name, $type, $user);
                    continue;
                }
                if ($op === 'site' && $account && !$site) {
                    $site = $this->provisioning->create($account, $type, new InputBag(['domainName' => $name, 'port' => (int)$step['text']]));
                    EventQueue::addEvent(EventQueue::EVENT_DOMAIN_ADD, $user, ['domainName' => $name, 'source' => 'assistant']);
                    $report[] = 'Site oluşturuldu · '.$site->getDomainName();
                    continue;
                }
                if (!$site || !$site->account()?->active()) {
                    throw new \DomainException('Siteye erişilemiyor.');
                }
                if ($op === 'analyze') {
                    $selected = array_intersect_key($plan['samples'] ?? [], array_flip(array_filter($lines, 'is_string')));
                    if (!$selected) {
                        throw new \DomainException('Kesit seçin.');
                    }
                    [$answer] = $this->requests->send($this->gateway, $scope, $chat, $connection, [['role' => 'user',
                        'content' => "Diagnose these redacted error categories in Turkish. Explain likely causes. For one safe remediation, you may propose a Panelix plan. ".json_encode($selected)]]);
                    $next = $this->plan($answer, '', [$site->uuid() => $site], $site->uuid(), $user);
                    if ($next && ($next['plan']['target'] !== 'site' || array_diff(array_column($next['plan']['steps'], 'op'), ['edit', 'backup', 'optimize', 'ssl']))) {
                        throw new \DomainException('Düzeltme için ayrı istek verin.');
                    }
                    $report[] = $next['content'] ?? $answer;
                    continue;
                }
                if (in_array($op, Operations::SNAPSHOT, true)) {
                    $report[] = $this->changes->apply($site, $step, $plan['snapshots'][$i] ?? [], $undo, $plan['web'] ?? null);
                    continue;
                }
                if ($op === 'code') {
                    if (!$this->files->stat($site, 'assistant-drafts')) {
                        $this->files->mkdir($site, 'assistant-drafts');
                    }
                    $path = 'assistant-drafts/'.$name;
                    $this->files->create($site, $path, $step['text']);
                    $undo[] = $this->changes->undoCreation($site, $path, $step['text']);
                    $report[] = 'Çalıştırılmayan taslak · ~/'.$path;
                    continue;
                }
                if ($op === 'wordpress') {
                    if ($type !== 'status') {
                        $copy = basename($this->archiver->create($site));
                        $this->archiver->verify($copy);
                        $report[] = 'Güvenlik yedeği · '.$copy;
                    }
                    $report[] = $this->wordpress->run($site, $step, $password);
                    continue;
                }
                if ($op === 'dns') {
                    $report[] = $this->admin->dns($site, $step);
                    continue;
                }
                if (isset(Operations::LABELS[$op])) {
                    $report[] = $this->hosting->run($site, $step, $password, $report);
                    continue;
                }
                if ($op === 'verify') {
                    $archive = $plan['archive'] ?? '';
                    if (!\App\Module\Backup\Service\ArchiveName::belongs($site, $archive)
                        || (BackupReview::archives($this->archiver, $site)[0]['file'] ?? null) !== $archive) {
                        throw new \DomainException('Yedek listesi değişti. Yeni önizleme oluşturun.');
                    }
                    $this->archiver->verify($archive);
                    $report[] = 'Arşiv yapısı doğrulandı · '.$archive."\nGeri yükleme denemesi yapılmadı.";
                    continue;
                }
                if ($op === 'backup') {
                    $archive = basename($this->archiver->create($site));
                    $this->archiver->verify($archive);
                    $report[] = 'Yedek doğrulandı · '.$archive;
                    continue;
                }
                if ($op === 'optimize') {
                    $database = $site->databases()->filter(static fn (Database $db) => $db->name() === $name)->first();
                    if (!$database) {
                        throw new \DomainException('Bu sitede veritabanı bulunamadı.');
                    }
                    $report[] = $name.' · '.$this->databases->optimize($database);
                    EventQueue::addEvent('DATABASE_OPTIMIZE', $user, ['domainName' => $site->getDomainName(), 'name' => $name, 'source' => 'assistant']);
                    continue;
                }
                $event = match ($op) {
                    'database' => EventQueue::EVENT_DATABASE_ADD,
                    'subdomain' => EventQueue::EVENT_SUBDOMAIN_ADD,
                    default => EventQueue::EVENT_FILE_MANAGER_CREATE,
                };
                if ($op === 'database') {
                    $this->databases->create($site, $name, $type, null);
                } elseif ($op === 'subdomain') {
                    $child = $this->subdomains->create($site, ['host' => $name, 'type' => 'static', 'rootDirectory' => isset($plan['web']) ? '' : $name]);
                    if (isset($plan['web']) && ($child->host() !== $plan['web']['host'] || (string) $child->root() !== $plan['web']['root'])) {
                        throw new \DomainException('Yayın dizini değişti.');
                    }
                } elseif (in_array($op, ['file', 'page', 'folder'], true)) {
                    $this->write($site, $step, $undo, $plan['web'] ?? null);
                } else {
                    throw new \DomainException('İşlem desteklenmiyor.');
                }
                EventQueue::addEvent($event, $user, ['domainName' => $site->getDomainName(), 'name' => $name, 'source' => 'assistant']);
                $report[] = 'Oluşturuldu · '.$name.' · '.($plan['web']['host'] ?? $site->getDomainName());
            } catch (\Throwable $e) {
                $state = 'error';
                if (!$entry && $e instanceof \DomainException) {
                    $entry = $this->ledger->begin($scope, $connection, $chat, 'denied', $resource, $approval, ['op' => $op]+$params);
                    $state = 'denied';
                }
                $reason = match (true) {
                    $e instanceof \DomainException && ($state === 'denied' || isset(Operations::LABELS[$op])) => $e->getMessage(),
                    $e instanceof \DomainException && in_array($op, ['service', 'optimize', 'site', 'verify'], true) => $e->getMessage(),
                    $op === 'verify' => 'Yedek doğrulanamadı. Arşivi ve depolama izinlerini kontrol edin.',
                    $op === 'backup' => 'Yedek oluşturulamadı veya doğrulanamadı. Yedekler ekranını kontrol edin.',
                    in_array($op, ['file', 'page', 'folder'], true) => 'Hedef mevcut olabilir. Üst dizini ve yazma izinlerini kontrol edin.',
                    $op === 'site' => 'Site kaydını, sistem kullanıcısını ve NGINX yapılandırmasını kontrol edin.',
                    default => 'İşlem sonucu doğrulanamadı. Panel kayıtlarını kontrol edin.',
                };
                $report[] = 'İşlem durdu · '.$name.' · '.$reason;
                if ($rollback) {
                    foreach (array_reverse($undo, true) as $index => $revert) {
                        [$undoId, $item] = $undoEntries[$index] ?? [$entry, $name];
                        try {
                            $revert();
                            $report[] = 'Geri alındı · '.$item;
                            $this->ledger->finish($undoId, 'rolled_back', 'Hata sonrası geri alındı');
                        } catch (\Throwable) {
                            $report[] = 'Geri alma başarısız · '.$item;
                            $this->ledger->finish($undoId, 'rollback_failed', 'Dosyayı kontrol edin');
                        }
                    }
                }
                break;
            } finally {
                if (count($undo) > $beforeUndo) {
                    $undoEntries[$beforeUndo] = [$entry, $name];
                }
                if ($entry) {
                    $this->ledger->finish($entry, $state, $state === 'ok' ? 'Tamamlandı' : $reason);
                }
            }
        }
        return ($next ?? []) + ['failed' => $state !== 'ok', 'role' => 'assistant', 'local' => true, 'site' => $op === 'deleteSite' ? '' : ($site?->uuid() ?? ''),
            'page' => 'panelix_domain', 'content' => implode("\n", $report)];
    }

    private function write(Domain $site, array $step, array &$undo, ?array $web): void
    {
        $path = FileChanges::path($site, $step['name'], $web);
        if ($step['op'] === 'folder') {
            $this->files->mkdir($site, $path);
            if (!$this->files->stat($site, $path)) {
                throw new \RuntimeException();
            }
            return;
        }
        $content = $step['text'];
        if ($step['op'] === 'page') {
            $content = LandingPage::render($step, $web['host'] ?? $site->getDomainName());
        }
        $this->files->create($site, $path, $content);
        $undo[] = $this->changes->undoCreation($site, $path, $content);
        if ($this->files->read($site, $path) !== $content) {
            throw new \DomainException('Dosya oluşturuldu fakat içerik doğrulanamadı.');
        }
    }

    private function service(string $name, string $type, UserInterface $user): string
    {
        $catalog = $this->system->servicesStatus();
        $name = array_column($catalog, 'serviceName', 'name')[$name] ?? $name;
        $status = fn () => array_column($this->system->servicesStatus(), 'status', 'serviceName')[$name] ?? 'not-installed';
        if ($status() === 'not-installed') {
            throw new \DomainException('Servis kurulu değil veya yönetim listesinde bulunmuyor.');
        }
        $this->system->changeService($name, $type);
        EventQueue::addEvent('SERVICE_'.strtoupper($type), $user, ['service' => $name, 'source' => 'assistant']);
        $state = $status();
        if ($state !== ($type === 'stop' ? 'inactive' : 'active')) {
            throw new \DomainException('Beklenen duruma geçmedi. Güncel durum · '.$state);
        }

        return $name.' · '.$type.' · '.$state;
    }
}
