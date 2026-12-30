<?php

declare(strict_types=1);

use App\Kernel;
use App\Module\Account\Entity\Account;
use App\Module\Account\Entity\AccountUser;
use App\Module\AiAssistant\Gateway;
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
        [['op'=>'site','type'=>'static','name'=>'soon.example.org'], ['op'=>'page','name'=>'index.html','title'=>'Yakında','text'=>'<script>']],
        [['op'=>'file','name'=>'../hidden.txt']],
        [['op'=>'service','name'=>'nginx','type'=>'restart']],
        [['op'=>'file','name'=>'test.txt','text'=>'test']],
    ]),
]);
$system = new class extends \App\Module\Monitoring\Service\SystemInfo {
    public array $restarts = [];
    public function servicesStatus(): array
    {
        return [['name'=>'nginx', 'serviceName'=>'nginx', 'status'=>'active']];
    }
    public function restartService(string $serviceName): void
    {
        $this->restarts[] = $serviceName;
    }
};
$backup = new class extends \App\Module\Backup\Service\Archiver {
    public string $verified = '';
    public function __construct() {}
    public function create(\App\Module\Site\Entity\Domain $domain): string
    {
        return '/backup/'.$domain->getDomainName().'_test.tar';
    }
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
    public function __construct() {}
    public function create(\App\Module\Site\Entity\Domain $domain, string $path, string|\SplFileInfo $content = ''): void
    {
        $this->writes[$path] = $content;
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
$site->setRootDirectory('/home/assistanttest');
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
$settings = new Settings($em);
$settings->save(['assistant_access' => json_encode([$account->uuid()])]);
$html = requestPage($client, 200);
check(str_contains($html, 'ai-shell'), 'Missing page');
check(str_contains($html, 'title="Ai Asistan"') && strpos($html, 'title="Ai Asistan"') < strpos($html, 'data-dialog="example-1"'), 'Navigation placement');
check(substr_count($html, 'data-guide=') === count(Gateway::MODELS), 'Missing guide');
check(str_contains($html, 'https://opencode.ai/console'), 'Console link');
check(preg_match('/class="ai-connect".*?name="_csrf_token" value="([^"]+)"/s', $html, $match) === 1, 'Missing CSRF');
$csrf = ['_csrf_token' => $match[1]];
requestPage($client, 403, ['action' => 'connect']);
requestPage($client, 303, $csrf + ['action' => 'connect', 'kind' => 'OpenCode', 'model' => 'test-model-free', 'key' => 'private-key']);
$html = requestPage($client, 200);
check(!preg_match('/<select name="provider"[^>]*disabled/', $html), 'New chat must allow provider selection');
check(!str_contains($html, 'private-key'), 'Key leak');
check(preg_match('/name="provider" value="([^"]+)"/', $html, $match) === 1, 'Missing provider');
$send = $csrf + ['action' => 'send', 'provider' => $match[1], 'message' => 'Hello'];
requestPage($client, 404, $send + ['site' => 'other']);
requestPage($client, 303, $send + ['site' => $site->uuid()]);
$path = $client->getResponse()->headers->get('Location');
$html = requestPage($client, 200, [], $path);
check((bool) preg_match('/<select name="provider"[^>]*disabled/', $html), 'Conversation must lock provider');
check(!str_contains($html, '<script>unsafe()</script>') && str_contains($html, 'name="singleSetting" value="https"'), 'Unsafe action output');
check(str_contains($html, '<details open>') && str_contains($html, '/domain/own.example.org/settings'), 'Missing scoped action');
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
    requestPage($client, 303, array_replace($send, ['message'=>$question]));
    $location = $client->getResponse()->headers->get('Location');
    $html = requestPage($client, 200, [], $location);
    check((bool) preg_match('/name="approval" value="([^"]+)"/', $html, $token), 'Missing approval');
    return [$location, $csrf + ['action'=>'apply','revision'=>1,'approval'=>$token[1]]];
};
[$location, $apply] = $propose('soon.example.org statik site ekle, yakında sayfası oluştur');
$apply['target'] = $account->uuid();
requestPage($client, 200, array_replace($apply, ['approval'=>'invalid']), $location);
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
requestPage($client, 303, $apply + ['target'=>$second->uuid()], $location);
check(count($files->writes) === 1, 'Target substitution');
$actions = $container->get(\App\Module\AiAssistant\PanelActions::class);
$root = new \App\Module\Panel\Entity\User();
$root->setRoles([$root::ROLE_SUPER_ADMIN]);
$service = $actions->plan('[PANELIX:plan][{"op":"service","name":"nginx","type":"restart"}]', 'Restart nginx', [], '', $root);
check(!$system->restarts, 'Unexpected service action');
$result = $actions->execute($service['plan'], '', [], $root);
check($system->restarts === ['nginx'] && str_contains($result['content'], 'active'), 'Restart failed');
$sites = [$site->uuid()=>$site];
$plan = $actions->plan('[PANELIX:plan][{"op":"backup","name":"site"}]', 'Backup', $sites, '', $user);
$actions->execute($plan['plan'], $site->uuid(), $sites, $user);
check($backup->verified === 'own.example.org_test.tar', 'Missing backup verification');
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
$otherHtml = requestPage($client, 200);
check(!str_contains($otherHtml, 'own.example.org'), 'Other account site exposed');
check(!str_contains($otherHtml, 'test-model'), 'Provider visible across accounts');
requestPage($client, 404, [], $path);
check((bool) preg_match('/class="ai-connect".*?name="_csrf_token" value="([^"]+)"/s', $otherHtml, $match), 'Missing second CSRF');
requestPage($client, 404, ['_csrf_token' => $match[1], 'action' => 'delete'], $path);
$client->loginUser($accountUser);
requestPage($client, 200, [], $path);
$settings->save(['assistant_access' => '[]']);
requestPage($client, 403, [], $path);
echo "AiAssistant HTTP integration OK\n";
