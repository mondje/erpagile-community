<?php

declare(strict_types=1);

namespace App\Core\Http;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Appel de l'API de l'application au nom de l'utilisateur connecté, comme
 * une requête de son écran (sous-requête) : mêmes droits, même société,
 * même langue. Le plancher de droits par module et le contrôle de licence
 * s'y appliquent (attribut `_guarded`).
 *
 * Sert l'import de données (chaque ligne passe par l'API du moteur) et le
 * fil d'activité (une fiche n'est visible que si l'API la montre).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class InternalRequest
{
    public function __construct(
        private readonly HttpKernelInterface $kernel,
        private readonly RequestStack $requests,
    ) {
    }

    /** @param array<string, mixed>|null $payload corps JSON (null : aucun) */
    public function call(string $method, string $uri, ?array $payload = null): Response
    {
        $main = $this->requests->getMainRequest();
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        foreach (['HTTP_X_COMPANY_ID', 'HTTP_ACCEPT_LANGUAGE', 'HTTP_AUTHORIZATION', 'REMOTE_ADDR', 'HTTP_USER_AGENT'] as $header) {
            if (null !== ($value = $main?->server->get($header))) {
                $server[$header] = $value;
            }
        }
        $request = Request::create($uri, $method, server: $server, content: null === $payload ? null : json_encode($payload, JSON_THROW_ON_ERROR));
        $request->attributes->set('_guarded', true);
        if (null !== $main) {
            $request->setLocale($main->getLocale());
            // La société choisie par l'écran (en-tête ou paramètre) vaut aussi pour la sous-requête.
            if (null === $request->headers->get('X-Company-ID') && null !== ($company = $main->query->get('companyId'))) {
                $request->headers->set('X-Company-ID', (string) $company);
            }
        }

        return $this->kernel->handle($request, HttpKernelInterface::SUB_REQUEST, true);
    }

    /**
     * GET décodé : null si la réponse n'est pas un succès.
     *
     * @return array<string, mixed>|null
     */
    public function json(string $uri): ?array
    {
        $response = $this->call('GET', $uri);
        if ($response->getStatusCode() >= 300) {
            return null;
        }
        $data = json_decode((string) $response->getContent(), true);

        return is_array($data) ? $data : null;
    }
}
