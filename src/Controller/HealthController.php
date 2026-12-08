<?php

namespace App\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Annotation\Route;

/**
 * Sonde de santé publique : un ping base de données, rien de plus. Consommée
 * par le lanceur du frontend (bandeau "Système opérationnel") et par un
 * éventuel monitoring externe, ni l'un ni l'autre ne portent de JWT.
 */
#[Route(path: '/api/health', name: 'api_health_')]
class HealthController extends AbstractController
{
    #[Route(name: 'check', methods: ['GET'])]
    public function check(EntityManagerInterface $em): JsonResponse
    {
        try {
            $em->getConnection()->executeQuery('SELECT 1');

            return $this->json(['status' => 'ok']);
        } catch (\Throwable) {
            return $this->json(['status' => 'error'], 503);
        }
    }
}
