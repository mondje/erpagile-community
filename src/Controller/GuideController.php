<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Guide\GuideCatalog;
use App\Core\View\UiTranslator;
use App\Entity\Module;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Guides de prise en main, dans la langue de la requête.
 *
 * GET /api/guides        : le guide général, puis celui de chaque module
 *                          installé que l'utilisateur peut lire ;
 * GET /api/guides/{code} : un guide (Markdown), `start` pour le guide général.
 *
 * Le guide d'un module se lit avec le niveau Lecture sur ce module, comme ses
 * écrans ; le guide général est ouvert à tout utilisateur connecté.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/guides', name: 'api_guides_')]
class GuideController extends AbstractController
{
    public function __construct(
        private readonly GuideCatalog $guides,
        private readonly UiTranslator $ui,
        private readonly \App\Security\ModuleAccessGuard $access,
    ) {
    }

    #[Route(path: '', name: 'list', methods: ['GET'])]
    public function list(Request $request, EntityManagerInterface $em): Response
    {
        $this->getUserOrThrow();
        $locale = $request->getLocale();

        $items = [];
        foreach ($this->readableModules($em) as $code => $module) {
            $guide = $this->guides->find($code, $locale);
            if (null !== $guide) {
                $items[] = $this->summary($guide) + ['module' => $this->ui->text($module->getName(), $locale)];
            }
        }
        // Ordre du menu affiché : le nom du module, sans tenir compte des accents.
        $collator = class_exists(\Collator::class) ? new \Collator($locale) : null;
        usort($items, static fn (array $a, array $b) => $collator ? $collator->compare($a['module'], $b['module']) : strcmp($a['module'], $b['module']));

        $start = $this->guides->find(GuideCatalog::START, $locale);
        if (null !== $start) {
            array_unshift($items, $this->summary($start) + ['module' => null]);
        }

        return $this->json(['data' => $items]);
    }

    #[Route(path: '/{code}', name: 'show', requirements: ['code' => '[a-z0-9_]+'], methods: ['GET'])]
    public function show(string $code, Request $request, EntityManagerInterface $em): Response
    {
        $this->getUserOrThrow();

        if (GuideCatalog::START !== $code) {
            $module = $this->readableModules($em)[$code] ?? null;
            if (null === $module) {
                // Module absent, non installé ou illisible : on ne révèle pas lequel.
                $installed = $em->getRepository(Module::class)->findOneBy(['code' => $code, 'installed' => true, 'enabled' => true]);
                if ($installed && $this->guides->has($code)) {
                    $this->denyAccessUnlessGranted('view_guide', $code);
                }

                return $this->json(['title' => $this->getTranslator()->trans('http_error.not_found', [], 'errors')], 404);
            }
        }

        $guide = $this->guides->find($code, $request->getLocale());
        if (null === $guide) {
            return $this->json(['title' => $this->getTranslator()->trans('http_error.not_found', [], 'errors')], 404);
        }

        return $this->json($guide + ['module' => isset($module) ? $this->ui->text($module->getName(), $request->getLocale()) : null]);
    }

    /** @return array<string, Module> modules installés qui ont un guide et que l'utilisateur peut lire */
    private function readableModules(EntityManagerInterface $em): array
    {
        $codes = $this->guides->moduleCodes();
        if ([] === $codes) {
            return [];
        }

        $out = [];
        foreach ($em->getRepository(Module::class)->findBy(['code' => $codes, 'installed' => true, 'enabled' => true]) as $module) {
            // « view_ » est couvert par le niveau Lecture (User::hasPermission).
            if ($this->access->isOpen($module->getCode()) || $this->isGranted('view_guide', $module->getCode())) {
                $out[$module->getCode()] = $module;
            }
        }

        return $out;
    }

    /** @param array{code: string, locale: string, title: string, summary: string} $guide */
    private function summary(array $guide): array
    {
        return ['code' => $guide['code'], 'title' => $guide['title'], 'summary' => $guide['summary'], 'locale' => $guide['locale']];
    }
}
