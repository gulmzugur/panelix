<?php

declare(strict_types=1);

namespace App\Module\Panel\Entity;

use App\Module\Account\Entity\AccountUser;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'access_code')]
#[ORM\Index(name: 'idx_access_code_purpose_subject', columns: ['purpose', 'subject'])]
class AccessCode
{
    #[ORM\Id, ORM\Column(length: 64)]
    public readonly string $digest;

    #[ORM\Column(length: 32)]
    public readonly string $subject;

    #[ORM\Column(length: 64)]
    public readonly string $credential;

    public function __construct(
        User|AccountUser $user,
        string $code,
        #[ORM\Column(length: 12)] public readonly string $purpose,
        #[ORM\Column] public readonly int $expires,
    ) {
        $this->digest = hash('sha256', $code);
        $this->subject = self::subject($user);
        $this->credential = hash('sha256', $user->email().':'.$user->getPassword());
    }

    public static function subject(User|AccountUser $user): string
    {
        return ($user instanceof User ? 'panel:' : 'account:').$user->id();
    }
}
