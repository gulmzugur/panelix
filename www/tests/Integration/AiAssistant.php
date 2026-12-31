<?php

declare(strict_types=1);

use App\Kernel;
use App\Module\Account\Entity\Account;
use App\Module\Account\Entity\AccountUser;
use App\Module\AiAssistant\Provider\Gateway;
use App\Module\Panel\Service\Settings;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

require dirname(__DIR__, 2).'/vendor/autoload.php';
(new Dotenv())->load(dirname(__DIR__, 2).'/.env');
foreach (['APP_ENV' => 'test', 'APP_DEBUG' => '0', 'DATABASE_URL' => 'sqlite:///:memory:', 'APP_SECRET' => bin2hex(random_bytes(32))] as $name => $value) {
    $_SERVER[$name] = $_ENV[$name] = $value;
}
$kernel = new Kernel('test', false);
$kernel->boot();
$client = new KernelBrowser($kernel);
$client->disableReboot();
$container = $client->getContainer();
$em = $container->get('doctrine')->getManager();
$mock = new MockHttpClient([new MockResponse('{"choices":[{"message":{"content":"<script>unsafe()</script>\n[HTTPS:OFF]"}}]}'), new MockResponse('{"error":{"type":"FreeUsageLimitError","message":"secret-error"}}', [
    'http_code' => 429, 'response_headers' => ['Retry-After: 63'],
]), new MockResponse('{"choices":[{"message":{"content":"[PANELIX:cron]"}}]}'),
    new MockResponse('{"choices":[{"message":{"content":"[PANELIX:server]"}}]}'),
    new MockResponse("data: {\"choices\":[{\"delta\":{\"content\":\"A long streamed assistant response.\"}}]}\n\ndata: [DONE]\n\n", [
        'response_headers' => ['content-type: text/event-stream'],
    ]),
    ...array_map(static fn (array $steps) => new MockResponse(json_encode(['choices' => [['message' => [
        'content' => '[PANELIX:plan]'.json_encode($steps),
    ]]]])), [
        [['op' => 'site', 'type' => 'static', 'name' => 'soon.example.org'], ['op' => 'page', 'name' => 'index.html', 'title' => 'Yakında', 'text' => '<script>']],
        [['op' => 'file', 'name' => '../hidden.txt']],
        [['op' => 'service', 'name' => 'nginx', 'type' => 'restart']],
        [['op' => 'file', 'name' => 'test.txt', 'text' => 'test']],
        [['op' => 'edit', 'name' => 'hello.txt', 'title' => 'before', 'text' => 'after']],
        [['op' => 'deleteFile', 'name' => 'hello.txt']],
    ]),
    new MockResponse('{"choices":[{"message":{"content":"Verify the upstream."}}]}'),
    new MockResponse('{"choices":[{"message":{"content":"OK"}}]}'),
]);
$container->set(\App\Module\Monitoring\Service\LogReader::class, new class extends \App\Module\Monitoring\Service\LogReader {
    public function readDomainLog(\App\Module\Site\Entity\Domain $domain, string $type, int $lines = 100): string
    {
        return "connection refused user=secret-log-password\nfatal error API_KEY=fixture-secret-key";
    }
});
$docker = new class extends \App\Module\Docker\Service\Docker {
    public array $calls = [];
    public function __construct() {}
    public function listContainers(): ?array
    {
        return [['id' => str_repeat('a', 64), 'name' => 'web', 'state' => 'running', 'status' => 'Up']];
    }
    public function containerAction(string $containerId, string $action): void
    {
        $this->calls[] = [$containerId, $action];
    }
};
$cloud = new class extends \App\Module\Cloudflare\Service\Cloudflare {
    public array $calls = [];
    public function __construct() {}
    public function zone(string $name): ?array { return ['id' => str_repeat('b', 32), 'name' => $name]; }
    public function listDnsRecords(string $zoneId): array {
        return [['id' => str_repeat('c', 32), 'name' => 'own.example.org', 'type' => 'A', 'content' => '192.0.2.1']];
    }
    public function saveDnsRecord(string $zoneId, ?string $record, string $type, string $name, string $content, int $ttl, bool $proxied, int $priority): void
    {
        $this->calls[] = [$name, $type, $content];
    }
};
$container->set(\App\Module\Docker\Service\Docker::class, $docker);
$container->set(\App\Module\Cloudflare\Service\Cloudflare::class, $cloud);
$system = new class extends \App\Module\Monitoring\Service\SystemInfo {
    public array $restarts = [];
    public function servicesStatus(): array
    {
        return [['name' => 'nginx', 'serviceName' => 'nginx', 'status' => 'active']];
    }
    public function restartService(string $serviceName): void
    {
        $this->restarts[] = $serviceName;
    }
};
$backup = new class extends \App\Module\Backup\Service\Archiver {
    public string $verified = '';
    public array $restored = [];
    public function restoreSelection(\App\Module\Site\Entity\Domain $domain, string $backupFile, string $part, ?string $databaseName = null): void
    {
        check($this->verified === $domain->getDomainName().'_test.tar', 'Missing rescue copy');
        $this->restored[] = [$part, $databaseName];
    }
    public function __construct() {}
    public function create(\App\Module\Site\Entity\Domain $domain): string
    {
        return '/backup/'.$domain->getDomainName().'_test.tar';
    }
    public array $archives = [];
    public function list(): array { return $this->archives; }
    public function verify(string $file): void
    {
        $this->verified = $file;
    }
};
$container->set(\App\Module\Monitoring\Service\SystemInfo::class, $system);
$container->set(\App\Module\Backup\Service\Archiver::class, $backup);
$creator = new class extends \App\Module\Site\Creator\StaticDomainCreator {
    public ?\App\Module\Site\Entity\Domain $created = null;
    public function __construct() {}
    public function create(Account $account, array $data): \App\Module\Site\Entity\Domain
    {
        $site = new \App\Module\Site\Entity\Domain();
        $site->setDomainName($data['domainName']);
        $site->setRootDirectory($data['rootDirectory']);
        $site->setType('static');
        $site->setAccount($account);
        return $this->created = $site;
    }
};
$files = new class extends \App\Module\FileManager\Service\Files {
    public array $writes = [];
    public function list(\App\Module\Site\Entity\Domain $domain, string $directory = '/', bool $all = true): array
    {
        return [['name' => 'manage.py', 'isSymlink' => false, 'isFile' => true, 'isDirectory' => false]];
    }
    public function stat(\App\Module\Site\Entity\Domain $domain, string $path): ?array
    {
        return isset($this->writes[$path]) ? ['path' => $path] : null;
    }
    public function __construct() {}
    public function create(\App\Module\Site\Entity\Domain $domain, string $path, string|\SplFileInfo $content = ''): void
    {
        if (isset($this->writes[$path])) {
            throw new RuntimeException('Existing file');
        }
        $this->writes[$path] = $content;
    }
    public function save(\App\Module\Site\Entity\Domain $domain, string $path, string $content, ?string $revision = null): void
    {
        check(hash('sha256', $this->writes[$path]) === $revision, 'Revision mismatch');
        $this->writes[$path] = $content;
    }
    public function delete(\App\Module\Site\Entity\Domain $domain, string $path, bool $isDirectory = false): void
    {
        unset($this->writes[$path]);
    }
    public function read(\App\Module\Site\Entity\Domain $domain, string $path, int $maxBytes = 2097152): string
    {
        return $this->writes[$path];
    }
};
$container->set(\App\Module\Site\Creator\StaticDomainCreator::class, $creator);
$container->set(\App\Module\FileManager\Service\Files::class, $files);
$container->set(Gateway::class, new Gateway($mock));
$app = new Application($kernel);
$app->setAutoExit(false);
$input = new ArrayInput(['command' => 'doctrine:migrations:migrate']);
$input->setInteractive(false);
$output = new BufferedOutput();
if ($app->run($input, $output)) {
    throw new RuntimeException($output->fetch());
}
$account = new Account();
$account->setName('Assistant test');
$user = new AccountUser();
$user->setAccount($account);
$user->setFirstName('Test');
$user->setLastName('Owner');
$user->setEmail('assistant@example.org');
$user->setPassword('disabled');
$user->setRole(AccountUser::ROLE_OWNER);
$site = new \App\Module\Site\Entity\Domain();
$site->setDomainName('own.example.org');
$site->setUser('assistanttest');
$site->setRootDirectory('web');
$site->setType('static');
$site->setVhostTemplate('static');
$account->addDomain($site);
$second = new \App\Module\Site\Entity\Domain();
$second->setDomainName('second.example.org');
$second->setUser('secondtest');
$second->setRootDirectory('/home/secondtest');
$second->setType('static');
$second->setVhostTemplate('static');
$account->addDomain($second);
$em->persist($second);
$em->persist($account);
$child = new \App\Module\Site\Entity\Subdomain();
$child->setHost('test.own.example.org');
$child->setDomain($site);
$child->setType('static');
$child->setRootDirectory('public');
$site->addSubdomain($child);
$prompt = 'test.own.example.org alt alanı için bir tane "Cooming Soon" sayfası HTML yapalım. Art odaklı bir tasarım olmalı.';
$em->persist($child);
$em->persist($site);
$em->persist($user);
$em->flush();
$client->loginUser($user);
function check(bool $ok, string $label): void
{
    if (!$ok) {
        throw new RuntimeException($label);
    }
}
function requestPage(KernelBrowser $client, int $status, array $post = [], string $path = '/assistant'): string
{
    $client->request($post ? 'POST' : 'GET', $path, $post);
    $response = $client->getResponse();
    check($response->getStatusCode() === $status, $path.' expected '.$status.' got '.$response->getStatusCode().' '.$response->headers->get('Location'));

    return (string) $response->getContent();
}
requestPage($client, 403);
$aiSettings = '/assistant/settings';
requestPage($client, 403, [], $aiSettings);
$settings = new Settings($em);
$settings->save(['assistant_access' => json_encode([$account->uuid()])]);
$html = requestPage($client, 200);
check(str_contains($html, 'ai-shell'), 'Missing page');
check(str_contains($html, '<title>Panelix AI</title>') && str_contains($html, 'id="ai-library"'), 'Missing Panelix AI catalog');
foreach (\App\Module\AiAssistant\Capability\LocalCommands::LABELS as $key => $label) {
    check(str_contains($html, 'data-command="/'.$key.'"'), 'Missing command '.$key);
}
check(str_contains($html, 'title="Panelix AI"') && strpos($html, 'title="Panelix AI"') < strpos($html, 'data-dialog="example-1"'), 'Navigation placement');
foreach (\App\Module\AiAssistant\Capability\Application\ApplicationInspector::supported() as $application) {
    check(str_contains($html, 'data-application="'.$application.'"'), 'Missing application '.$application);
}
check(!str_contains($html, 'ai-drawer') && str_contains($html, '/assistant/settings'), 'Settings link');
$html = requestPage($client, 200, [], $aiSettings);
check(substr_count($html, 'data-guide=') === count(Gateway::MODELS), 'Missing guide');
check(str_contains($html, 'https://opencode.ai/console'), 'Console link');
check(preg_match('/class="ai-connect".*?name="_csrf_token" value="([^"]+)"/s', $html, $match) === 1, 'Missing CSRF');
$csrf = ['_csrf_token' => $match[1]];
requestPage($client, 403, ['action' => 'connect'], $aiSettings);
requestPage($client, 303, $csrf + ['action' => 'connect', 'kind' => 'OpenCode', 'model' => 'test-model-free', 'key' => 'private-key'], $aiSettings);
$html = requestPage($client, 200);
check(!preg_match('/<select name="provider"[^>]*disabled/', $html), 'New chat must allow provider selection');
check(!str_contains($html, 'private-key'), 'Key leak');
check(preg_match('/<select name="provider"[^>]*>\s*<option value="([^"]+)"/', $html, $match) === 1, 'Missing provider');
$send = $csrf + ['action' => 'send', 'provider' => $match[1], 'message' => 'Hello'];
$profile = $match[1];
$limitsUrl = $aiSettings.'?tab=limits';
requestPage($client, 303, $csrf + ['action' => 'limits', 'provider' => $profile, 'limits' => ['day_requests' => '120', 'input' => '0.75']], $limitsUrl);
check(str_contains($client->getResponse()->headers->get('Location'), 'tab=limits'), 'Limits redirect');
$limitsHtml = requestPage($client, 200, [], $limitsUrl);
check(str_contains($limitsHtml, 'Günlük · İstek') && str_contains($limitsHtml, 'Panelix AI ayarları'), 'Turkish limits');
$client->getCookieJar()->set(new \Symfony\Component\BrowserKit\Cookie('panelix_locale', 'en'));
$english = requestPage($client, 200, [], $aiSettings);
check(str_contains($english, 'Panelix AI settings') && str_contains($english, 'How do I connect?'), 'English settings and provider guides');
check(str_contains(requestPage($client, 200, [], $limitsUrl), 'Daily · Requests'), 'English limits');
check(str_contains(requestPage($client, 200, [], $aiSettings.'?tab=usage'), 'Action history'), 'English history');
$english = requestPage($client, 200);
check(str_contains($english, 'Application checks') && str_contains($english, 'for commands.') && str_contains($english, 'Backup status') && str_contains($english, 'Install WordPress'), 'English task catalog');
$client->getCookieJar()->set(new \Symfony\Component\BrowserKit\Cookie('panelix_locale', 'tr'));
check(str_contains($limitsHtml, 'name="limits[day_requests]" value="120"') && str_contains($limitsHtml, 'value="0.75"'), 'Missing saved limits');
requestPage($client, 303, $csrf + ['action' => 'rotate', 'provider' => $profile, 'key' => 'private-key'], $aiSettings);
requestPage($client, 404, $send + ['site' => 'other']);
requestPage($client, 303, $send + ['site' => $site->uuid()]);
$path = $client->getResponse()->headers->get('Location');
$html = requestPage($client, 200, [], $path);
check((bool) preg_match('/<select name="provider"[^>]*disabled/', $html), 'Conversation must lock provider');
check(!str_contains($html, '<script>unsafe()</script>') && str_contains($html, 'Site ayarı · https · off'), 'Unsafe action output');
check(str_contains($html, 'value="preview"') && str_contains($html, 'selected>own.example.org') && !str_contains($html, 'value="apply"'), 'Missing scoped action');
check(!str_contains($html, '/home/assistanttest'), 'Site path leak');
$errorHtml = requestPage($client, 200, $send, $path);
check(str_contains($errorHtml, '2 dakika') && !str_contains($errorHtml, 'secret-error'), 'Rate limit notice');
check(str_contains($errorHtml, '>Hello</textarea>'), 'Lost draft');
$task = array_replace($send, ['message' => 'Zamanladığım işler hangi sıklıkla çalışıyor?']);
requestPage($client, 303, $task);
$taskPath = $client->getResponse()->headers->get('Location');
$choose = requestPage($client, 200, [], $taskPath);
check(str_contains($choose, 'data-review="'.$second->uuid().'"'), 'Missing clarification');
requestPage($client, 404, $task + ['review' => 'unauthorized'], $taskPath);
requestPage($client, 303, array_replace($task, ['review' => $second->uuid(), 'message' => 'second.example.org']), $taskPath);
$report = requestPage($client, 200, [], $taskPath);
check(str_contains($report, '/domain/second.example.org/cron'), 'Missing scoped cron route');
check($mock->getRequestsCount() === 3, 'Local selection should not call provider');
requestPage($client, 303, $task, $taskPath);
$denied = requestPage($client, 200, [], $taskPath);
check(str_contains($denied, 'yönetici yetkisi gerekiyor'), 'Account can inspect server');
$client->request('POST', '/assistant', $send, [], ['HTTP_ACCEPT' => 'application/x-ndjson']);
$payload = trim($client->getInternalResponse()->getContent());
$events = array_map(static fn ($line) => json_decode($line, true, 8, JSON_THROW_ON_ERROR), explode("\n", $payload));
check(isset($events[0]['delta']) && end($events)['answer'] === 'A long streamed assistant response.', 'Stream protocol broken');
check(str_contains(requestPage($client, 200, [], '/assistant?chat='.end($events)['chat']), 'A long streamed assistant response.'), 'Missing saved answer');
check($mock->getRequestsCount() === 5, 'Unexpected API calls');
$propose = static function (string $question) use ($client, $send, $csrf): array {
    requestPage($client, 303, array_replace($send, ['message' => $question]));
    $location = $client->getResponse()->headers->get('Location');
    $html = requestPage($client, 200, [], $location);
    check((bool) preg_match('/name="approval" value="([^"]+)"/', $html, $token), 'Missing approval');
    return [$location, $csrf + ['action' => 'apply', 'revision' => 1, 'approval' => $token[1]]];
};
[$location, $apply] = $propose('soon.example.org statik site ekle, yakında sayfası oluştur');
$apply['target'] = $account->uuid();
requestPage($client, 200, array_replace($apply, ['approval' => 'invalid']), $location);
check(!$creator->created && !$files->writes, 'Execution without confirmation');
requestPage($client, 303, $apply, $location);
check($creator->created?->getDomainName() === 'soon.example.org', 'Site creation failed');
@unlink(dirname(__DIR__, 2).'/var/pending-ssl-'.$creator->created->uuid());
check(str_contains($files->writes['htdocs/index.html'] ?? '', '&lt;script&gt;'), 'Escaped landing page missing');
check(str_contains(requestPage($client, 200, [], $location), 'Oluşturuldu · index.html'), 'Missing result');
requestPage($client, 200, $apply, $location);
requestPage($client, 200, $send);
requestPage($client, 200, $send);
[$location, $apply] = $propose('own.example.org test.txt oluştur');
requestPage($client, 303, $apply + ['target' => $second->uuid()], $location);
check(count($files->writes) === 1, 'Target substitution');
$actions = $container->get(\App\Module\AiAssistant\Action\PanelActions::class);
$root = new \App\Module\Panel\Entity\User();
$root->setRoles([$root::ROLE_SUPER_ADMIN]);
$service = $actions->plan('[PANELIX:plan][{"op":"service","name":"nginx","type":"restart"}]', 'Restart nginx', [], '', $root);
check(!$system->restarts, 'Unexpected service action');
$connection = ['id' => 'test', 'kind' => 'test', 'model' => 'mock'];
$preview = $actions->preview($service['plan'], '', [], $root);
check(!$system->restarts, 'Dry run mutated service');
$result = $actions->execute($preview, '', [], $root, $connection, 'test', 'service:1');
check($system->restarts === ['nginx'] && str_contains($result['content'], 'active'), 'Restart failed');
$sites = [$site->uuid() => $site];
$plan = $actions->plan('[PANELIX:plan][{"op":"backup","name":"site"}]', 'Backup', $sites, '', $user);
$actions->execute($plan['plan'], $site->uuid(), $sites, $user, $connection, 'test', 'backup:1');
check($backup->verified === 'own.example.org_test.tar', 'Missing backup verification');
$calls = $mock->getRequestsCount();
[$location, $apply] = $propose($prompt);
$apply['target'] = $site->uuid();
requestPage($client, 303, array_replace($apply, ['action' => 'preview']), $location);
$html = requestPage($client, 200, [], $location);
check(str_contains($html, 'sandbox=""') && str_contains($html, 'Coming Soon') && str_contains($html, 'test.own.example.org'), 'Missing web preview');
check(str_contains($html, 'Alt alan adı') && str_contains($html, 'data-confirm="test.own.example.org ·'), 'Child approval label');
check($calls === $mock->getRequestsCount(), 'Local prompt sent to provider');
$files->writes['htdocs/web/hello.txt'] = 'hello before';
$dryRun = static function (string $question) use ($client, $site, $propose): array {
    [$location, $apply] = $propose($question);
    $apply['target'] = $site->uuid();
    requestPage($client, 200, $apply + ['confirmRisk' => 'ONAY'], $location);
    requestPage($client, 303, array_replace($apply, ['action' => 'preview']), $location);
    $html = requestPage($client, 200, [], $location);
    check(str_contains($html, 'hello') && str_contains($html, 'confirmRisk'), 'No preview');
    check((bool) preg_match('/name="approval" value="([^"]+)"/', $html, $token), 'Missing second approval');
    return [$location, array_replace($apply, ['approval' => $token[1], 'revision' => 2])];
};
[$location, $apply] = $dryRun('own.example.org hello.txt before yerine after');
requestPage($client, 200, $apply, $location);
check($files->writes['htdocs/web/hello.txt']==='hello before', 'High risk bypass');
requestPage($client, 303, $apply + ['confirmRisk' => 'ONAY'], $location);
check($files->writes['htdocs/web/hello.txt']==='hello after', 'Edit failed');
[$location, $apply] = $dryRun('own.example.org hello.txt sil');
$files->writes['htdocs/web/hello.txt'] = 'concurrent modification';
requestPage($client, 303, $apply + ['confirmRisk' => 'ONAY'], $location);
check($files->writes['htdocs/web/hello.txt']==='concurrent modification', 'Stale preview applied');
$rollback = $actions->plan('[PANELIX:plan][{"op":"file","name":"one.txt","text":"never-log-this"},{"op":"file","name":"hello.txt"}]',
    'Two files', $sites, '', $user);
unset($files->writes['htdocs/web/hello.txt']);
$rollback['plan'] = $actions->preview($rollback['plan'], $site->uuid(), $sites, $user);
$files->writes['htdocs/web/hello.txt'] = 'concurrent modification';
$result = $actions->execute($rollback['plan'], $site->uuid(), $sites, $user, $connection, 'test', 'test:1', rollback:true);
check(!isset($files->writes['htdocs/web/one.txt']) && str_contains($result['content'], 'Geri alındı'), 'Rollback failed');
$scope = $account->uuid().':'.$user->uuid();
$ledger = new \App\Module\AiAssistant\Security\Ledger($em->getConnection(), $settings);
$activity = $ledger->report($scope);
check(in_array('rolled_back', array_column($activity['audit'], 'state'), true), 'Missing rollback audit');
check(!str_contains(json_encode($activity), 'never-log-this'), 'Audit content leak');
$requests = new \App\Module\AiAssistant\Provider\Requests($ledger);
$provider = ['id' => 'limit1', 'kind' => 'OpenCode', 'model' => 'test-model-free', 'key' => 'secret', 'url' => ''];
$alt = array_replace($provider, ['id' => 'limit2', 'preferences' => '{"input":1,"output":2,"day_requests":1}']);
$failover = new MockHttpClient([
    new MockResponse('', ['http_code' => 429]),
    new MockResponse('{"choices":[{"message":{"content":"fallback answer"}}],"usage":{"prompt_tokens":12,"completion_tokens":4}}'),
]);
[$answer, $used] = $requests->send(new Gateway($failover), $scope, 'test-chat', $provider, [], fallback:$alt);
check($answer === 'fallback answer' && $used['id'] === 'limit2', 'Fallback failed');
$usage = $ledger->report($scope)['usage'][0];
check((int)$usage['tokens'] === 16 && (float)$usage['cost'] === 0.00002, 'Wrong token/cost report');
function mustReject(callable $run): void {
    try { $run(); } catch (DomainException) { return; }
    throw new RuntimeException('Unexpected authorization');
}
mustReject(fn () => $requests->send(new Gateway($failover), $scope, 'test-chat', $alt, []));
check($failover->getRequestsCount() === 2, 'Request ceiling bypassed');
$settings->save(['assistant_rules' => json_encode([
    $account->uuid() => ['groups' => ['review', 'files'], 'month_operations' => 1, 'day_tokens' => 5],
    $user->uuid() => ['groups' => ['review']],
])]);
$review = $container->get(\App\Module\AiAssistant\Capability\Diagnostics\SiteReview::class);
mustReject(fn () => $review->resolve('[PANELIX:apps]', 'own.example.org', $sites, '', $user));
mustReject(fn () => $ledger->permit($scope, 'files'));
mustReject(fn () => $ledger->permit($account->uuid().':another-user', 'backup'));
mustReject(fn () => $ledger->begin($scope, $provider, 'test', 'backup'));
mustReject(fn () => $requests->send(new Gateway($failover), $scope, 'test-chat', $provider, []));
check(!$ledger->report('other:member')['audit'], 'Cross-tenant audit');
$settings->save(['assistant_rules' => '{}']);
$site = $em->getRepository(\App\Module\Site\Entity\Domain::class)->find($site->id());
$sites = [$site->uuid() => $site];
$inspection = $review->resolve('[PANELIX:apps]', 'own.example.org', $sites, '', $user);
check(str_contains($inspection['content'], 'Django olası'), 'Inspection was not restored after permission grant');
$child = $site->subdomains()->first();
$newChild = $actions->plan('[PANELIX:plan][{"op":"subdomain","name":"demo"}]', 'demo alt alanını ekle', $sites, '', $root)['plan'];
check($newChild['previewRequired'] && $actions->preview($newChild, $site->uuid(), $sites, $root)['resource'] === 'demo.own.example.org', 'Creation preview omits hostname');
$childId = 'sub:'.$child->uuid();
$fromSelector = $actions->landing('Yakında sayfası oluştur', $sites, $childId, $root)['plan'];
check($fromSelector['web']['host'] === $child->host(), 'Subdomain selector ignored');
mustReject(fn () => $actions->landing('own.example.org Yakında sayfası oluştur', $sites, $childId, $root));
mustReject(fn () => $actions->plan('[PANELIX:plan][{"op":"backup","name":"site"}]', 'backup', $sites, $childId, $root));
$unbound = $actions->landing('Yakında sayfası oluştur', $sites, '', $root)['plan'];
$chosen = \App\Module\AiAssistant\Capability\Web\WebTarget::forPreview($unbound, $childId, $sites);
check($actions->preview($chosen, $site->uuid(), $sites, $root)['resource'] === $child->host(), 'Subdomain preview mismatch');
mustReject(fn () => \App\Module\AiAssistant\Capability\Web\WebTarget::forPreview($chosen, $childId, $sites));
mustReject(fn () => \App\Module\AiAssistant\Capability\Web\WebTarget::forPreview($unbound, 'sub:missing', $sites));
$landing = $actions->landing($prompt, $sites, '', $root)['plan'];
check($landing['bound'] === $site->uuid() && $landing['previewRequired'], 'Unbound landing');
$preview = $actions->preview($landing, $site->uuid(), $sites, $root);
$landingPath = 'test.own.example.org/htdocs/public/index.html';
check(!isset($files->writes[$landingPath]) && str_contains($preview['pages'][0], '<svg'), 'Landing preview');
$child->setRootDirectory('other');
mustReject(fn () => $actions->execute($preview, $site->uuid(), $sites, $root, $connection, 'test', 'art:1'));
$child->setRootDirectory('public');
$actions->execute($preview, $site->uuid(), $sites, $root, $connection, 'test', 'art:2');
check(($files->writes[$landingPath] ?? '') === $preview['pages'][0] && str_contains($files->writes[$landingPath], 'Coming Soon'), 'Wrong landing content');
check(!isset($files->writes['htdocs/web/index.html']), 'Parent overwritten');
$files->writes[$landingPath] = 'old';
$replace = $actions->preview($landing, $site->uuid(), $sites, $root);
check($replace['high'] && $replace['snapshots'][0]['before'] === 'old' && $replace['steps'][0]['op'] === 'edit', 'Overwrite not gated');
mustReject(fn () => $actions->preview($landing, $site->uuid(), $sites, $user));
mustReject(fn () => $actions->landing($prompt, $sites, 'other-site', $root));
$child->setType('redirect');
mustReject(fn () => $actions->landing($prompt, $sites, '', $root));
$child->setType('static');
$files->writes[$landingPath] = 'new';
$result = $actions->execute($replace, $site->uuid(), $sites, $root, $connection, 'test', 'art:3');
check($result['failed'] && $files->writes[$landingPath] === 'new', 'Stale overwrite');
$updated = $actions->preview($landing, $site->uuid(), $sites, $root);
$result = $actions->execute($updated, $site->uuid(), $sites, $root, $connection, 'test', 'art:4');
check(!$result['failed'] && $files->writes[$landingPath] === $updated['pages'][0], 'Confirmed replacement failed');
$child->setActive(false);
mustReject(fn () => $actions->landing($prompt, $sites, '', $root));
$child->setActive(true);
mustReject(fn () => $actions->landing(str_replace('own.example.org', 'other.example.org', $prompt), $sites, '', $root));
$new = $actions->landing(str_replace('test.', 'new.', $prompt), $sites, '', $root)['plan'];
check(array_column($new['steps'], 'op') === ['subdomain', 'page'], 'Missing subdomain creation');
check($actions->preview($new, $site->uuid(), $sites, $root)['resource'] === 'new.own.example.org', 'Missing subdomain target');
$plan = $actions->plan('[PANELIX:plan][{"op":"subdomain","name":"test.own.example.org"},{"op":"page","name":"index.html"}]', $prompt, $sites, '', $root)['plan'];
check(count($plan['steps']) === 1 && $plan['web']['id'] === $child->uuid(), 'Duplicate subdomain');
$prefix = \App\Module\Backup\Service\ArchiveName::prefix($site);
$backup->archives = [
    ['file' => 'foreign_2029-01-01_00-00-00.tar.gz', 'size' => 123],
    ['file' => $prefix.'2025-01-01_00-00-00.tar.gz', 'size' => 456],
];
$verify = $actions->plan('[PANELIX:plan][{"op":"verify","name":"latest"}]', 'own.example.org', $sites, '', $root)['plan'];
$checked = $actions->preview($verify, $site->uuid(), $sites, $root);
check($checked['archive'] === $backup->archives[1]['file'], 'Wrong archive scope');
$actions->execute($checked, $site->uuid(), $sites, $root, $connection, 'check', 'check:1');
check($backup->verified === $checked['archive'], 'Archive was not verified');
$backup->archives[] = ['file' => $prefix.'2026-01-01_00-00-00.tar.gz', 'size' => 123];
$stale = $actions->execute($checked, $site->uuid(), $sites, $root, $connection, 'check', 'check:2');
check($stale['failed'] && $backup->verified === $checked['archive'], 'Archive substitution');
$asRoot = static function (array $step, string $secret = '') use ($actions, $root, $connection, $site, $sites): array {
    $plan = $actions->plan('[PANELIX:plan]'.json_encode([$step]), 'test', $sites, $site->uuid(), $root)['plan'];
    $target = $plan['target'] === 'server' ? '' : $site->uuid();
    $plan = $actions->preview($plan, $target, $sites, $root);
    $result = $actions->execute($plan, $target, $sites, $root, $connection, 'admin-test', 'admin-test:2', $secret);
    check(!str_contains($result['content'], 'İşlem durdu'), $result['content']);
    return $result;
};
$asRoot(['op' => 'docker', 'type' => 'restart', 'name' => 'web']);
check($docker->calls === [[str_repeat('a', 64), 'restart']], 'Wrong container');
$asRoot(['op' => 'dns', 'type' => 'A', 'name' => '@', 'text' => '192.0.2.2', 'title' => str_repeat('c', 32)]);
check($cloud->calls === [['own.example.org', 'A', '192.0.2.2']], 'Wrong zone');
$archive = \App\Module\Backup\Service\ArchiveName::prefix($site).'2026-01-01_00-00-01.tar.gz';
$asRoot(['op' => 'restore', 'name' => $archive, 'type' => 'database', 'text' => 'mydb']);
check($backup->restored === [['database', 'mydb']], 'Wrong restore selection');
mustReject(fn () => $actions->plan('[PANELIX:plan][{"op":"docker","type":"list"}]', 'test', $sites, '', $user));
mustReject(fn () => $actions->plan('[PANELIX:plan][{"op":"deleteSite","name":"own.example.org"}]', 'test', $sites, '', $user));
$asRoot(['op' => 'account', 'name' => 'New customer', 'type' => 'create', 'text' => 'new@example.org'], 'fixture!example123');
$asRoot(['op' => 'account', 'name' => 'New customer', 'type' => 'limit', 'text' => '7']);
check($em->getRepository(Account::class)->findOneBy(['name' => 'New customer'])->maxDomains()===7, 'Account limit');
check(!str_contains(json_encode($ledger->report('root:'.$root->uuid())), 'fixture!example123'), 'Secret in audit');
$mail = new \App\Module\Mail\Entity\MailDomain();
$mail->setDomain($site->getDomainName());
$mail->setActive(true);
$em->persist($mail);
$em->flush();
$asRoot(['op' => 'mail', 'name' => 'hello', 'type' => 'create', 'text' => '1024'], 'example-secret-42');
$asRoot(['op' => 'mail', 'name' => 'hello', 'type' => 'quota', 'text' => '2048']);
$asRoot(['op' => 'mail', 'name' => 'news', 'type' => 'forward', 'text' => 'target@example.net']);
$asRoot(['op' => 'mail', 'name' => 'news', 'type' => 'unforward', 'text' => 'target@example.net']);
check($em->getRepository(\App\Module\Mail\Entity\Mailbox::class)->findOneBy(['localPart' => 'hello'])->quotaBytes() === 2147483648, 'Wrong mailbox quota');
$asRoot(['op' => 'git' , 'type' => 'connect', 'name' => 'https://github.com/example/project', 'text' => 'main']);
check(!$site->deploySettings()->usePanelCredentials(), 'Git credentials');
$analysis = $actions->plan('[PANELIX:plan][{"op":"analyze","name":"logs"}]', 'diagnose', $sites, $site->uuid(), $root);
$prior = $mock->getRequestsCount();
$preview = $actions->preview($analysis['plan'], $site->uuid(), $sites, $root);
check($prior === $mock->getRequestsCount() && !str_contains(json_encode($preview), 'secret'), 'Unsafe log preview');
$result = $actions->execute($preview, $site->uuid(), $sites, $root, $provider, 'diagnosis', 'diagnosis:1', lines:['error #1']);
check($prior+1 === $mock->getRequestsCount() && str_contains($result['content'], 'Verify the upstream.'), 'Log approval');

$accountUser = $em->getRepository(AccountUser::class)->find($user->id());
$accountUser->setRole(AccountUser::ROLE_VIEWER);
$em->flush();
$client->loginUser($accountUser);
requestPage($client, 403, [], $path);
$accountUser = $em->getRepository(AccountUser::class)->find($user->id());
$accountUser->setRole(AccountUser::ROLE_ADMIN);
$em->flush();
$client->loginUser($accountUser);
requestPage($client, 200, [], $path);
$other = new Account();
$other->setName('Another account');
$otherUser = new AccountUser();
$otherUser->setAccount($other);
$otherUser->setFirstName('Other');
$otherUser->setLastName('Owner');
$otherUser->setEmail('other@example.org');
$otherUser->setPassword('disabled');
$otherUser->setRole(AccountUser::ROLE_OWNER);
$em->persist($other);
$em->persist($otherUser);
$em->flush();
$settings->save(['assistant_access' => json_encode([$account->uuid(), $other->uuid()])]);
$client->loginUser($otherUser);
$otherHtml = requestPage($client, 200, [], $aiSettings);
check(!str_contains($otherHtml, 'own.example.org'), 'Other account site exposed');
check(!str_contains($otherHtml, 'test-model'), 'Provider visible across accounts');
requestPage($client, 404, [], $path);
check((bool) preg_match('/class="ai-connect".*?name="_csrf_token" value="([^"]+)"/s', $otherHtml, $match), 'Missing second CSRF');
requestPage($client, 404, ['_csrf_token' => $match[1], 'action' => 'delete'], $path);
requestPage($client, 404, ['_csrf_token' => $match[1], 'action' => 'limits', 'provider' => $profile], $limitsUrl);
check(!str_contains(requestPage($client, 200, [], $aiSettings.'?tab=usage'), 'test-model-free'), 'Other usage leaked');
$client->loginUser($accountUser);
$history = requestPage($client, 200, [], $path);
check(str_contains($history, 'class="ai-history-row"') && !str_contains($history, 'class="ai-danger" name="action" value="delete"'), 'Delete action placement');
preg_match_all('/name="deleteChat" value="([^"]+)"/', $history, $ids);
$another = array_values(array_filter($ids[1], static fn ($id) => !str_contains($path, $id)))[0];
preg_match('/class="ai-history-row".*?name="_csrf_token" value="([^"]+)"/s', $history, $fresh);
requestPage($client, 303, ['_csrf_token' => $fresh[1], 'action' => 'delete', 'deleteChat' => $another], $path);
check($client->getResponse()->headers->get('Location') === $path, 'Open chat lost');
requestPage($client, 404, [], '/assistant?chat='.$another);
$usage = requestPage($client, 200, [], $aiSettings.'?tab=usage');
check(str_contains($usage, 'ais-audit') && str_contains($usage, 'ais-metrics') && !str_contains($usage, 'private-key'), 'Usage history');
$current = array_values(array_filter($ids[1], static fn ($id) => str_contains($path, $id)))[0];
requestPage($client, 303, ['_csrf_token' => $fresh[1], 'action' => 'delete', 'deleteChat' => $current], $path);
check($client->getResponse()->headers->get('Location') === '/assistant', 'Deleted chat still active');
requestPage($client, 404, [], $path);
requestPage($client, 303, ['_csrf_token' => $fresh[1], 'action' => 'disconnect', 'provider' => $profile], $aiSettings);
check(!str_contains(requestPage($client, 200, [], $aiSettings), 'test-model-free'), 'Disconnect failed');
$settings->save(['assistant_access' => '[]']);
requestPage($client, 403, [], $aiSettings);
requestPage($client, 403, [], $path);
$root->setFirstName('Root');
$root->setLastName('Tester');
$root->setPassword('disabled');
$root->setEmail('root@example.org');
$em->persist($root);
$em->flush();
$client->loginUser($root);
$html = requestPage($client, 200, [], $aiSettings);
preg_match('/class="ai-connect".*?name="_csrf_token" value="([^"]+)"/s', $html, $match);
$csrf = ['_csrf_token' => $match[1]];
requestPage($client, 303, $csrf + ['action' => 'connect', 'kind' => 'OpenCode', 'model' => 'test-model-free', 'key' => 'local-only'], $aiSettings);
$html = requestPage($client, 200);
preg_match('/<select name="provider"[^>]*>\s*<option value="([^"]+)"/', $html, $match);
$send = $csrf + ['action' => 'send', 'provider' => $match[1]];
$calls = $mock->getRequestsCount();
foreach (['check' => 'Yayın kontrolü ·', 'deploy' => 'Dağıtım', 'incident' => 'Supervisor yapılandırması', 'supervisor' => 'Supervisor yapılandırması', 'backups' => 'Yerel arşiv sayısı · 2', 'verify' => 'Son yedek arşivini doğrula'] as $tool => $expected) {
    requestPage($client, 303, $send + ['message' => '/'.$tool.' own.example.org']);
    $html = requestPage($client, 200, [], $client->getResponse()->headers->get('Location'));
    check(str_contains($html, $expected), 'Missing report for '.$tool);
}
requestPage($client, 303, $send + ['message' => '/apps']);
$html = requestPage($client, 200, [], $client->getResponse()->headers->get('Location'));
check(str_contains($html, 'data-review=') && !str_contains($html, 'data-review="all"'), 'Application scope');
requestPage($client, 200, $send + ['message' => '/apps inaccessible.example.org']);
foreach (['check','apps'] as $tool) {
    requestPage($client, 303, $send + ['message' => '/'.$tool.' test.own.example.org']);
    $html = requestPage($client, 200, [], $client->getResponse()->headers->get('Location'));
    check(str_contains($html, 'Alt alan · test.own.example.org'), 'Expected child report');
    if ($tool === 'apps') {
        check(str_contains($html, 'test.own.example.org/htdocs/public') && !str_contains($html, 'htdocs/web'), 'Wrong app directory');
    }
}
requestPage($client, 200, $send + ['message' => '/backups test.own.example.org']);
check($mock->getRequestsCount() === $calls, 'Local command sent to provider');
requestPage($client, 303, $csrf + ['action' => 'test', 'provider' => $send['provider']], $aiSettings);
check($mock->getRequestsCount() === $calls + 1, 'Provider test not called');
$page = requestPage($client, 200, [], '/settings?tab=security');
check(str_contains($page, 'rules['.$account->uuid().'][day_requests]') && str_contains($page, 'rules['.$user->uuid().'][groups][]'), 'Missing scope matrix');
check((bool) preg_match('/id="assistant-access".*?name="_csrf_token" value="([^"]+)"/s', $page, $token), 'Settings token');
requestPage($client, 302, [
    '_csrf_token' => $token[1], 'assistantSection' => 1, 'rulesComplete' => 1, 'allow' => [$account->uuid()],
    'rules' => [$account->uuid() => ['groups' => ['review', 'files'], 'day_requests' => 30], $user->uuid() => ['groups' => ['review']]],
], '/settings/save');
mustReject(fn () => $ledger->permit($scope, 'files'));
check($ledger->policy()[$account->uuid()]['day_requests'] === 30, 'Account limits');
echo "AiAssistant HTTP integration OK\n";
