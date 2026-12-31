<?php

// WebSocket connections require a short-lived, single-use ticket.
// Windows uses a loopback worker because stream_select cannot poll process pipes.
declare(strict_types=1);

error_reporting(E_ALL & ~E_DEPRECATED);

use WebSocket\Connection;
use WebSocket\Connection\Close\Reason;
use WebSocket\Message;
use WebSocket\Runtime\Loop;
use WebSocket\Security\Identity;
use WebSocket\Server;

$listen = '127.0.0.1:8085';
$www = null;

foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--listen=')) {
        $listen = substr($arg, 9);
    } elseif (str_starts_with($arg, '--www=')) {
        $www = substr($arg, 6);
    }
}

$www ??= dirname(__DIR__, 2) . '/www';
$tokens = $www . '/var/terminal/tokens';
$logs = $www . '/var/log/terminal/sessions';

require $www . '/vendor/autoload.php';

const WINDOWS = PHP_OS_FAMILY === 'Windows';
$limit = 69; // 5 terminal sessions and up to 64 notification clients.

if (!is_dir($logs) && !mkdir($logs, 0750, true) && !is_dir($logs)) {
    throw new RuntimeException('Cannot create terminal logs directory.');
}

if (!is_dir($tokens) && !mkdir($tokens, 0700, true) && !is_dir($tokens)) {
    throw new RuntimeException('Cannot create terminal tokens directory.');
}

// Token doğrulama

require_once __DIR__.'/ticket.php';

/** Süresi geçmiş token dosyalarını temizler. */
function sweep(string $tokens): void
{
    foreach (glob($tokens . '/*.json') ?: [] as $file) {
        $data = json_decode((string)@file_get_contents($file), true);

        if (!is_array($data) || (int)($data['exp'] ?? 0) < time()) {
            @unlink($file);
        }
    }
}

// Shell süreç köprüsü

/** @return array{proc:resource, stdin:resource, stdout?:resource, listener?:resource}|null */
function spawn(?string $user, ?string $home): ?array
{
    if ($user !== null) {
        if (WINDOWS || !function_exists('posix_getpwnam')) {
            return null;
        }
        $account = posix_getpwnam($user);
        if (!$account || $account['uid'] < 1000 || $account['dir'] !== $home || realpath($home) !== $home) {
            return null;
        }
    }

    if (WINDOWS) {
        $spec = [0 => ['pipe', 'r'], 1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']];
        $listener = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);

        if ($listener === false) {
            return null;
        }

        $addr = (string)stream_socket_get_name($listener, false);
        $port = (int)substr(strrchr($addr, ':') ?: ':0', 1);
        $worker = __DIR__ . '/worker.php';
        $php = defined('PHP_BINARY') ? PHP_BINARY : 'php';

        $proc = @proc_open(
            escapeshellarg($php) . ' ' . escapeshellarg($worker) . ' --port=' . $port,
            $spec,
            $pipes
        );

        if (!is_resource($proc)) {
            fclose($listener);

            return null;
        }

        [$stdin] = $pipes;
        stream_set_blocking($stdin, true);

        return ['proc' => $proc, 'stdin' => $stdin, 'listener' => $listener];
    }

    // script(1): pty tahsis edip plain pipe'lara köprüler
    $cmd = ['/usr/bin/script', '-qfc', 'cd && exec /bin/bash --login', '/dev/null'];
    if ($user !== null) {
        $cmd = array_merge(['/usr/bin/sudo', '-n', '-H', '-u', $user, '--'], $cmd);
    }
    $pipes = [];

    $cmd = array_merge(['/usr/bin/python3', '-I', __DIR__.'/bridge.py'], $cmd);
    $proc = @proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'a'], 3 => ['pipe', 'r']], $pipes, '/');

    if (!is_resource($proc)) {
        return null;
    }

    $stdin = $pipes[0];
    $stdout = $pipes[1];
    stream_set_blocking($stdin, true);
    stream_set_blocking($stdout, false);

    return ['proc' => $proc, 'stdin' => $stdin, 'stdout' => $stdout, 'resize' => $pipes[3]];
}

/**
 * Windows pipe köprüsü için satır düzenleme taklidi.
 *
 * cmd.exe pipe stdin'inde TTY echo ve backspace düzenleme yoktur; yazılanlar
 * terminalde görünmezdi. Girdi karakter karakter satır tamponunda biriktirilir,
 * ekrana yankılanır ve Enter'da "\r\n" ile süreç aktarılır. (pty sinyalleri —
 * Ctrl+C ile süreci kesme, ok tuşlarıyla geçmiş — pipe ile mümkün değildir.)
 */
function input(Connection $c, string $payload): void
{
    $stdin = $c->attribute('stdin');
    $len = strlen($payload);

    for ($i = 0; $i < $len; ++$i) {
        $code = ord($payload[$i]);
        $echo = null;

        if ($code === 0x0D) { // Enter → satırı cmd.exe'ye ver
            $line = $c->attribute('line') . "\r\n";
            @fwrite($stdin, $line);
            $c->attribute('line', '');
            $echo = "\r\n";
        } elseif ($code === 0x7F || $code === 0x08) { // Backspace
            $buf = (string)$c->attribute('line');

            if ($buf !== '') {
                $c->attribute('line', substr($buf, 0, -1));
                $echo = "\x08 \x08";
            }
        } elseif ($code === 0x03) { // Ctrl+C — sinyal yok, yalnız satır bırakılır
            $c->attribute('line', '');
            $echo = "^C\r\n";
        } elseif ($code >= 0x20) { // yazılabilir bayt (UTF-8 çoklu bayt dahil)
            $c->attribute('line', (string)$c->attribute('line') . $payload[$i]);
            $echo = $payload[$i];
        }

        if ($echo !== null) {
            $c->send($echo);
        }
    }
}

/**
 * Shell oturumunu söker: loop watcher'larını kaldırır, pipe/soket ve süreci
 * kapatır. close olayı ve pump EOF'u ikisi de çağırabilir — idempotent.
 */
function teardown(Loop $loop, Connection $c): void
{
    $stdout = $c->attribute('stdout');

    if ($stdout) {
        $loop->unread($stdout);
        @fclose($stdout);
        $c->attribute('stdout', null);
    }

    $listener = $c->attribute('listener');

    if ($listener) {
        $loop->unread($listener);
        @fclose($listener);
        $c->attribute('listener', null);
    }

    $stdin = $c->attribute('stdin');

    if ($stdin) {
        @fclose($stdin);
        $c->attribute('stdin', null);
    }

    if ($resize = $c->attribute('resize')) {
        @fclose($resize);
        $c->attribute('resize', null);
    }
    $proc = $c->attribute('proc');

    if ($proc) {
        @proc_terminate($proc);
        $c->attribute('proc', null);
    }

    $c->attribute('line', '');
}

// Sunucu kurulumu

$colon = strrpos($listen, ':');
$host = $colon === false ? $listen : substr($listen, 0, $colon);
$port = $colon === false ? 8085 : (int)substr($listen, $colon + 1);

$origins = array_values(array_filter(array_map(
    static fn (string $h): string => strtolower(trim($h)),
    explode(',', (string)getenv('TERMINAL_ALLOWED_ORIGINS'))
)));

$server = new Server([
    'listen' => ['host' => $host, 'port' => $port, 'connections' => $limit],
    'origins' => $origins,
    'limit' => ['frame' => 262144, 'message' => 1048576],
    // connection: 0 — terminal saatlerce boşta kalabilir; canlılık ping/pong
    // (30/60 sn) ile izlenir, pongsuz bağlantı zaten 60 sn'de kapatılır.
    'timeout' => ['connection' => 0.0, 'handshake' => 10.0],
]);

$loop = $server->loop();

/**
 * Shell stdout watcher'ı (Linux: pty pipe, Windows: worker TCP soketi).
 * İkisi de stream_select dostudur; Windows'ta yalnız PIPE'lar sorunludur.
 */
$pump = function (Connection $c, $stream) use ($loop): void {
    stream_set_blocking($stream, false);
    $c->attribute('stdout', $stream);

    $loop->read($stream, static function ($stream) use ($loop, $c): void {
        $data = @fread($stream, 65536);

        if ($data === '' || $data === false) {
            // shell/worker kapandı — watcher'ı bırak, oturumu kapat
            teardown($loop, $c);
            $c->send("\r\n\x1b[90mOturum kapandı.\x1b[0m\r\n");
            $c->close(1001, 'shell exited');

            return;
        }

        // Binary frame: cmd çıktısı geçerli UTF-8 olmak zorunda değil;
        // tarayıcı TextDecoder ile replacement char'a düşürür.
        $c->binary($data);
    });
};

$server->authenticator(static function (Connection $connection, ?string $token) use ($tokens): ?Identity {
    $auth = $token === null ? null : consume($token, $tokens, true);

    if ($auth === null) {
        return null;
    }

    return new Identity($auth['email'], $auth);
});

// Send invalidation signals only. The authenticated HTTP endpoint returns user data.
$watchers = new SplObjectStorage();
$shells = new SplObjectStorage();
$loop->repeat(2.0, static function () use ($watchers, $tokens): void {
    static $last = null;
    if (!$watchers->count()) {
        return;
    }
    $root = dirname($tokens, 4);
    $status = (string) @file_get_contents($root.'/update/status');
    try {
        $db = new SQLite3($root.'/data/panelix.sqlite3', SQLITE3_OPEN_READONLY);
        $db->busyTimeout(50);
        $revision = $db->querySingle('SELECT MAX(id) FROM notification');
        $db->close();
    } catch (Throwable) {
        $revision = null;
    }
    $key = [$revision, $status];
    if ($last === $key) {
        return;
    }
    $last = $key;
    foreach ($watchers as $client) {
        $client->send('refresh');
    }
});

$server->on('open', static function (Connection $c) use ($loop, $logs, $tokens, $pump, $watchers, $shells): void {
    /** @var Identity $identity */
    $identity = $c->attribute('identity');
    if ($identity->attribute('scope') === 'notifications') {
        if ($watchers->count() >= 64) {
            $c->close(1013, 'busy');
            return;
        }
        $watchers->attach($c);
        $c->send('refresh');
        return;
    }
    if ($shells->count() >= 5) {
        $c->close(1013, 'busy');
        return;
    }
    $shells->attach($c);
    $email = (string)$identity->id;
    $stamp = date('Ymd-His');
    $log = $logs . '/' . $stamp . '-' . preg_replace('/[^a-z0-9@._-]/i', '_', $email) . '.log';

    $c->attribute('email', $email);
    $c->attribute('line', '');
    $c->attribute('log', $log);

    @file_put_contents($log, sprintf(
        "# %s — panelix terminal oturumu — %s\n",
        $stamp,
        $email
    ), FILE_APPEND);

    fwrite(STDOUT, sprintf("terminal: oturum açıldı (%s)\n", $email));

    $shell = spawn($identity->attribute('siteUser'), $identity->attribute('home'));

    if ($shell === null) {
        $c->send("\x1b[31mShell başlatılamadı.\x1b[0m\r\n");
        $c->close(1011, 'spawn failed');

        return;
    }

    $c->attribute('proc', $shell['proc']);
    $c->attribute('stdin', $shell['stdin']);
    $c->attribute('resize', $shell['resize'] ?? null);

    if (isset($shell['listener'])) {
        // Windows: worker'ın pump bağlantısını bekle (asenkron accept)
        $listener = $shell['listener'];
        $c->attribute('listener', $listener);

        $loop->read($listener, static function ($listener) use ($loop, $c, $pump): void {
            $stdout = @stream_socket_accept($listener, 0);

            if ($stdout === false) {
                return; // yalancı uyanma — beklemeye devam
            }

            $loop->unread($listener);
            fclose($listener);
            $c->attribute('listener', null);

            $pump($c, $stdout);
        });

        // worker 5 sn içinde bağlanmazsa oturumu bırak
        $loop->timer(5.0, static function () use ($loop, $c): void {
            if ($c->attribute('stdout') === null && $c->state() === \WebSocket\Connection\Enums\State::Open) {
                teardown($loop, $c);
                $c->send("\x1b[31mShell başlatılamadı (worker zaman aşımı).\x1b[0m\r\n");
                $c->close(1011, 'worker timeout');
            }
        });
    } else {
        $pump($c, $shell['stdout']);
    }

    if (WINDOWS) {
        $c->send("Panelix Terminal (Windows)\r\n");
    }
});

$server->on('message', static function (Connection $c, Message $m): void {
    if ($c->attribute('identity')?->attribute('scope') === 'notifications') {
        return;
    }
    $payload = $m->payload;

    // Kontrol mesajı: {"type":"resize",...}
    if (str_starts_with($payload, '{"type"')) {
        $control = json_decode($payload, true);

        if (($control['type'] ?? '') === 'resize' && !WINDOWS) {
            if ($resize = $c->attribute('resize')) {
                @fwrite($resize, pack('nn', max(1, min(999, (int) ($control['rows'] ?? 30))), max(1, min(999, (int) ($control['cols'] ?? 120)))));
            }
        }

        return;
    }

    $stdin = $c->attribute('stdin');

    if (!$stdin) {
        return;
    }

    if (WINDOWS) {
        input($c, $payload);
    } else {
        @fwrite($stdin, $payload);
    }
});

$server->on('close', static function (Connection $c, Reason $r) use ($loop, $watchers, $shells): void {
    if ($watchers->contains($c)) {
        $watchers->detach($c);
        return;
    }
    $shells->detach($c);
    teardown($loop, $c);
    fwrite(STDOUT, sprintf("terminal: oturum kapandı (%s)\n", $c->attribute('email') ?: '-'));
});

$server->on('error', static function (\Throwable $e, ?Connection $c): void {
    fwrite(STDERR, sprintf(
        "terminal: hata [%s] %s (bağlantı: %s)\n",
        get_class($e),
        $e->getMessage(),
        $c?->id() ?? '-'
    ));
});

// Süresi geçmiş token dosyalarının periyodik temizliği
$loop->repeat(60.0, static fn () => sweep($tokens));

fwrite(STDOUT, sprintf(
    "terminal: dinliyor ws://%s:%d (token doğrulamalı, pty %s, token dizini %s)\n",
    $host,
    $port,
    WINDOWS ? 'yok (Windows geliştirme — cmd.exe worker köprüsü)' : 'var (script+bash)',
    $tokens
));

$server->run();
