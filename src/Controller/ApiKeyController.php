<?php

declare(strict_types=1);

namespace App\Controller;

use App\Audit\AuditTrail;
use App\Entity\ApiKey;
use App\Entity\User;
use App\Routing\RouteRequirements;
use App\Shared\Enum\AuditAction;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

/**
 * Keys of the public API (Administration › Intégrations): list, creation (the
 * key is shown once), revocation. A key acts as the chosen user; for an
 * integration, create a dedicated user with only the rights it needs.
 * Reserved to `manage_integrations` (administrators).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/system/api-keys', name: 'system_api_keys_')]
class ApiKeyController extends AbstractController
{
    #[Route(path: '', name: 'list', methods: ['GET'])]
    public function list(EntityManagerInterface $em): JsonResponse
    {
        $this->denyAccessUnlessGranted('manage_integrations', 'system');
        $keys = $em->getRepository(ApiKey::class)->findBy([], ['createdAt' => 'DESC']);

        return $this->json(['data' => array_map(fn (ApiKey $key) => $this->present($key), $keys)]);
    }

    #[Route(path: '', name: 'create', methods: ['POST'])]
    public function create(Request $request, EntityManagerInterface $em, AuditTrail $audit): JsonResponse
    {
        $this->denyAccessUnlessGranted('manage_integrations', 'system');
        $data = json_decode($request->getContent(), true) ?: [];
        $t = $this->getTranslator();
        $name = trim((string) ($data['name'] ?? ''));
        $user = is_string($data['userId'] ?? null) && Uuid::isValid($data['userId']) ? $em->find(User::class, $data['userId']) : null;
        $violations = [];
        if ('' === $name || mb_strlen($name) > 120) {
            $violations['name'] = [$t->trans('api.name_required', [], 'validators')];
        }
        if (!$user instanceof User || !$user->isActive()) {
            $violations['userId'] = [$t->trans('api.user_required', [], 'validators')];
        }
        $expires = null;
        if (!empty($data['expiresAt'])) {
            $expires = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $data['expiresAt']) ?: null;
            if (null === $expires || $expires < new \DateTimeImmutable('today')) {
                $violations['expiresAt'] = [$t->trans('api.expiry_invalid', [], 'validators')];
            }
        }
        if ([] !== $violations) {
            return $this->json(['title' => $t->trans('http_error.bad_request', [], 'errors'), 'violations' => $violations], 400);
        }

        $token = ApiKey::generate();
        $key = new ApiKey($name, $token, $user, (bool) ($data['readOnly'] ?? false), $expires, $this->getUserOrThrow());
        $em->persist($key);
        $em->flush();
        $audit->record(AuditAction::MAINTENANCE->value, 'api_key', $key->getId(), $name, ['created' => [null, $key->getHint().'…']]);

        // The key itself is only ever returned here.
        return $this->json(['key' => $token] + $this->present($key), 201);
    }

    #[Route(path: '/{id}/revoke', name: 'revoke', methods: ['POST'], requirements: ['id' => RouteRequirements::UUID])]
    public function revoke(string $id, EntityManagerInterface $em, AuditTrail $audit): JsonResponse
    {
        $this->denyAccessUnlessGranted('manage_integrations', 'system');
        $key = $em->find(ApiKey::class, $id) ?? throw $this->createNotFoundException();
        $key->revoke();
        $em->flush();
        $audit->record(AuditAction::MAINTENANCE->value, 'api_key', $key->getId(), $key->getName(), ['revoked' => [null, true]]);

        return $this->json($this->present($key));
    }

    /** @return array<string, mixed> */
    private function present(ApiKey $key): array
    {
        $user = $key->getUser();

        return [
            'id' => $key->getId(),
            'name' => $key->getName(),
            'hint' => $key->getHint().'…',
            'user' => ['id' => $user->getId(), 'name' => trim($user->getFirstName().' '.$user->getLastName()), 'email' => $user->getEmail()],
            'readOnly' => $key->isReadOnly(),
            'expiresAt' => $key->getExpiresAt()?->format('Y-m-d'),
            'lastUsedAt' => $key->getLastUsedAt()?->format(\DATE_ATOM),
            'revokedAt' => $key->getRevokedAt()?->format(\DATE_ATOM),
            'active' => $key->isUsable(new \DateTimeImmutable()),
            'createdAt' => $key->getCreatedAt()->format(\DATE_ATOM),
        ];
    }
}
