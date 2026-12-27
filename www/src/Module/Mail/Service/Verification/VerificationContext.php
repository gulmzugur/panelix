<?php

declare(strict_types=1);

namespace App\Module\Mail\Service\Verification;

/**
 * Bir doğrulama testinin ihtiyaç duyduğu her şeyi taşır: seçili mail domain'i,
 * beklenen mail hostname'i ve sunucu yapılandırmasından türetilen adresler
 * (asla hard-code edilmez).
 *
 * Opsiyonel alanlar yalnızca send/receive testleri tarafından kullanılır.
 */
class VerificationContext
{
    private string $domainName;
    private string $mailHostname;
    private string $serverIpv4;
    private string $serverIpv6;
    private ?string $fromAddress = null;
    private ?string $toAddress = null;

    public function __construct(string $domainName, string $mailHostname, string $serverIpv4, string $serverIpv6 = '')
    {
        $this->domainName = strtolower(trim($domainName));
        $this->mailHostname = strtolower(trim($mailHostname));
        $this->serverIpv4 = trim($serverIpv4);
        $this->serverIpv6 = trim($serverIpv6);
    }

    public function domain(): string
    {
        return $this->domainName;
    }

    public function mailHostname(): string
    {
        return $this->mailHostname;
    }

    public function serverIpv4(): string
    {
        return $this->serverIpv4;
    }

    public function serverIpv6(): string
    {
        return $this->serverIpv6;
    }

    public function fromAddress(): ?string
    {
        return $this->fromAddress;
    }

    public function setFromAddress(?string $fromAddress): self
    {
        $this->fromAddress = $fromAddress;

        return $this;
    }

    public function toAddress(): ?string
    {
        return $this->toAddress;
    }

    public function setToAddress(?string $toAddress): self
    {
        $this->toAddress = $toAddress;

        return $this;
    }

    /**
     * A kaydının host etiketi — domain'e göre relatif (örn. "mail");
     * mail hostname domain'in alt alanı değilse tam hostname döner.
     */
    public function mailHostLabel(): string
    {
        $suffix = '.' . $this->domainName;

        if (substr($this->mailHostname, -strlen($suffix)) === $suffix) {
            return substr($this->mailHostname, 0, -strlen($suffix));
        }

        return $this->mailHostname;
    }

    /**
     * Sunucu IPv4 adresi için reverse DNS adı (x.x.x.x.in-addr.arpa).
     */
    public function reverseDnsName(): string
    {
        $octets = explode('.', $this->serverIpv4);

        if (4 !== count($octets)) {
            return '';
        }

        return implode('.', array_reverse($octets)) . '.in-addr.arpa';
    }
}
