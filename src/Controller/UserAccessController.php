<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Company;
use App\Entity\Module;
use App\Entity\Permission;
use App\Entity\Role;
use App\Entity\User;
use App\Entity\UserModuleAccess;
use App\Routing\RouteRequirements;
use App\Security\PermissionCatalog;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Droits d'un utilisateur : niveau d'accès par module installé et sociétés
 * autorisées. C'est l'écran qui manquait au modèle de droits : le moteur
 * (User::hasPermission, niveaux NONE < READ < WRITE < ADMIN cumulatifs)
 * existait, rien ne permettait de l'alimenter.
 *
 * Droits fins : en plus du niveau, des permissions nommées (« approuver les
 * congés ») et des rôles du module, pris dans le catalogue déduit du code
 * (PermissionCatalog). Ils demandent au moins le niveau Lecture sur le module.
 *
 * Garde-fous : il faut le droit de modifier les utilisateurs ; on ne modifie
 * pas ses propres droits ; un non-administrateur ne touche pas aux droits d'un
 * administrateur et ne donne jamais plus qu'il n'a lui-même (niveau,
 * permission ou rôle).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/users/{id}/access', name: 'app_user_access_', requirements: ['id' => RouteRequirements::UUID])]
final class UserAccessController extends AbstractController
{
    public const LEVELS = ['NONE', 'READ', 'WRITE', 'ADMIN'];

    public function __construct(private readonly PermissionCatalog $catalog)
    {
    }

    #[Route(name: 'read', methods: ['GET'])]
    public function read(User $user, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('view_users', 'admin');

        return $this->json($this->describe($user, $em), context: ['groups' => ['summary']]);
    }

    #[Route(name: 'update', methods: ['PUT', 'PATCH'])]
    public function update(User $user, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('edit_users', 'admin');
        $current = $this->getUserOrThrow();
        $t = $this->getTranslator();

        if ($user === $current) {
            return $this->violation('modules', $t->trans('access.self', [], 'errors'), 403);
        }
        if ($user->isAdmin() && !$current->isAdmin()) {
            throw $this->createAccessDeniedException($t->trans('http_error.forbidden', [], 'errors'));
        }

        $data = json_decode((string) $request->getContent(), true) ?: [];

        // Sociétés autorisées et société par défaut.
        if (isset($data['companies'])) {
            $companies = [];
            foreach ((array) $data['companies'] as $id) {
                $company = is_string($id) ? $em->getRepository(Company::class)->find($id) : null;
                if (!$company || (!$current->isAdmin() && !$current->isAuthorizedForCompany($company))) {
                    return $this->violation('companies', $t->trans('company.some_not_found', [], 'validators'));
                }
                $companies[(string) $company->getId()] = $company;
            }
            if ([] === $companies) {
                return $this->violation('companies', $t->trans('user.company.at_least_one', [], 'validators'));
            }
            $default = $companies[(string) ($data['defaultCompanyId'] ?? '')] ?? reset($companies);
            $user->setAuthorizedCompanies(new ArrayCollection(array_values($companies)));
            $user->setDefaultCompany($default);
        }

        // Niveaux d'accès par module.
        foreach ((array) ($data['modules'] ?? []) as $code => $level) {
            $level = strtoupper((string) $level);
            if (!in_array($level, self::LEVELS, true)) {
                return $this->violation('modules', $t->trans('access.invalid_level', ['%level%' => $level], 'errors'));
            }
            $module = $em->getRepository(Module::class)->findOneBy(['code' => (string) $code, 'installed' => true]);
            if (!$module) {
                return $this->violation('modules', $t->trans('access.unknown_module', ['%code%' => (string) $code], 'errors'));
            }
            if (!$current->isAdmin() && self::rank($level) > self::rank($current->getModuleAccess($module->getCode())?->getAccessLevel())) {
                return $this->violation('modules', $t->trans('access.above_own', ['%module%' => $module->getName()], 'errors'), 403);
            }

            $access = $user->getModuleAccess($module->getCode());
            if ('NONE' === $level) {
                if ($access) {
                    // orphanRemoval sur User::$modules supprime la ligne.
                    $user->getModules()->removeElement($access);
                    $em->remove($access);
                }
                continue;
            }
            if (!$access) {
                $access = (new UserModuleAccess())->setUser($user)->setModule($module);
                $user->addModule($access);
                $em->persist($access);
            }
            $access->setAccessLevel($level);
        }

        // Droits fins : permissions nommées et rôles, module par module (remplacent l'existant).
        foreach (['permissions', 'roles'] as $kind) {
            foreach ((array) ($data[$kind] ?? []) as $code => $names) {
                $module = $em->getRepository(Module::class)->findOneBy(['code' => (string) $code, 'installed' => true]);
                if (!$module) {
                    return $this->violation($kind, $t->trans('access.unknown_module', ['%code%' => (string) $code], 'errors'));
                }
                $access = $user->getModuleAccess($module->getCode());
                $names = array_values(array_unique(array_map('strval', (array) $names)));
                if ([] !== $names && (!$access || self::rank($access->getAccessLevel()) < self::rank('READ'))) {
                    return $this->violation($kind, $t->trans('access.grants_need_level', ['%module%' => $module->getName()], 'errors'));
                }
                if (!$access) {
                    continue;
                }
                $error = 'permissions' === $kind
                    ? $this->grantPermissions($access, $module, $names, $current, $em)
                    : $this->grantRoles($access, $module, $names, $current, $em);
                if (null !== $error) {
                    return $this->violation($kind, $error, 403);
                }
            }
        }

        $em->flush();

        return $this->json($this->describe($user, $em), context: ['groups' => ['summary']]);
    }

    /** @return array<string, mixed> */
    private function describe(User $user, EntityManagerInterface $em): array
    {
        $current = $this->getUserOrThrow();
        $modules = [];
        foreach ($em->getRepository(Module::class)->findBy(['installed' => true], ['name' => 'ASC']) as $module) {
            $modules[] = [
                'code' => $module->getCode(),
                'name' => $module->getName(),
                'description' => $module->getDescription(),
                'core' => $module->isCore(),
                'icon' => $module->getIcon(),
                'accessLevel' => strtoupper($user->getModuleAccess($module->getCode())?->getAccessLevel() ?? 'NONE'),
                // Niveau maximal que l'utilisateur connecté peut accorder.
                'maxLevel' => $current->isAdmin() ? 'ADMIN' : strtoupper($current->getModuleAccess($module->getCode())?->getAccessLevel() ?? 'NONE'),
                'permissions' => $this->permissions($user, $module, $current),
                'roles' => $this->roles($user, $module, $current, $em),
            ];
        }

        $companies = [];
        $visible = $current->isAdmin() ? $em->getRepository(Company::class)->findBy([], ['name' => 'ASC']) : $current->getAuthorizedCompanies()->toArray();
        foreach ($visible as $company) {
            $companies[] = [
                'id' => (string) $company->getId(),
                'name' => $company->getName(),
                'authorized' => $user->isAuthorizedForCompany($company),
                'default' => $user->getDefaultCompany()?->getId() == $company->getId(),
            ];
        }

        return [
            'user' => [
                'id' => (string) $user->getId(),
                'name' => trim($user->getFirstName().' '.$user->getLastName()) ?: $user->getUsername(),
                'email' => $user->getEmail(),
                'photo' => $user->getPhoto(),
                'userType' => $user->getUserType()->value,
                'isAdmin' => $user->isAdmin(),
            ],
            'editable' => $user !== $current && ($current->isAdmin() || !$user->isAdmin()),
            'levels' => self::LEVELS,
            'modules' => $modules,
            'companies' => $companies,
        ];
    }

    /**
     * Permissions du module : couverte ou non par le niveau, accordée nommément
     * ou non, accordable par l'utilisateur connecté.
     *
     * @return list<array<string, mixed>>
     */
    private function permissions(User $user, Module $module, User $current): array
    {
        $t = $this->getTranslator();
        $access = $user->getModuleAccess($module->getCode());
        $explicit = [];
        foreach ($access?->getPermissions() ?? [] as $permission) {
            $explicit[$permission->getName()] = true;
        }
        $rank = self::rank($access?->getAccessLevel());

        $out = [];
        foreach ($this->catalog->forModule($module->getCode()) as $name) {
            ['verb' => $verb, 'resource' => $resource] = PermissionCatalog::split($name);
            $level = PermissionCatalog::level($name) ?? 'ADMIN';
            $resourceKey = 'resource.'.$resource;
            $resourceLabel = $t->trans($resourceKey, [], 'permissions');
            $out[] = [
                'name' => $name,
                'verb' => $verb,
                'verbLabel' => $t->trans('verb.'.$verb, [], 'permissions'),
                'resource' => $resource,
                'resourceLabel' => $resourceLabel === $resourceKey ? ucfirst(str_replace('_', ' ', $resource)) : $resourceLabel,
                'level' => $level,
                'byLevel' => $rank >= self::rank($level),
                'granted' => isset($explicit[$name]),
                'grantable' => $current->isAdmin() || $current->hasPermission($name, $module->getCode()),
            ];
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function roles(User $user, Module $module, User $current, EntityManagerInterface $em): array
    {
        $access = $user->getModuleAccess($module->getCode());
        $out = [];
        foreach ($em->getRepository(Role::class)->findBy(['module' => $module], ['name' => 'ASC']) as $role) {
            $names = array_map(static fn (Permission $p) => $p->getName(), $role->getPermissions()->toArray());
            sort($names);
            $out[] = [
                'name' => $role->getName(),
                'permissions' => $names,
                'granted' => (bool) $access?->hasRole($role),
                'grantable' => $current->isAdmin() || [] === array_filter($names, static fn (string $n) => !$current->hasPermission($n, $module->getCode())),
            ];
        }

        return $out;
    }

    /** @param list<string> $names */
    private function grantPermissions(UserModuleAccess $access, Module $module, array $names, User $current, EntityManagerInterface $em): ?string
    {
        $t = $this->getTranslator();
        $known = $this->catalog->forModule($module->getCode());
        $permissions = [];
        foreach ($names as $name) {
            if (!in_array($name, $known, true)) {
                return $t->trans('access.unknown_permission', ['%permission%' => $name], 'errors');
            }
            if (!$current->isAdmin() && !$current->hasPermission($name, $module->getCode())) {
                return $t->trans('access.permission_above_own', ['%permission%' => $name], 'errors');
            }
            $permission = $em->getRepository(Permission::class)->findOneBy(['name' => $name]);
            if (!$permission) {
                $permission = (new Permission($name))->setModule($module);
                $em->persist($permission);
            }
            $permissions[] = $permission;
        }
        $access->setPermissions($permissions);

        return null;
    }

    /** @param list<string> $names */
    private function grantRoles(UserModuleAccess $access, Module $module, array $names, User $current, EntityManagerInterface $em): ?string
    {
        $t = $this->getTranslator();
        $roles = [];
        foreach ($names as $name) {
            $role = $em->getRepository(Role::class)->findOneBy(['name' => $name, 'module' => $module]);
            if (!$role) {
                return $t->trans('access.unknown_role', ['%role%' => $name], 'errors');
            }
            foreach ($role->getPermissions() as $permission) {
                if (!$current->isAdmin() && !$current->hasPermission($permission->getName(), $module->getCode())) {
                    return $t->trans('access.permission_above_own', ['%permission%' => $permission->getName()], 'errors');
                }
            }
            $roles[] = $role;
        }
        $access->clearRoles();
        foreach ($roles as $role) {
            $access->addRole($role);
        }

        return null;
    }

    private static function rank(?string $level): int
    {
        $index = array_search(strtoupper((string) $level), self::LEVELS, true);

        return false === $index ? 0 : (int) $index;
    }

    private function violation(string $field, string $message, int $status = 400): Response
    {
        return $this->json(['title' => $this->getTranslator()->trans('http_error.bad_request', [], 'errors'), 'violations' => [$field => [$message]]], $status);
    }
}
