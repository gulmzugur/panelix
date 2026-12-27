<?php

/**
 * Panelix terminal WebSocket sunucusu — squirtle/websocket tabanlı.
 *
 * PHP 8.2+ CLI süreci; squirtle/websocket (RFC 6455, stream_select loop)
 * üzerine kurulu. Tarayıcıdan gelen bağlantıyı tek kullanımlık token ile
 * doğrular (aşağıda), ardından bir shell süreçine köprüler: Linux'ta
 * `script` üzerinden pty'li bash; Windows geliştirmede cmd.exe — stdout
 * yönü worker.php pump'ı ile loopback TCP üzerinden gelir
 * (Windows'ta proc_open pipe'ları stream_select ile kullanılamaz).
 *
 * Kullanım:  php scripts/terminal/server.php [--listen=127.0.0.1:8085] [--www=/path/www]
 *
 * Kimlik doğrulama akışı:
 *   1. TerminalController yönetici için var/terminal/tokens/ altında
 *      120 saniye geçerli tek kullanımlık bir bilet oluşturur.
 *   2. Sayfadaki WS adresi ?token=<hex> ile açılır (tarayıcı WS API'si header
 *      ekleyemediği için cookie yerine query token).
 *   3. ticket.php bileti tüketir ve kimlik bilgilerini doğrular.
 *      Yeniden bağlanmak için yeni bir bilet gerekir.
 *
 * Ortam değişkenleri:
 *   TERMINAL_ALLOWED_ORIGINS — virgülle ayrılmış hostname allowlist'i
 *   (ör. "panel.example.com"). Boşsa tüm origin'ler kabul edilir (geliştirme
 *   varsayılanı); üretimde set edilmeli. Token tek kullanımlık olduğundan
 *   cross-site WS hijack için birincil kapı token'dır; origin ikinci katmandır.
 *
 * Üretimde nginx reverse proxy:
 *   location /terminal-ws {
 *       proxy_pass http://127.0.0.1:8085;
 *       proxy_http_version 1.1;
 *       proxy_set_header Upgrade $http_upgrade;
 *       proxy_set_header Connection "upgrade";
 *       proxy_read_timeout 3600s;
 *   }
 */

declare(strict_types=1);

error_reporting(E_ALL & ~E_DEPRECATED);

use WebSocket\Connection;
use WebSocket\Connection\Close\Reason;
use WebSocket\Message;
use WebSocket\Runtime\Loop;
use WebSocket\Security\Identity;
use WebSocket\Server;

$listen = '127.0.0.1:8085';
$wwwDir = null;

foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--listen=')) {
        $listen = substr($arg, 9);
    } elseif (str_starts_with($arg, '--www=')) {
        $wwwDir = substr($arg, 6);
    }
}

$wwwDir ??= dirname(__DIR__, 2) . '/www';
$tokens = $wwwDir . '/var/terminal/tokens';
$logs = $wwwDir . '/var/log/terminal/sessions';

require $wwwDir . '/vendor/autoload.php';

$windows = strncasecmp(PHP_OS, 'WIN', 3) === 0;
$maxClients = 5;

if (!is_dir($logs)) {
    @mkdir($logs, 0750, true);
}

if (!is_dir($tokens)) {
    @mkdir($tokens, 0700, true);
}

/* ------------------------------------------------------------------ */
/* Token doğrulama                                                     */
/* ------------------------------------------------------------------ */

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

/* ------------------------------------------------------------------ */
/* Shell süreç köprüsü                                                 */
/* ------------------------------------------------------------------ */

/**
 * Shell süreç başlatır. Linux'ta `script` pty tahsis eder (tam TTY davranışı:
 * echo, renk, job control); Windows geliştirmede cmd.exe'yi worker.php
 * üzerinden köprüler.
 *
 * Windows'ta cmd stdio pipe'ları stream_select ile kullanılamaz (pipe boşken
 * "okunabilir" der, blocking fread tüm döngüyü kilitler — non-blocking
 * bayrağı pipe'larda yok sayılır). Bu yüzden:
 *   - girdi: sunucu → worker'a devredilen pipe → cmd stdin (fwrite güvenli),
 *   - çıktı: worker (bloklayan fread pump'ı) → loopback dinleyici → loop->read.
 *
 * @return array{proc:resource, stdin:resource, stdout?:resource, listener?:resource}|null
 */
function spawn(?string $siteUser, ?string $home): ?array
{
    global $windows;

    if ($siteUser !== null) {
        if ($windows || !function_exists('posix_getpwnam')) {
            return null;
        }
        $account = posix_getpwnam($siteUser);
        if (!$account || $account['uid'] < 1000 || $account['dir'] !== $home || realpath($home) !== $home) {
            return null;
        }
    }

    if ($windows) {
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
    if ($siteUser !== null) {
        $cmd = array_merge(['/usr/bin/sudo', '-n', '-H', '-u', $siteUser, '--'], $cmd);
    }
    $pipes = [];

    $proc = @proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'a']], $pipes, '/');

    if (!is_resource($proc)) {
        return null;
    }

    $stdin = $pipes[0];
    $stdout = $pipes[1];
    stream_set_blocking($stdin, true);
    stream_set_blocking($stdout, false);

    return ['proc' => $proc, 'stdin' => $stdin, 'stdout' => $stdout];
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

    $proc = $c->attribute('proc');

    if ($proc) {
        @proc_terminate($proc);
        $c->attribute('proc', null);
    }

    $c->attribute('line', '');
}

/* ------------------------------------------------------------------ */
/* Sunucu kurulumu                                                     */
/* ------------------------------------------------------------------ */

$colon = strrpos($listen, ':');
$host = $colon === false ? $listen : substr($listen, 0, $colon);
$port = $colon === false ? 8085 : (int)substr($listen, $colon + 1);

$origins = array_values(array_filter(array_map(
    static fn (string $h): string => strtolower(trim($h)),
    explode(',', (string)getenv('TERMINAL_ALLOWED_ORIGINS'))
)));

$server = new Server([
    'listen' => ['host' => $host, 'port' => $port, 'connections' => $maxClients],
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
    $auth = $token === null ? null : consume($token, $tokens);

    if ($auth === null) {
        return null;
    }

    return new Identity($auth['email'], $auth);
});

$server->on('open', static function (Connection $c) use ($loop, $windows, $logs, $tokens, $pump): void {
    /** @var Identity $identity */
    $identity = $c->attribute('identity');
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

    $banner = $windows
        ? "\x1b[90mPanelix Terminal — Windows geliştirme ortamı (cmd.exe, pty yok)\x1b[0m\r\n"
        : "\x1b[90mPanelix Secure Shell — " . $email . "\x1b[0m\r\n";
    $c->send($banner);
});

$server->on('message', static function (Connection $c, Message $m) use ($windows): void {
    $payload = $m->payload;

    // Kontrol mesajı: {"type":"resize",...}
    if (str_starts_with($payload, '{"type"')) {
        $control = json_decode($payload, true);

        if (($control['type'] ?? '') === 'resize' && !$windows) {
            $stdin = $c->attribute('stdin');
            @fwrite($stdin, sprintf("stty cols %d rows %d\n", (int)($control['cols'] ?? 120), (int)($control['rows'] ?? 30)));
        }

        return;
    }

    $stdin = $c->attribute('stdin');

    if (!$stdin) {
        return;
    }

    if ($windows) {
        input($c, $payload);
    } else {
        @fwrite($stdin, $payload);
    }
});

$server->on('close', static function (Connection $c, Reason $r) use ($loop): void {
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
    $windows ? 'yok (Windows geliştirme — cmd.exe worker köprüsü)' : 'var (script+bash)',
    $tokens
));

$server->run();
