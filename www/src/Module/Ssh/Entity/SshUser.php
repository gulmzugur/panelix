<?php

declare(strict_types=1);

namespace App\Module\Ssh\Entity;

use App\Module\Account\Entity\Account;
use App\Shared\Database\HasPublicUuid;
use App\Shared\Database\Timestamps;
use App\Shared\Service\Crypto;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Table(name: 'ssh_user')]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class SshUser
{
    use HasPublicUuid;
    use Timestamps;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    // SSH erişimi hesabın tüm siteleri için geçerlidir.
    #[ORM\ManyToOne(targetEntity: Account::class, inversedBy: 'sshUsers')]
    #[ORM\JoinColumn(name: 'account_id', referencedColumnName: 'id', onDelete: 'CASCADE', nullable: false)]
    private ?Account $account = null;

    #[Assert\NotBlank]
    #[Assert\Regex(pattern: '/^[a-z][-a-z0-9_]+$/iD')]
    #[Assert\Length(min: 3, max: 32)]
    #[ORM\Column(type: 'string', length: 128, unique: true, nullable: false)]
    private ?string $userName = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $sshKeys = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $password = null;

    public function id(): ?int
    {
        return $this->id;
    }

    public function account(): ?Account
    {
        return $this->account;
    }

    public function setAccount(?Account $account): void
    {
        $this->account = $account;
    }

    public function user(): ?string
    {
        return $this->userName;
    }

    public function setUserName(string $userName): void
    {
        $this->userName = $userName;
    }

    /**
     * SSH kullanıcısı ev dizini: /home/<account>/<ssh-user> (hesap dizini altında).
     */
    public function home(): string
    {
        $accountDirectory = $this->account !== null ? $this->account->directory() : '';

        return '/home/' . ($accountDirectory !== '' ? $accountDirectory . '/' : '') . $this->userName;
    }

    public function keys(): ?string
    {
        return $this->sshKeys;
    }

    public function setSshKeys(?string $sshKeys): void
    {
        $this->sshKeys = $sshKeys;
    }

    public function setPassword(?string $plainPassword): void
    {
        $this->password = $plainPassword !== null ? Crypto::encrypt($plainPassword) : null;
    }

    public function plain(): ?string
    {
        return $this->password !== null ? Crypto::decrypt($this->password) : null;
    }
}
