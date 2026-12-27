<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Security;

use App\Module\Account\Entity\AccountUser;
use App\Shared\Security\AccountPolicy;
use PHPUnit\Framework\TestCase;

/**
 * Hesap yetenek matrisi testleri.
 */
final class AccountPolicyTest extends TestCase
{
    private AccountPolicy $policy;

    protected function setUp(): void
    {
        $this->policy = new AccountPolicy();
    }

    public function testOwnerCarriesAllCapabilities(): void
    {
        $owner = $this->user(AccountUser::ROLE_OWNER);

        foreach (['view', 'create', 'edit', 'execute', 'delete', 'admin'] as $capability) {
            self::assertTrue($this->policy->allows($owner, $capability), $capability);
        }
    }

    public function testAdminCannotManageUsers(): void
    {
        $admin = $this->user(AccountUser::ROLE_ADMIN);

        self::assertTrue($this->policy->allows($admin, 'delete'));
        self::assertFalse($this->policy->allows($admin, 'admin'));
    }

    public function testDeployerExecutesButCannotEdit(): void
    {
        $deployer = $this->user(AccountUser::ROLE_DEPLOYER);

        self::assertTrue($this->policy->allows($deployer, 'view'));
        self::assertTrue($this->policy->allows($deployer, 'execute'));
        self::assertFalse($this->policy->allows($deployer, 'edit'));
        self::assertFalse($this->policy->allows($deployer, 'delete'));
    }

    public function testViewerOnlyViews(): void
    {
        $viewer = $this->user(AccountUser::ROLE_VIEWER);

        self::assertTrue($this->policy->allows($viewer, 'view'));

        foreach (['create', 'edit', 'execute', 'delete', 'admin'] as $capability) {
            self::assertFalse($this->policy->allows($viewer, $capability), $capability);
        }
    }

    public function testCapabilityDerivesFromRouteAndMethod(): void
    {
        $p = $this->policy;

        self::assertSame('view', $p->capability('panelix_domain_view', 'GET'));
        self::assertSame('delete', $p->capability('panelix_domain_ssh_key_delete', 'POST'));
        self::assertSame('execute', $p->capability('panelix_services_restart', 'POST'));
        self::assertSame('execute', $p->capability('panelix_backup_restore', 'POST'));
        self::assertSame('edit', $p->capability('panelix_domain_settings_save', 'POST'));
    }

    public function testOverridesWinOverNameRules(): void
    {
        // 'new' adına rağmen kullanıcı yönetimi Owner yetkisi ister
        self::assertSame('admin', $this->policy->capability('panelix_account_user_new', 'POST'));
        // Hesap silme Owner'ın işi
        self::assertSame('admin', $this->policy->capability('panelix_account_delete', 'POST'));
    }

    public function testOnlyOwnersCanManageAccountMembers(): void
    {
        foreach (['new', 'edit', 'enable', 'disable', 'delete', 'reset'] as $action) {
            $route = 'panelix_account_user_'.$action;
            self::assertTrue($this->policy->permits($this->user(AccountUser::ROLE_OWNER), $route, 'POST'));
            foreach ([AccountUser::ROLE_ADMIN, AccountUser::ROLE_DEPLOYER, AccountUser::ROLE_VIEWER] as $role) {
                self::assertFalse($this->policy->permits($this->user($role), $route, 'POST'));
            }
        }
    }

    public function testPermitsCombinesRoleAndRoute(): void
    {
        $deployer = $this->user(AccountUser::ROLE_DEPLOYER);

        self::assertTrue($this->policy->permits($deployer, 'panelix_domain_deploy', 'POST'));
        self::assertFalse($this->policy->permits($deployer, 'panelix_domain_cron_delete', 'POST'));
    }

    public function testFileAccessAndDeploymentPermissions(): void
    {
        $viewer = $this->user(AccountUser::ROLE_VIEWER);
        $deployer = $this->user(AccountUser::ROLE_DEPLOYER);
        foreach (['panelix_domain_file_content', 'panelix_domain_file_download'] as $route) {
            foreach (['GET', 'HEAD'] as $method) {
                self::assertFalse($this->policy->permits($viewer, $route, $method));
                self::assertTrue($this->policy->permits($deployer, $route, $method));
            }
        }

        self::assertTrue($this->policy->permits($deployer, 'panelix_domain_deploy_run', 'POST'));
        foreach (['file_archive', 'certificate_install', 'certificate_renewal', 'deploy_settings'] as $action) {
            $route = 'panelix_domain_'.$action;
            self::assertSame('edit', $this->policy->capability($route, 'POST'));
            self::assertFalse($this->policy->permits($deployer, $route, 'POST'));
        }
    }

    public function testUnknownRoleFallsBackToViewer(): void
    {
        $unknown = $this->user('ROLE_ACCOUNT_SOMETHING');

        self::assertTrue($this->policy->allows($unknown, 'view'));
        self::assertFalse($this->policy->allows($unknown, 'edit'));
    }

    private function user(string $role): AccountUser
    {
        $user = new AccountUser();
        $user->setRole($role);

        return $user;
    }
}
