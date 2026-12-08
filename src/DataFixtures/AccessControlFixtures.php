<?php

namespace App\DataFixtures;

use App\Entity\Module;
use App\Entity\Permission;
use App\Entity\Role;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class AccessControlFixtures extends Fixture
{
    public function load(ObjectManager $manager): void
    {
        // Modules definitions (mirror the front-end list)
        $modules = [
            ['code' => 'hr', 'name' => 'Employees', 'roles' => [
                ['name' => 'admin_rh', 'label' => 'Administrator RH'],
                ['name' => 'user_rh', 'label' => 'User RH'],
            ], 'permissions' => [
                'view_employees', 'add_employees', 'edit_employees', 'delete_employees', 'view_reports',
            ]],
            ['code' => 'crm', 'name' => 'CRM', 'roles' => [
                ['name' => 'crm_manager', 'label' => 'Sales Manager'],
                ['name' => 'crm_user', 'label' => 'CRM User'],
            ], 'permissions' => [
                'view_clients', 'add_clients', 'edit_clients', 'delete_clients',
            ]],
            // ...
        ];

        foreach ($modules as $mDef) {
            $module = new Module($mDef['code'], $mDef['name']);
            $manager->persist($module);

            // Create permissions
            $permMap = [];
            foreach ($mDef['permissions'] as $permName) {
                $perm = new Permission($permName);
                $perm->setModule($module);
                $manager->persist($perm);
                $module->addPermission($perm);
                $permMap[$permName] = $perm;
            }

            // Create roles and attach permissions logically
            foreach ($mDef['roles'] as $rDef) {
                $role = new Role($rDef['name']);
                $role->setModule($module);
                // simple mapping: admin role gets all perms, user gets view only (adjust as needed)
                if (str_starts_with($rDef['name'], 'admin') || str_contains($rDef['name'], 'manager')) {
                    foreach ($permMap as $p) {
                        $role->addPermission($p);
                    }
                } else {
                    // grant view_* perms only
                    foreach ($permMap as $p) {
                        if (str_starts_with($p->getName(), 'view')) {
                            $role->addPermission($p);
                        }
                    }
                }
                $manager->persist($role);
                $module->addRole($role);
            }
        }

        $manager->flush();
    }
}
