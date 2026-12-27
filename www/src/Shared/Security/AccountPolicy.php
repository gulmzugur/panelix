<?php

declare(strict_types=1);

namespace App\Shared\Security;

use App\Module\Account\Entity\AccountUser;

final class AccountPolicy
{
    /**
     * Yetenek kümeleri — Owner kullanıcı/rol yönetimini de ('admin') taşır.
     */
    private const CAPABILITIES = [
        AccountUser::ROLE_OWNER => ['view', 'files', 'create', 'edit', 'execute', 'delete', 'admin'],
        AccountUser::ROLE_ADMIN => ['view', 'files', 'create', 'edit', 'execute', 'delete'],
        AccountUser::ROLE_DEPLOYER => ['view', 'files', 'execute'],
        AccountUser::ROLE_VIEWER => ['view'],
    ];

    /**
     * İsim kurallarından önce gelen açık atamalar.
     */
    private const OVERRIDES = [
        // Kullanıcı/rol yönetimi Owner'ın işi
        'panelix_account_user_edit' => 'admin',
        'panelix_account_user_new' => 'admin',
        'panelix_account_user_delete' => 'admin',
        'panelix_account_user_reset' => 'admin',
        'panelix_account_user_enable' => 'admin',
        'panelix_account_user_disable' => 'admin',
        'panelix_account_settings' => 'admin',
        // Hesap düzeyi tehlikeli işler
        'panelix_account_delete' => 'admin',
    ];

    public function allows(AccountUser $user, string $capability): bool
    {
        $capabilities = self::CAPABILITIES[$user->role()] ?? self::CAPABILITIES[AccountUser::ROLE_VIEWER];

        return in_array($capability, $capabilities, true);
    }

    /**
     * Rolü, bu rota+metod için gereken en üst yeteneğe göre kontrol eder.
     */
    public function permits(AccountUser $user, string $route, string $method): bool
    {
        return $this->allows($user, $this->capability($route, $method));
    }

    /**
     * Route adı + HTTP metodundan gereken yeteneği türetir.
     * Dosya içeriğine erişim, listeleme yetkisinden ayrı değerlendirilir.
     */
    public function capability(string $route, string $method): string
    {
        if (isset(self::OVERRIDES[$route])) {
            return self::OVERRIDES[$route];
        }

        if (in_array($method, ['GET', 'HEAD'], true)) {
            return match ($route) {
                'panelix_domain_file_content',
                'panelix_domain_file_download' => 'files',
                default => 'view',
            };
        }

        // Yalnızca açıkça tanımlanmış çalıştırma işlemlerine Deployer erişebilir.
        return match ($route) {
            'panelix_domain_deploy', 'panelix_domain_deploy_run',
            'panelix_domain_supervisor_restart', 'panelix_services_restart',
            'panelix_backup_restore' => 'execute',
            default => match (true) {
                str_ends_with($route, '_delete') => 'delete',
                str_starts_with($route, 'panelix_domain_new_'),
                str_ends_with($route, '_new'),
                str_ends_with($route, '_add'),
                str_ends_with($route, '_create') => 'create',
                default => 'edit',
            },
        };
    }
}
