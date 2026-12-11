<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Api\OpenApiGenerator;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * OpenAPI description of this installation's API (installed modules only),
 * for any signed-in user or API key: import it into Postman, Insomnia, or a
 * code generator.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class ApiDocsController extends AbstractController
{
    #[Route(path: '/api/docs/openapi.json', name: 'api_docs_openapi', methods: ['GET'])]
    public function openapi(Request $request, OpenApiGenerator $generator, Connection $db, #[Autowire('%kernel.project_dir%')] string $projectDir): JsonResponse
    {
        $this->getUserOrThrow();
        $version = is_file($projectDir.'/VERSION') ? trim((string) file_get_contents($projectDir.'/VERSION')) : '0.0.0';
        $installed = array_map('strval', $db->fetchFirstColumn('SELECT code FROM modules WHERE installed = true'));
        $spec = $generator->generate($request->getSchemeAndHttpHost(), $version, $installed);

        $response = $this->json($spec, 200, [], ['json_encode_options' => JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION]);
        if ($request->query->getBoolean('download')) {
            $response->headers->set('Content-Disposition', 'attachment; filename="erpagile-openapi.json"');
        }

        return $response;
    }
}
