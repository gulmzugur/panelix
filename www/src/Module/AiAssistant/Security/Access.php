<?php

declare(strict_types=1);

namespace App\Module\AiAssistant\Security;

use App\Module\Account\Entity\AccountUser;
use App\Module\Panel\Entity\User;
use App\Module\Panel\Service\Settings;
use Symfony\Component\Security\Core\User\UserInterface;

final class Access
{
    public function __construct(private readonly Settings $settings)
    {
    }

    public function scope(?UserInterface $user): ?string
    {
        if ($user instanceof User && $user->enabled() && in_array(User::ROLE_SUPER_ADMIN, $user->getRoles(), true)) {
            return 'root:'.$user->uuid();
        }
        if (!$user instanceof AccountUser || !$user->enabled() || !$user->account()?->active()
            || !in_array($user->role(), [AccountUser::ROLE_OWNER, AccountUser::ROLE_ADMIN], true)) {
            return null;
        }
        $id = $user->account()->uuid();
        $allowed = json_decode($this->settings->get('assistant_access') ?? '[]', true);

        return is_array($allowed) && in_array($id, $allowed, true) ? $id.':'.$user->uuid() : null;
    }
}
