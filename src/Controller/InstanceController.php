<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Company;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Carte d'identité publique du serveur, lue par les applications (bureau,
 * mobile) avant la connexion : elles vérifient qu'une adresse saisie ou lue
 * dans un QR code mène bien à un serveur ERP Agile, et affichent son nom.
 *
 * Rien de secret : nom et logo de la société, version, contrat d'API.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class InstanceController extends AbstractController
{
    /** Contrat d'échange avec les applications : augmenté à chaque rupture. */
    public const API_VERSION = 1;

    /** Plus ancien contrat d'application encore accepté. */
    public const MIN_CLIENT_API = 1;

    private static function env(string $name): ?string
    {
        $value = trim((string) ($_SERVER[$name] ?? $_ENV[$name] ?? ''));

        return '' === $value ? null : $value;
    }

    #[Route(path: '/system/instance', name: 'system_instance', methods: ['GET'])]
    public function instance(EntityManagerInterface $em, \App\Core\Demo\PublicDemo $demo, #[Autowire('%kernel.project_dir%')] string $projectDir): Response
    {
        $company = $em->getRepository(Company::class)->findOneBy([], ['createdAt' => 'ASC']);
        $version = is_file($projectDir.'/VERSION') ? trim((string) file_get_contents($projectDir.'/VERSION')) : '0.0.0';

        // Instance de démonstration publique : profils et mot de passe commun (publics par nature).
        return $this->json([
            'product' => 'erpagile',
            'name' => $company?->getName(),
            'logo' => $company?->getLogo(),
            'version' => $version,
            'apiVersion' => self::API_VERSION,
            'minClientApi' => self::MIN_CLIENT_API,
            'installed' => $em->getRepository(User::class)->count([]) > 0,
            // Adresse publique déclarée à l'installation, et page de téléchargement des applications.
            'publicUrl' => self::env('APP_FRONTEND_URL'),
            'downloadsUrl' => self::env('APP_DOWNLOADS_URL'),
            // Attribution kept by every edition (NOTICE, GPL v3 section 7 b).
            'license' => \App\Core\License\LicenseRegistry::CORE_LICENSE,
            'website' => self::env('APP_PRODUCT_SITE'),
        ] + (null !== ($info = $demo->publicInfo()) ? ['demo' => $info] : []), context: ['groups' => []], headers: ['Cache-Control' => 'no-store']);
    }
}
