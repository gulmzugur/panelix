<?php

declare(strict_types=1);

namespace App\Module\Mail\Service\Verification\Test;

use App\Module\Mail\Service\Verification\MailSetupConfig;
use App\Module\Mail\Service\Verification\MailVerificationTest;
use App\Module\Mail\Service\Verification\SmtpClient;
use App\Module\Mail\Service\Verification\VerificationContext;
use App\Module\Mail\Service\Verification\VerificationResult;

class PortImapsTest implements MailVerificationTest
{
    private readonly int $port;

    public function __construct(MailSetupConfig $setupConfig)
    {
        $this->port = $setupConfig->portImaps();
    }

    public function key(): string
    {
        return 'port-imaps';
    }

    public function title(): string
    {
        return 'IMAPS :' . $this->port;
    }

    public function run(VerificationContext $context): VerificationResult
    {
        $host = $context->mailHostname();
        $port = $this->port;
        $client = new SmtpClient();

        try {
            $client->connect($host, $port, true, 8);
            $greeting = $client->readLine(8);

            $checks = [
                ['label' => 'Port erişilebilir', 'ok' => true, 'info' => $host . ':' . $port],
                ['label' => 'TLS bağlantısı başarılı', 'ok' => true],
                ['label' => 'IMAP servisi yanıt veriyor', 'ok' => false !== strpos($greeting, 'OK'), 'info' => $greeting],
            ];

            $client->quit();

            if (false === strpos($greeting, 'OK')) {
                return VerificationResult::failed(
                    'IMAPS greeting\'i eksik',
                    sprintf('%s:%d üzerindeki IMAPS servisi TLS bağlantısını kabul etti ama beklenen * OK greeting\'ini göndermedi.', $host, $port),
                    '* OK ile başlayan bir satır',
                    $greeting,
                    'Dovecot\'un çalıştığını ve servis yapılandırmasının bu bağlantıya izin verdiğini kontrol edin.'
                );
            }

            return VerificationResult::verified('IMAPS :' . $port . ' Doğrulandı', $checks);
        } catch (\Exception $e) {
            return VerificationResult::failed(
                'IMAPS portu ' . $port . ' erişilemiyor',
                sprintf('%s:%d bağlantısı kurulamadı.', $host, $port),
                sprintf('%s:%d üzerinde TLS korumalı bir IMAP servisi', $host, $port),
                $e->getMessage(),
                sprintf('Dovecot\'un çalıştığını ve UFW\'nin %d portuna izin verdiğini kontrol edin.', $port)
            );
        }
    }
}
