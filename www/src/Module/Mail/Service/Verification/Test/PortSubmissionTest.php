<?php

declare(strict_types=1);

namespace App\Module\Mail\Service\Verification\Test;

use App\Module\Mail\Service\Verification\MailSetupConfig;
use App\Module\Mail\Service\Verification\MailVerificationTest;
use App\Module\Mail\Service\Verification\SmtpClient;
use App\Module\Mail\Service\Verification\VerificationContext;
use App\Module\Mail\Service\Verification\VerificationResult;

class PortSubmissionTest implements MailVerificationTest
{
    private readonly int $port;

    public function __construct(MailSetupConfig $setupConfig)
    {
        $this->port = $setupConfig->portSubmission();
    }

    public function key(): string
    {
        return 'port-submission';
    }

    public function title(): string
    {
        return 'Submission :' . $this->port;
    }

    public function run(VerificationContext $context): VerificationResult
    {
        $host = $context->mailHostname();
        $port = $this->port;
        $client = new SmtpClient();

        try {
            $client->connect($host, $port, false, 8);
            [$code] = $client->readResponse(8);

            $checks = [
                ['label' => 'Port erişilebilir', 'ok' => true, 'info' => $host . ':' . $port],
                ['label' => 'Submission servisi yanıt veriyor', 'ok' => 220 === $code, 'info' => $code > 0 ? (string)$code : 'greeting yok'],
            ];

            if (220 !== $code) {
                return VerificationResult::failed(
                    'Submission 220 ile yanıt vermedi',
                    sprintf('%s:%d bağlantısı başarılı oldu ama servis beklenen 220 greeting\'ini göndermedi.', $host, $port),
                    'Submission portunda bir 220 SMTP greeting\'i',
                    (string)$code,
                    sprintf('Postfix %d portunu dinliyor mu kontrol edin (master.cf submission/inet services).', $port)
                );
            }

            try {
                $extensions = $client->ehlo($context->mailHostname());
            } catch (\Exception $e) {
                $client->quit();

                return VerificationResult::failed('Submission üzerinde EHLO reddedildi', $e->getMessage(), 'EHLO kabul edildi', $e->getMessage(), 'Postfix submission yapılandırmasını kontrol edin.');
            }

            $hasStartTls = false;

            foreach ($extensions as $line) {
                if (0 === strpos(strtoupper(trim($line)), 'STARTTLS')) {
                    $hasStartTls = true;
                    break;
                }
            }

            $checks[] = ['label' => 'EHLO kabul edildi', 'ok' => true, 'info' => count($extensions) . ' extension'];
            $checks[] = ['label' => 'STARTTLS mevcut', 'ok' => $hasStartTls, 'info' => $hasStartTls ? '' : 'duyurulmuyor'];

            if (!$hasStartTls) {
                $client->quit();

                return VerificationResult::failed(
                    'Submission üzerinde STARTTLS duyurulmuyor',
                    'Submission servisi STARTTLS duyurmuyor; mail client\'lar şifreli bağlantı kuramaz.',
                    'EHLO yanıtında STARTTLS',
                    'STARTTLS eksik',
                    'main.cf içinde smtpd_tls_security_level=encrypt ayarlayın ve master.cf\'ye `-o smtpd_tls_security_level=encrypt` ile `submission inet n - n - - smtpd` ekleyin.'
                );
            }

            try {
                $client->startTls($host);
                $client->ehlo($context->mailHostname());
            } catch (\Exception $e) {
                $client->quit();

                return VerificationResult::failed('STARTTLS el sıkışması başarısız', $e->getMessage(), 'STARTTLS upgrade başarılı', $e->getMessage(), 'TLS sertifikasının geçerli olduğu ve ' . $host . ' ile eşleştiğini kontrol edin.');
            }

            $extensions = $client->ehlo($context->mailHostname());
            $hasAuth = false;

            foreach ($extensions as $line) {
                if (0 === strpos(strtoupper(trim($line)), 'AUTH ')) {
                    $hasAuth = true;
                    break;
                }
            }

            $checks[] = ['label' => 'STARTTLS sonrası AUTH duyuruluyor', 'ok' => $hasAuth, 'info' => $hasAuth ? '' : 'duyurulmuyor'];
            $client->quit();

            if (!$hasAuth) {
                return VerificationResult::warning(
                    'STARTTLS sonrası AUTH duyurulmuyor',
                    'STARTTLS mevcut ama sunucu TLS upgrade\'inden sonra SMTP AUTH duyurmuyor. Mail client\'lar kimlik doğrulayamaz.',
                    'smtpd_sasl_auth_enable=yes ayarlayın ve master.cf submission servisine -o smtpd_sasl_auth_enable=yes ekleyin.'
                );
            }

            return VerificationResult::verified('Submission :' . $port . ' Doğrulandı', $checks);
        } catch (\Exception $e) {
            return VerificationResult::failed(
                'Submission portu ' . $port . ' erişilemiyor',
                sprintf('%s:%d bağlantısı kurulamadı.', $host, $port),
                sprintf('%s:%d üzerinde 220 ile yanıt veren bir TCP listener', $host, $port),
                $e->getMessage(),
                sprintf('Postfix\'in çalıştığını ve UFW\'nin %d portuna izin verdiğini kontrol edin.', $port)
            );
        }
    }
}
