<?php

declare(strict_types=1);

namespace App\Module\Mail\Service\Verification\Test;

use App\Module\Mail\Service\Verification\MailSetupConfig;
use App\Module\Mail\Service\Verification\MailVerificationTest;
use App\Module\Mail\Service\Verification\SmtpClient;
use App\Module\Mail\Service\Verification\VerificationContext;
use App\Module\Mail\Service\Verification\VerificationResult;

class PortSmtpTest implements MailVerificationTest
{
    private readonly int $port;

    public function __construct(MailSetupConfig $setupConfig)
    {
        $this->port = $setupConfig->portSmtp();
    }

    public function key(): string
    {
        return 'port-smtp';
    }

    public function title(): string
    {
        return 'SMTP :' . $this->port;
    }

    public function run(VerificationContext $context): VerificationResult
    {
        $host = $context->mailHostname();
        $client = new SmtpClient();
        $port = $this->port;

        try {
            $client->connect($host, $port, false, 8);
            [$code, $banner] = $client->readResponse(8);

            $checks = [
                ['label' => 'Port erişilebilir', 'ok' => true, 'info' => $host . ':' . $port],
                ['label' => 'SMTP servisi yanıt veriyor', 'ok' => 220 === $code, 'info' => $code > 0 ? (string)$code : 'greeting yok'],
            ];

            if (220 !== $code) {
                return VerificationResult::failed(
                    'SMTP 220 ile yanıt vermedi',
                    sprintf('%s:%d bağlantısı başarılı oldu ama servis beklenen 220 greeting\'ini göndermedi.', $host, $port),
                    'Bir 220 SMTP greeting\'i',
                    (string)$code . ' ' . substr(trim($banner), 0, 80),
                    sprintf('Postfix çalışıyor ve %d portunu dinliyor mu kontrol edin: `sudo systemctl status postfix`.', $port)
                );
            }

            $extensions = $client->ehlo($context->mailHostname());
            $checks[] = [
                'label' => 'EHLO kabul edildi',
                'ok' => true,
                'info' => count($extensions) . ' extension',
            ];

            $client->quit();

            return VerificationResult::verified('SMTP :' . $port . ' Doğrulandı', $checks);
        } catch (\Exception $e) {
            return VerificationResult::failed(
                'SMTP portu ' . $port . ' erişilemiyor',
                sprintf('%s:%d bağlantısı kurulamadı.', $host, $port),
                sprintf('%s:%d üzerinde 220 ile yanıt veren bir TCP listener', $host, $port),
                $e->getMessage(),
                sprintf('Postfix\'in çalıştığını ve UFW\'nin %d portuna izin verdiğini kontrol edin.', $port)
            );
        }
    }
}
