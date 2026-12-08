<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\License\InstanceIdentity;
use App\Core\License\LicenseException;
use App\Core\License\LicenseRegistry;
use App\Core\License\LicenseSync;
use App\Core\Module\Package\MarketplaceException;
use App\Core\View\UiTranslator;
use App\Entity\Module;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Licences des modules sur abonnement.
 *
 * GET  /api/licenses : état de chaque module sur abonnement (tout utilisateur
 *                      connecté : l'interface affiche la lecture seule) ; les
 *                      administrateurs reçoivent aussi l'identifiant d'instance ;
 * POST /api/licenses : active une clé de licence {token} (administrateurs) :
 *                      abonnements, ou licence d'acquisition (`ownership`).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/licenses', name: 'api_licenses_')]
class LicenseController extends AbstractController
{
    public function __construct(
        private readonly LicenseRegistry $licenses,
        private readonly InstanceIdentity $instance,
        private readonly UiTranslator $ui,
        private readonly LicenseSync $sync,
        private readonly \App\Core\Module\Package\MarketplaceConfig $marketplace,
    ) {
    }

    #[Route(path: '', name: 'list', methods: ['GET'])]
    public function list(Request $request, EntityManagerInterface $em): Response
    {
        $user = $this->getUserOrThrow();
        $this->denyAccessUnlessGranted('read_module', 'system');
        // Licence payée en ligne ou renouvelée : récupérée sans geste, deux fois par jour au plus.
        $this->sync->autoSync();

        return $this->json([
            'instanceId' => $user->isAdmin() ? $this->instance->id() : null,
            'expiringDays' => LicenseRegistry::EXPIRING_DAYS,
            'marketplace' => $this->sync->isEnabled(),
            // Licence d'acquisition (logiciel acheté : tous les modules payants ouverts).
            'ownership' => $this->licenses->ownership(),
            'data' => $this->statuses($em, $request->getLocale()),
        ]);
    }

    /** Récupère tout de suite la licence de l'installation auprès du Marketplace. */
    #[Route(path: '/sync', name: 'sync', methods: ['POST'])]
    public function sync(Request $request, EntityManagerInterface $em): Response
    {
        if (!$this->getUserOrThrow()->isAdmin()) {
            return $this->json(['error' => $this->getTranslator()->trans('http_error.forbidden', [], 'errors')], 403);
        }
        $this->denyAccessUnlessGranted('manage_module', 'system');

        try {
            $result = $this->sync->sync();
        } catch (MarketplaceException|LicenseException $e) {
            return $this->json(['error' => $this->getTranslator()->trans($e->getMessage(), $e->params, 'validators')], $e->status);
        }

        return $this->json($result + ['ownership' => $this->licenses->ownership(), 'data' => $this->statuses($em, $request->getLocale())]);
    }

    #[Route(path: '', name: 'activate', methods: ['POST'])]
    public function activate(Request $request, EntityManagerInterface $em): Response
    {
        if (!$this->getUserOrThrow()->isAdmin()) {
            return $this->json(['error' => $this->getTranslator()->trans('http_error.forbidden', [], 'errors')], 403);
        }
        $this->denyAccessUnlessGranted('manage_module', 'system');

        $payload = json_decode((string) $request->getContent(), true);
        $token = is_array($payload) ? trim((string) ($payload['token'] ?? '')) : '';
        if ('' === $token) {
            return $this->json(['title' => $this->getTranslator()->trans('http_error.bad_request', [], 'errors'), 'violations' => ['token' => [$this->getTranslator()->trans('license.malformed', [], 'validators')]]], 400);
        }

        try {
            $applied = $this->licenses->activate($token);
        } catch (LicenseException $e) {
            return $this->json(['error' => $this->getTranslator()->trans($e->getMessage(), $e->params, 'validators')], $e->status);
        }

        return $this->json(['applied' => $applied, 'ownership' => $this->licenses->ownership(), 'data' => $this->statuses($em, $request->getLocale())]);
    }

    /** @return list<array<string, mixed>> */
    private function statuses(EntityManagerInterface $em, string $locale): array
    {
        $out = [];
        foreach ($this->licenses->subscriptionModules() as $code) {
            $module = $em->getRepository(Module::class)->findOneBy(['code' => $code]);
            $status = $this->licenses->status($code);
            $status['premiumApps'] = array_map(fn (array $app) => ['label' => $this->ui->text($app['label'], $locale)] + $app, $status['premiumApps']);
            $out[] = $status + [
                // Page d'abonnement de ce module pour cette installation (Marketplace configuré).
                'subscribeUrl' => $this->marketplace->subscribeUrl($code, $this->instance->id()),
                'name' => $this->ui->text($module?->getName() ?? $code, $locale),
                'installed' => (bool) $module?->isInstalled(),
            ];
        }

        return $out;
    }
}
