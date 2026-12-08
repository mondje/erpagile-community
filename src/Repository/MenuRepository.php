<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Menu;
use App\Entity\Module;
use App\Entity\User;
use App\Shared\Enum\MenuType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Menu>
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class MenuRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Menu::class);
    }

    /**
     * Retourne l'arbre de menus racine (sans parent) d'un module,
     * trié par position, avec les enfants chargés en eager loading
     * pour éviter le problème N+1.
     *
     * Les menus désactivés sont toujours exclus.
     * Le filtrage ACL est délégué à filterForUser() après récupération.
     *
     * @return Menu[]
     */
    public function findRootMenusForModule(Module $module): array
    {
        return $this->createQueryBuilder('m')
            ->leftJoin('m.children', 'c')
            ->addSelect('c')
            ->where('m.module = :module')
            ->andWhere('m.parent IS NULL')
            ->andWhere('m.enabled = true')
            ->orderBy('m.position', 'ASC')
            ->addOrderBy('c.position', 'ASC')
            ->setParameter('module', $module)
            ->getQuery()
            ->getResult();
    }

    /**
     * Filtre une liste de menus racine selon les droits de l'utilisateur.
     *
     * Règles (identiques à la logique Voter / User::hasPermission) :
     *  - Admin → tout passe
     *  - Si requiredPermission est défini → User::hasPermission() doit retourner true
     *  - Si requiredAccessLevel est défini → l'accès module doit atteindre ce niveau
     *  - Un menu TOP_LEVEL est masqué si TOUS ses enfants sont masqués
     *
     * @param Menu[] $menus
     *
     * @return Menu[]
     */
    public function filterForUser(array $menus, User $user, string $moduleCode): array
    {
        if ($user->isAdmin()) {
            return $menus;
        }

        $filtered = [];

        foreach ($menus as $menu) {
            if (!$this->isAccessible($menu, $user, $moduleCode)) {
                continue;
            }

            // Pour les TOP_LEVEL avec enfants : ne garder que les enfants accessibles
            if ($menu->getChildren()->count() > 0) {
                $accessibleChildren = array_filter(
                    $menu->getChildren()->toArray(),
                    fn (Menu $child) => $this->isAccessible($child, $user, $moduleCode),
                );

                // Masquer le TOP_LEVEL si aucun enfant n'est accessible
                if (empty($accessibleChildren) && !$menu->getRoute()) {
                    continue;
                }

                // Reconstruire la collection filtrée en mémoire
                // (on ne touche pas à Doctrine, juste à la représentation)
                $menu = clone $menu;
                $reflection = new \ReflectionProperty($menu, 'children');
                $reflection->setAccessible(true);
                $reflection->setValue($menu, new \Doctrine\Common\Collections\ArrayCollection(
                    array_values($accessibleChildren),
                ));
            }

            $filtered[] = $menu;
        }

        return $filtered;
    }

    /**
     * Vérifie si un menu est accessible à un utilisateur donné.
     */
    private function isAccessible(Menu $menu, User $user, string $moduleCode): bool
    {
        // 1. Permission explicite requise
        if ($perm = $menu->getRequiredPermission()) {
            if (!$user->hasPermission($perm, $moduleCode)) {
                return false;
            }
        }

        // 2. Niveau d'accès minimum requis
        if ($level = $menu->getRequiredAccessLevel()) {
            $access = $user->getModuleAccess($moduleCode);
            if (!$access || !$access->hasAtLeastAccessLevel($level)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Trouve un menu par son code unique.
     */
    public function findByCode(string $code): ?Menu
    {
        return $this->findOneBy(['code' => $code]);
    }

    /**
     * Returns all sidebar menus of a module (to pre-render navigation).
     *
     * @return Menu[]
     */
    public function findSidebarMenusForModule(Module $module): array
    {
        return $this->createQueryBuilder(alias: 'm')
            ->where(predicates: 'm.module = :module')
            ->andWhere(where: 'm.type IN (:types)')
            ->andWhere(where: 'm.enabled = true')
            ->andWhere(where: 'm.parent IS NULL')
            ->orderBy(sort: 'm.position', order: 'ASC')
            ->setParameter(key: 'module', value: $module)
            ->setParameter(key: 'types', value: [MenuType::SIDEBAR_SECTION->value, MenuType::SIDEBAR_ITEM->value])
            ->getQuery()
            ->getResult();
    }
}
