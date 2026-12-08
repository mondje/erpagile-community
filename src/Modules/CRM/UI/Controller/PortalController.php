<?php

declare(strict_types=1);

namespace App\Modules\CRM\UI\Controller;

use App\Controller\AbstractController;
use App\Core\License\LicenseRegistry;
use App\Modules\CRM\Application\Portal\PortalAuth;
use App\Modules\CRM\Application\Portal\PortalSection;
use App\Modules\CRM\Domain\Entity\PortalAccess;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * API du portail client (`/system/portal`, hors pare-feu des utilisateurs) :
 * demande de lien, ouverture de session, puis rubriques du client connecté
 * (en-tête `X-Portal-Token`). Chaque rubrique vient d'un module installé et ne
 * sert que les pièces de ce client.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/system/portal', name: 'crm_portal_')]
final class PortalController extends AbstractController
{
    private const PAGE = 20;

    /** @var array<string, PortalSection> */
    private array $sections = [];

    /** @param iterable<PortalSection> $sections */
    public function __construct(
        private readonly PortalAuth $auth,
        private readonly Connection $db,
        private readonly LicenseRegistry $licenses,
        #[AutowireIterator(PortalSection::TAG)] iterable $sections,
    ) {
        foreach ($sections as $section) {
            $this->sections[$section->code()] = $section;
        }
    }

    #[Route(path: '/login', name: 'login', methods: ['POST'])]
    public function login(Request $request): Response
    {
        $email = (string) ($this->body($request)['email'] ?? '');
        if (!filter_var(trim($email), \FILTER_VALIDATE_EMAIL)) {
            return $this->refuse('email', 'portal.email_invalid', 400);
        }
        $this->auth->requestLink($email, $request->getLocale());

        // Toujours la même réponse : elle ne dit pas si l'adresse a un accès.
        return $this->json(['message' => $this->getTranslator()->trans('portal.link_sent', [], 'validators')], Response::HTTP_ACCEPTED);
    }

    #[Route(path: '/session', name: 'session', methods: ['POST'])]
    public function session(Request $request): Response
    {
        $session = $this->auth->exchange((string) ($this->body($request)['token'] ?? ''));
        if (null === $session) {
            return $this->refuse('token', 'portal.link_invalid', 401);
        }

        return $this->json(['token' => $session['token'], 'expiresAt' => $session['expiresAt']->format(\DATE_ATOM)] + $this->profile($session['access'], $request));
    }

    #[Route(path: '/logout', name: 'logout', methods: ['POST'])]
    public function logout(Request $request): Response
    {
        $this->auth->logout($request);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    #[Route(path: '/me', name: 'me', methods: ['GET'])]
    public function me(Request $request): Response
    {
        $access = $this->auth->authenticate($request);

        return null === $access ? $this->unauthorized() : $this->json($this->profile($access, $request));
    }

    #[Route(path: '/sections/{code}', name: 'list', requirements: ['code' => '[a-z_]{2,30}'], methods: ['GET'])]
    public function list(string $code, Request $request): Response
    {
        $access = $this->auth->authenticate($request);
        if (null === $access) {
            return $this->unauthorized();
        }
        $section = $this->section($code);
        if (null === $section) {
            return $this->refuse('section', 'portal.not_found', 404);
        }
        $page = max(1, (int) $request->query->get('page', 1));
        $result = $section->list($access->getCustomer(), $page, self::PAGE, $request->getLocale());

        return $this->json([
            'data' => $result['items'],
            'meta' => ['total' => $result['total'], 'page' => $page, 'limit' => self::PAGE, 'pages' => (int) max(1, ceil($result['total'] / self::PAGE))],
            'createFields' => $section->createFields($request->getLocale()),
        ]);
    }

    #[Route(path: '/sections/{code}/{id}/pdf', name: 'pdf', requirements: ['code' => '[a-z_]{2,30}', 'id' => '[0-9a-fA-F-]{36}'], methods: ['GET'])]
    public function pdf(string $code, string $id, Request $request): Response
    {
        $access = $this->auth->authenticate($request);
        if (null === $access) {
            return $this->unauthorized();
        }
        $response = $this->section($code)?->pdf($access->getCustomer(), $id, $request->getLocale());

        return $response ?? $this->refuse('id', 'portal.not_found', 404);
    }

    #[Route(path: '/sections/{code}/{id}/{action}', name: 'act', requirements: ['code' => '[a-z_]{2,30}', 'id' => '[0-9a-fA-F-]{36}', 'action' => '[a-z_]{2,30}'], methods: ['POST'])]
    public function act(string $code, string $id, string $action, Request $request): Response
    {
        $access = $this->auth->authenticate($request);
        if (null === $access) {
            return $this->unauthorized();
        }
        $section = $this->section($code);
        if (null === $section) {
            return $this->refuse('section', 'portal.not_found', 404);
        }
        if (null !== $this->licenses->blockedWrite($section->module(), '/api/'.$section->module())) {
            return $this->refuse('section', 'portal.read_only', 402);
        }
        $refused = $section->act($access->getCustomer(), $access, $id, $action, $this->body($request));

        return null === $refused ? $this->json(['done' => true]) : $this->refuse('status', $refused, 'portal.not_found' === $refused ? 404 : 422);
    }

    #[Route(path: '/sections/{code}', name: 'create', requirements: ['code' => '[a-z_]{2,30}'], methods: ['POST'])]
    public function create(string $code, Request $request): Response
    {
        $access = $this->auth->authenticate($request);
        if (null === $access) {
            return $this->unauthorized();
        }
        $section = $this->section($code);
        if (null === $section || [] === $section->createFields($request->getLocale())) {
            return $this->refuse('section', 'portal.not_found', 404);
        }
        if (null !== $this->licenses->blockedWrite($section->module(), '/api/'.$section->module())) {
            return $this->refuse('section', 'portal.read_only', 402);
        }
        $created = $section->create($access->getCustomer(), $access, $this->body($request), $request->getLocale());

        return is_string($created) ? $this->refuse('status', $created, 422) : $this->json($created, Response::HTTP_CREATED);
    }

    /** @return array<string, mixed> */
    private function profile(PortalAccess $access, Request $request): array
    {
        $customer = $access->getCustomer();
        $company = $access->getCompany();
        $locale = $request->getLocale();
        $t = $this->getTranslator();
        $sections = [];
        foreach ($this->available() as $section) {
            $sections[] = [
                'code' => $section->code(),
                'label' => $t->trans('section.'.$section->code(), [], 'portal', $locale),
                'count' => $section->count($customer),
                'pending' => $section->pending($customer),
                'pendingLabel' => $t->trans('pending.'.$section->code(), ['%count%' => $section->pending($customer)], 'portal', $locale),
                'canCreate' => [] !== $section->createFields($locale),
            ];
        }

        return [
            'access' => ['name' => $access->getName() ?? $customer?->getName(), 'email' => $access->getEmail()],
            'customer' => ['name' => $customer?->getName()],
            'company' => ['name' => $company?->getName(), 'logo' => $company?->getLogo(), 'email' => $company?->getEmail(), 'phone' => $company?->getPhone()],
            'sections' => $sections,
        ];
    }

    /** @return list<PortalSection> */
    private function available(): array
    {
        $installed = array_flip($this->db->fetchFirstColumn('SELECT code FROM modules WHERE installed = true'));
        $list = array_values(array_filter($this->sections, static fn (PortalSection $s) => isset($installed[$s->module()])));
        usort($list, static fn (PortalSection $a, PortalSection $b) => $a->position() <=> $b->position());

        return $list;
    }

    private function section(string $code): ?PortalSection
    {
        foreach ($this->available() as $section) {
            if ($section->code() === $code) {
                return $section;
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function body(Request $request): array
    {
        $data = json_decode((string) $request->getContent(), true);

        return is_array($data) ? $data : [];
    }

    private function unauthorized(): Response
    {
        return $this->refuse('token', 'portal.session_expired', 401);
    }

    private function refuse(string $field, string $key, int $status): JsonResponse
    {
        $message = $this->getTranslator()->trans($key, [], 'validators');

        return $this->json(['title' => $message, 'violations' => [$field => [$message]]], $status);
    }
}
