<?php

namespace App\Service;

use App\Entity\Module;
use App\Entity\Permission;
use App\Entity\Role;
use Doctrine\ORM\EntityManagerInterface;

class AclInstaller
{
    public function __construct(
        private EntityManagerInterface $em,
    ) {
    }

    public function install(): void
    {
        $acl = [
            'hr' => [
                'name' => 'Human Resources',
                'permissions' => [
                    'view_employees',
                    'add_employees',
                    'edit_employees',
                    'delete_employees',
                    'view_reports',
                ],
                'roles' => [
                    'ROLE_HR' => [
                        'view_employees',
                        'add_employees',
                        'edit_employees',
                    ],
                    'ROLE_HR_ADMIN' => [
                        'view_employees',
                        'add_employees',
                        'edit_employees',
                        'delete_employees',
                        'view_reports',
                    ],
                ],
            ],
            'crm' => [
                'name' => 'Customer Management',
                'permissions' => [
                    'view_clients',
                    'add_clients',
                    'edit_clients',
                    'delete_clients',
                ],
                'roles' => [
                    'ROLE_SALES' => [
                        'view_clients',
                        'add_clients',
                    ],
                    'ROLE_SALES_ADMIN' => [
                        'view_clients',
                        'add_clients',
                        'edit_clients',
                        'delete_clients',
                    ],
                ],
            ],
        ];

        foreach ($acl as $moduleCode => $moduleData) {
            $module = $this->em->getRepository(Module::class)
                ->findOneBy(['code' => $moduleCode]);

            // Un module absent n'est pas créé ici : le constructeur de Module le
            // marque installé, et l'écran l'aurait proposé sans ses tables.
            // Les modules naissent de la découverte (erpagile:modules:sync).
            if (!$module) {
                continue;
            }

            $permissionMap = [];

            foreach ($moduleData['permissions'] as $permName) {
                $permission = $this->em->getRepository(Permission::class)
                    ->findOneBy(['name' => $permName]);

                if (!$permission) {
                    $permission = new Permission($permName);
                    $module->addPermission($permission);
                    $this->em->persist($permission);
                }

                $permissionMap[$permName] = $permission;
            }

            foreach ($moduleData['roles'] as $roleName => $rolePermissions) {
                $role = $this->em->getRepository(Role::class)
                    ->findOneBy(['name' => $roleName]);

                if (!$role) {
                    $role = new Role($roleName);
                    $module->addRole($role);
                    $this->em->persist($role);
                }

                foreach ($rolePermissions as $permName) {
                    $role->addPermission($permissionMap[$permName]);
                }
            }
        }

        $this->em->flush();
    }
}
