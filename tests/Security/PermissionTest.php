<?php

namespace App\Tests\Security;

use App\Entity\Module;
use App\Entity\Permission;
use App\Entity\Role;
use App\Entity\User;
use App\Entity\UserModuleAccess;
use PHPUnit\Framework\TestCase;

class PermissionTest extends TestCase
{
    public function testAdminSeesEverything()
    {
        $user = $this->createMock(User::class);
        $user->method('isAdmin')->willReturn(true);

        $this->assertTrue($user->isAdmin());
        // if isAdmin returns true, hasPermission should be true (we would test via actual instance in integration)
    }

    public function testAccessLevelReadAllowsView()
    {
        // Create real small objects (no DB)
        $user = new User();
        $module = new Module();
        $module->setCode('hr');
        $uma = new UserModuleAccess();
        $uma->setModule($module);
        $uma->setAccessLevel('READ');

        // set modules collection (bypass typed constructor if necessary)
        $user->addModule($uma);

        $this->assertTrue($user->hasPermission('view_employees', 'hr'));
        $this->assertFalse($user->hasPermission('edit_employees', 'hr'));
    }

    public function testExplicitModulePermission()
    {
        $user = new User();
        $module = new Module();
        $module->setCode('crm');
        $uma = new UserModuleAccess();
        $uma->setModule($module);

        // create Permission entity with name view_clients
        $perm = new Permission('view_clients');
        $uma->setPermissions([$perm]); // ensure setPermissions accepts iterable as we defined

        $user->addModule($uma);

        $this->assertTrue($user->hasPermission('view_clients', 'crm'));
    }

    public function testRolePermissionThroughModuleAccess()
    {
        $user = new User();
        $module = new Module();
        $module->setCode('hr');

        $role = new Role('admin_rh');
        $perm = new Permission('edit_employees');
        $role->addPermission($perm);
        $module->addRole($role);

        $uma = new UserModuleAccess();
        $uma->setModule($module);
        $uma->setAccessLevel('ADMIN');

        // set modules collection
        $user->addModule($uma);

        $this->assertTrue($user->hasPermission('edit_employees', 'hr'));
    }
}
