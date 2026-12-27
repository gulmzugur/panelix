<?php

declare(strict_types=1);

namespace App\Module\Mail\Service\Verification;

use App\Module\Mail\Service\MailHelperClient;

/**
 * Domain için beklenen mail sunucusu kurulumunu CANLI sunucu
 * yapılandırmasından üretir: hostname, genel IP ve OpenDKIM key table
 * (ayrıcalıklı helper üzerinden). Değerler türetilir, hard-code edilmez.
 *
 * Portlar mail-server düzeninin dokümante değerleridir; MAIL_PORT_* env
 * override'ı opsiyoneldir.
 */
class MailSetupConfig
{
    public function __construct(
        private readonly MailHelperClient $mailHelperClient,
    ) {
    }

    public function mailHostname(string $instanceHostname = ''): string
    {
        $configured = trim((string)($_ENV['MAIL_HOSTNAME'] ?? ''));

        if ('' !== $configured) {
            return strtolower($configured);
        }

        return strtolower($instanceHostname ?: (gethostname() ?: 'localhost'));
    }

    public function portSmtp(): int
    {
        return (int)($_ENV['MAIL_PORT_SMTP'] ?? 25);
    }

    public function portSubmission(): int
    {
        return (int)($_ENV['MAIL_PORT_SUBMISSION'] ?? 587);
    }

    public function portImaps(): int
    {
        return (int)($_ENV['MAIL_PORT_IMAPS'] ?? 993);
    }

    /**
     * UI için port listesi.
     */
    public function ports(): array
    {
        return [
            [
                'key' => 'port-smtp',
                'label' => 'SMTP',
                'port' => $this->portSmtp(),
                'description' => 'Server-to-server mail delivery (diğer mail sunucuları gelen postayı bu porttan teslim eder).',
            ],
            [
                'key' => 'port-submission',
                'label' => 'Submission',
                'port' => $this->portSubmission(),
                'description' => 'Mail istemcilerinden giden posta (Outlook, Thunderbird, telefon). Kimlik doğrulama + STARTTLS gerektirir.',
            ],
            [
                'key' => 'port-imaps',
                'label' => 'IMAPS',
                'port' => $this->portImaps(),
                'description' => 'IMAP over TLS ile posta okuma (mail istemcileri kutuyu bu porttan çeker).',
            ],
        ];
    }

    /**
     * Domain'in DKIM selector + public DNS kaydı — sunucudaki OpenDKIM
     * yapılandırmasından okunur. Private key asla döndürülmez.
     */
    public function dkimInfo(string $domainName): array
    {
        try {
            return $this->mailHelperClient->dkimInfo($domainName) ?? ['configured' => false];
        } catch (\Exception $e) {
            return ['configured' => false];
        }
    }

    /**
     * Domain için beklenen tüm DNS kayıtlarını kopyalanabilir değerler ve
     * adım adım rehberle üretir.
     */
    public function expectedRecords(string $domainName, string $mailHostname, string $serverIpv4, string $serverIpv6 = ''): array
    {
        $domainName = strtolower($domainName);
        $context = new VerificationContext($domainName, $mailHostname, $serverIpv4, $serverIpv6);
        $hostLabel = $context->mailHostLabel();
        $records = [];

        // --- A ---
        $records[] = [
            'key' => 'dns-a',
            'title' => 'A Kaydı',
            'type' => 'A',
            'fields' => [
                ['label' => 'Type', 'value' => 'A'],
                ['label' => 'Host', 'value' => $hostLabel],
                ['label' => 'Value', 'value' => $serverIpv4],
            ],
            'description' => sprintf('%s mail hostname\'ini bu sunucuya (%s) işaret eder. MX kayıtları bu hostname\'i hedefler; sunucu IP\'sine çözümlenmelidir.', $mailHostname, $serverIpv4),
            'guide' => [
                $domainName . ' için DNS sağlayıcınızın DNS ayarlarını açın.',
                'Add Record seçin ve A tipini seçin.',
                sprintf('Host olarak %s, Value olarak %s girin.', $hostLabel, $serverIpv4),
                'Kaydı kaydedin, ardından gerçek DNS çözümlemesini doğrulamak için Test\'e tıklayın.',
            ],
        ];

        // --- AAAA (sunucuda genel IPv6 varsa) ---
        if ('' !== $serverIpv6) {
            $records[] = [
                'key' => 'dns-aaaa',
                'title' => 'AAAA Kaydı',
                'type' => 'AAAA',
                'fields' => [
                    ['label' => 'Type', 'value' => 'AAAA'],
                    ['label' => 'Host', 'value' => $hostLabel],
                    ['label' => 'Value', 'value' => $serverIpv6],
                ],
                'description' => sprintf('%s için opsiyonel IPv6 kaydı. Yalnızca sunucuda genel IPv6 varsa ve Postfix IPv4\'e kısıtlanmadıysa gereklidir.', $mailHostname),
                'guide' => [
                    $domainName . ' için DNS sağlayıcınızın DNS ayarlarını açın.',
                    'Add Record seçin ve AAAA tipini seçin.',
                    sprintf('Host olarak %s, Value olarak %s girin.', $hostLabel, $serverIpv6),
                    'Kaydı kaydedin, ardından gerçek DNS çözümlemesini doğrulamak için Test\'e tıklayın.',
                ],
            ];
        }

        // --- MX ---
        $records[] = [
            'key' => 'dns-mx',
            'title' => 'MX Kaydı',
            'type' => 'MX',
            'fields' => [
                ['label' => 'Type', 'value' => 'MX'],
                ['label' => 'Host', 'value' => '@'],
                ['label' => 'Value', 'value' => $mailHostname],
                ['label' => 'Priority', 'value' => '10'],
            ],
            'description' => sprintf('@%s için postanın nereye teslim edileceğini diğer mail sunucularına söyler. Doğru MX kaydı olmadan gelen posta bu sunucuya ulaşmaz.', $domainName),
            'guide' => [
                'DNS sağlayıcınızın DNS Records bölümüne gidin.',
                'Add Record seçin.',
                'MX tipini seçin.',
                sprintf('Host olarak @, Value olarak %s, Priority olarak 10 girin.', $mailHostname),
                'Kaydı kaydedin, ardından canlı DNS ile doğrulamak için Test\'e tıklayın.',
            ],
        ];

        // --- SPF ---
        $records[] = [
            'key' => 'dns-spf',
            'title' => 'SPF Kaydı',
            'type' => 'TXT',
            'fields' => [
                ['label' => 'Type', 'value' => 'TXT'],
                ['label' => 'Host', 'value' => '@'],
                ['label' => 'Value', 'value' => 'v=spf1 mx ~all'],
            ],
            'description' => 'Bu mail sunucusunun domain adına posta göndermesini yetkilendirir. Alıcı sunucular sahte göndericileri tespit etmek için kullanır. Domain başına yalnızca bir SPF kaydı bulunabilir.',
            'guide' => [
                'DNS sağlayıcınızın DNS Records bölümüne gidin.',
                'Add Record seçin ve TXT tipini seçin.',
                'Host olarak @, Value olarak v=spf1 mx ~all girin.',
                'Kaydı kaydedin, ardından sözdizimi ve sunucu yetkilendirmesini kontrol etmek için Test\'e tıklayın.',
            ],
        ];

        // --- DKIM (değerler canlı OpenDKIM yapılandırmasından) ---
        $dkim = $this->dkimInfo($domainName);
        $dkimHost = true === ($dkim['configured'] ?? false) ? ($dkim['dns']['host'] ?? '') : sprintf('mail._domainkey.%s', $domainName);
        $dkimValue = (string)($dkim['dns']['value'] ?? '');
        $dkimFields = [
            ['label' => 'Type', 'value' => 'TXT'],
            ['label' => 'Host', 'value' => $dkimHost],
        ];

        if ('' !== $dkimValue) {
            $dkimFields[] = ['label' => 'Value', 'value' => $dkimValue, 'long' => true];
        } else {
            $dkimFields[] = ['label' => 'Value', 'value' => sprintf('(selector\'ın public key\'i — sunucuda üretilir, rehbere bakın)', true === ($dkim['configured'] ?? false) ? ($dkim['selector'] ?? 'mail') : 'mail')];
        }

        $records[] = [
            'key' => 'dns-dkim',
            'title' => 'DKIM Kaydı',
            'type' => 'TXT',
            'fields' => $dkimFields,
            'description' => sprintf('Giden postadaki OpenDKIM imzaları için public key\'i içerir (selector: %s). Alıcı sunucular imzayı bu kayıtla doğrular.', (string)($dkim['selector'] ?? 'mail')),
            'guide' => [
                'Key pair sunucuda OpenDKIM ile üretildi; DNS\'e yalnızca public kısım girer.',
                'Yukarıdaki Host ve Value değerlerini kopyalayın.',
                'DNS sağlayıcınızda bu değerlerle bir TXT kaydı ekleyin.',
                'Kaydı kaydedin, ardından DNS key\'i sunucu key\'i ile karşılaştırmak için Test\'e tıklayın.',
            ],
        ];

        // --- DMARC ---
        $records[] = [
            'key' => 'dns-dmarc',
            'title' => 'DMARC Kaydı',
            'type' => 'TXT',
            'fields' => [
                ['label' => 'Type', 'value' => 'TXT'],
                ['label' => 'Host', 'value' => '_dmarc'],
                ['label' => 'Value', 'value' => sprintf('v=DMARC1; p=none; rua=mailto:postmaster@%s', $domainName)],
            ],
            'description' => 'SPF/DKIM\'den geçemeyen postalarla ne yapılacağını alıcı sunuculara söyler ve raporların gideceği adresi belirtir. p=none önerilen başlangıç politikasıdır; raporlar temiz görününce quarantine/reject\'e sıkılaştırın.',
            'guide' => [
                'DNS sağlayıcınızın DNS Records bölümüne gidin.',
                'Add Record seçin ve TXT tipini seçin.',
                sprintf('Host olarak _dmarc, Value olarak v=DMARC1; p=none; rua=mailto:postmaster@%s girin.', $domainName),
                'Kaydı kaydedin, ardından sözdizimi ve politikayı doğrulamak için Test\'e tıklayın.',
            ],
        ];

        // --- PTR / Reverse DNS ---
        $records[] = [
            'key' => 'dns-ptr',
            'title' => 'PTR / Reverse DNS',
            'type' => 'PTR',
            'fields' => [
                ['label' => 'Server IP', 'value' => $serverIpv4],
                ['label' => 'Expected hostname', 'value' => $mailHostname],
            ],
            'description' => 'Sunucu IP\'sini mail hostname\'ine geri eşler. Geçerli reverse DNS kaydı olmayan IP\'lerden gelen postayı birçok alıcı sunucu reddeder.',
            'managedByProvider' => true,
            'guide' => [
                'Bu kayıt DNS zone\'unuzda yönetilemez — sunucu/VPS sağlayıcınızda yapılandırılır (örn. Hetzner, AWS, DO: "Reverse DNS" / "PTR record" ayarı).',
                sprintf('Sağlayıcınızın reverse DNS ayarlarında %s adresini %s olarak ayarlayın.', $serverIpv4, $mailHostname),
                'Ardından canlı PTR ve forward-confirmation doğrulaması için Test\'e tıklayın.',
            ],
        ];

        return $records;
    }
}
