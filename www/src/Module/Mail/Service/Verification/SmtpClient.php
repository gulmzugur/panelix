<?php

declare(strict_types=1);

namespace App\Module\Mail\Service\Verification;

/**
 * Doğrulama testlerinin kullandığı minimal SMTP probe client'ı.
 *
 * Bir servisin gerçekten yanıt verip vermediğini tespit etmek için yeterli
 * SMTP konuşur: banner, EHLO (extension list), STARTTLS upgrade ve port 25
 * üzerinde tam mesaj gönderimi (kimlik doğrulaması yok — inbound teslim).
 *
 * Credential hiçbir zaman desteklenmez, okunmaz, loglanmaz. Transcript
 * yalnızca protokol yanıtlarını içerir.
 */
class SmtpClient
{
    public const EOL = "\r\n";

    /** @var resource|null */
    private mixed $stream = null;
    private array $transcript = [];

    /**
     * Bağlantıyı açar. $tls true ise socket hemen TLS konuşur
     * (implicit TLS — IMAPS/smtps portları).
     */
    public function connect(string $host, int $port, bool $tls = false, int $timeout = 8): void
    {
        $host = $this->validateHost($host);

        if ($port < 1 || $port > 65535) {
            throw new \RuntimeException('Invalid port.');
        }

        $remote = ($tls ? 'ssl://' : 'tcp://') . $host . ':' . $port;

        $context = stream_context_create([
            'ssl' => [
                'capture_peer_cert' => true,
                'peer_name' => $host,
                'verify_peer' => false,
                'verify_peer_name' => false,
            ],
        ]);

        $stream = @stream_socket_client($remote, $errorCode, $errorMessage, $timeout, STREAM_CLIENT_CONNECT, $context);

        if (false === $stream) {
            throw new \RuntimeException(sprintf('Connection to %s failed: %s', $remote, '' !== $errorMessage ? $errorMessage : 'connection timed out'));
        }

        stream_set_timeout($stream, $timeout);
        $this->stream = $stream;
        $this->transcript = [];
    }

    /**
     * Son SMTP yanıtının [code, text]'ini döndürür; çok satırlı yanıtları yönetir.
     */
    public function readResponse(int $timeout = 8): array
    {
        $this->assertConnected();

        stream_set_timeout($this->stream, $timeout);
        $lines = [];
        $code = 0;

        while (false !== ($line = fgets($this->stream, 1024))) {
            $this->transcript[] = trim($line);
            $lines[] = rtrim($line, "\r\n");

            if (4 > strlen($line) || !preg_match('/^\d{3}/', $line, $m)) {
                continue;
            }

            $code = (int)$m[0];

            if ('-' !== substr($line, 3, 1)) {
                break;
            }
        }

        return [$code, implode("\n", $lines)];
    }

    /**
     * Komut gönderir ve [code, text] döndürür.
     */
    public function command(string $command, int $timeout = 8): array
    {
        $this->assertConnected();
        fwrite($this->stream, $command . self::EOL);
        $this->transcript[] = '> ' . $command;

        return $this->readResponse($timeout);
    }

    /**
     * EHLO gönderir ve duyurulan extension satırlarını döndürür.
     */
    public function ehlo(string $clientHostname): array
    {
        [$code, $text] = $this->command('EHLO ' . $clientHostname);

        if (250 !== $code) {
            throw new \RuntimeException(sprintf('EHLO failed with code %d.', $code));
        }

        return preg_split('/\r?\n/', $text) ?: [];
    }

    /**
     * Bağlantıyı STARTTLS ile yükseltir.
     */
    public function startTls(string $hostname): void
    {
        [$code] = $this->command('STARTTLS');

        if (220 !== $code) {
            throw new \RuntimeException(sprintf('STARTTLS rejected with code %d.', $code));
        }

        $enabled = @stream_socket_enable_crypto($this->stream, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);

        if (true !== $enabled) {
            throw new \RuntimeException('The TLS handshake failed.');
        }
    }

    /**
     * Bağlı (port 25) bir oturumda mesaj gönderir.
     * Postfix kuyruk id'sini duyuruyorsa ("queued as XXXX") döndürür.
     */
    public function sendMessage(string $from, string $to, string $subject, string $body): string
    {
        $this->assertValidAddress($from);
        $this->assertValidAddress($to);

        [$code] = $this->command('MAIL FROM:<' . $from . '>');

        if (250 !== $code) {
            throw new \RuntimeException(sprintf('MAIL FROM rejected with code %d.', $code));
        }

        [$code] = $this->command('RCPT TO:<' . $to . '>');

        if (250 !== $code && 251 !== $code) {
            throw new \RuntimeException(sprintf('RCPT TO rejected with code %d — the mailbox may not exist.', $code));
        }

        [$code] = $this->command('DATA');

        if (354 !== $code) {
            throw new \RuntimeException(sprintf('DATA rejected with code %d.', $code));
        }

        $headers = sprintf(
            "From: <%s>\r\nTo: <%s>\r\nSubject: %s\r\nDate: %s\r\nMessage-ID: <%s@panelix-mail-setup>\r\nX-Mailer: panelix-mail-setup-test\r\n",
            $from,
            $to,
            $this->encodeHeader($subject),
            date('r'),
            bin2hex(random_bytes(8))
        );

        $dotStuffedBody = preg_replace('/^\./m', '..', $body) ?? $body;
        fwrite($this->stream, $headers . self::EOL . $dotStuffedBody . self::EOL . '.' . self::EOL);
        $this->transcript[] = '> (message data)';

        [$code, $text] = $this->readResponse(20);

        if (250 !== $code) {
            throw new \RuntimeException(sprintf('Message rejected with code %d.', $code));
        }

        if (preg_match('/queued as ([A-F0-9]+)/i', $text, $m)) {
            return $m[1];
        }

        return '';
    }

    public function quit(): void
    {
        if (null !== $this->stream) {
            @fwrite($this->stream, 'QUIT' . self::EOL);
            @fclose($this->stream);
            $this->stream = null;
        }
    }

    public function transcript(): array
    {
        return $this->transcript;
    }

    /**
     * Açık bağlantıdan bir satır okur — SMTP yanıt kod formatını izlemeyen
     * protokol el sıkışmaları için (örn. IMAP greeting).
     */
    public function readLine(int $timeout = 8): string
    {
        $this->assertConnected();
        stream_set_timeout($this->stream, $timeout);
        $line = fgets($this->stream, 1024);

        return false === $line ? '' : rtrim((string)$line, "\r\n");
    }

    private function assertConnected(): void
    {
        if (null === $this->stream) {
            throw new \RuntimeException('Not connected.');
        }
    }

    private function validateHost(string $host): string
    {
        if (false === filter_var($host, FILTER_VALIDATE_IP) && false === filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            throw new \RuntimeException('Invalid hostname.');
        }

        return $host;
    }

    private function assertValidAddress(string $email): void
    {
        if (254 < strlen($email) || 1 !== preg_match('/^[A-Za-z0-9._%+=-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}$/', $email)) {
            throw new \RuntimeException('Invalid email address.');
        }
    }

    private function encodeHeader(string $value): string
    {
        $value = str_replace(["\r", "\n"], ' ', $value);

        if (1 === preg_match('/[^\x20-\x7E]/', $value)) {
            return '=?UTF-8?B?' . base64_encode($value) . '?=';
        }

        return $value;
    }
}
