<?php

namespace App\Controller;

use App\Entity\Module;
use App\Routing\RouteRequirements;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Annotation\Route;

#[Route(
    path: '/api/access-control',
    name: 'app_acl_',
    requirements: ['id' => RouteRequirements::UUID]
)]
class AccessControlController extends AbstractController
{
    #[Route('/definitions', name: 'definitions', methods: ['GET'])]
    public function definitions(EntityManagerInterface $em): JsonResponse
    {
        $modules = $em->getRepository(Module::class)->findAll();

        $payload = [];
        foreach ($modules as $module) {
            $roles = [];
            foreach ($module->getRoles() as $r) {
                $roles[] = [
                    'id' => $r->getId(),
                    'name' => $r->getName(),
                ];
            }

            $perms = [];
            foreach ($module->getPermissions() as $p) {
                $perms[] = [
                    'id' => $p->getId(),
                    'name' => $p->getName(),
                ];
            }

            $payload[] = [
                'code' => $module->getCode(),
                'id' => $module->getId(),
                'name' => $module->getName(),
                'roles' => $roles,
                'permissions' => $perms,
                'accessLevels' => ['NONE', 'READ', 'WRITE', 'ADMIN'],
            ];
        }

        return $this->json(['modules' => $payload]);
    }
}
