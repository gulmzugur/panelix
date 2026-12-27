<?php

/**
 * worker.php — Windows pipe köprüsü pump'ı (server.php,
 * oturum başına spawn eder).
 *
 * cmd.exe'nin stdio pipe'ları Windows'ta stream_select ile kullanılamaz:
 * pipe boşken "okunabilir" bildirir, blocking fread ise tüm süreci kilitler
 * (non-blocking bayrağı pipe'lar için yok sayılır). Bu yüzden stdout yönü bu
 * ayrı süreçte BLOKAYAN fread ile pompalanır — ayrı süreçte bloklanmak tam
 * da istenen davranıştır: cmd stdout → sunucunun loopback dinleyicisine TCP.
 *
 * Girdi yönü ayrıdır: sunucu, bu sürecin devraldığı STDIN pipe'ına yazar;
 * pipe doğrudan cmd.exe'ye stdin olarak verilir (sunucu yazma ucunu kapattığında
 * cmd stdin EOF alır ve çıkar).
 *
 * Sınırlama (geliştirme köprüsü): cmd'nin stderr'i NUL'a gider; pty olmadığı
 * için geçmiş/ok tuşları yoktur (sunucu tarafında echo taklidi vardır).
 *
 * Kullanım: php worker.php --port=<sunucu dinleme portu>
 */

declare(strict_types=1);

error_reporting(E_ALL & ~E_DEPRECATED);

$port = 0;
$log = null;

foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--port=')) {
        $port = (int)substr($arg, 7);
    } elseif (str_starts_with($arg, '--log=')) {
        $log = substr($arg, 6);
    }
}

/** Kısa durum satırı — sunucu --log verirse dosyaya, vermezse yok sayılır. */
function trace(?string $log, string $msg): void
{
    if ($log !== null) {
        @file_put_contents($log, '[' . date('H:i:s') . '] ' . $msg . "\n", FILE_APPEND);
    }
}

if ($port <= 0) {
    exit(1);
}

$pipes = [];

/* Düz cmd.exe: "/K chcp 65001" gibi başlangıç komutları pipe stdio ile
   süreci anında öldürüyor (errno 22 — stdin pipe kırılıyor), bu yüzden
   kullanılmaz. Çıktı OEM kod sayfasında gelir; ASCII sorunsuz, yerelleştirilmiş
   metin xterm'de bozuk görünebilir (geliştirme köprüsü sınırlaması). */
$proc = @proc_open('cmd.exe', [0 => STDIN, 1 => ['pipe', 'w']], $pipes);
trace($log, 'proc_open: ' . (is_resource($proc) ? 'ok' : 'FAIL'));

if (!is_resource($proc)) {
    exit(1);
}

/* DİKKAT: STDIN geçişli spec'te $pipes yalnız 1 indeksini içerir (0 => STDIN
   kaynak olarak verildiği için raporlanmaz); `[$out] = $pipes;` destructure'ı
   burada $out'ı null yapar. */
$out = $pipes[1];

$sock = @stream_socket_client('tcp://127.0.0.1:' . $port, $errno, $errstr, 5);
trace($log, 'connect: ' . ($sock === false ? "FAIL $errstr" : 'ok'));

if ($sock === false) {
    proc_terminate($proc);
    exit(1);
}

/* stdout pompası: cmd çıktısı → TCP. fread bloklaması burada istenen
   davranıştır; cmd kapandığında pipe EOF verir ('' döner) ve döngü biter. */
while (true) {
    $d = @fread($out, 65536);

    if ($d === '' || $d === false) {
        trace($log, 'stdout EOF/empty — cmd kapandı, döngü bitiyor');
        break;
    }

    if (@fwrite($sock, $d) === false) {
        trace($log, 'socket yazımı başarısız — sunucu kapandı');
        break;
    }
}

fclose($sock);
proc_terminate($proc);
exit(0);
