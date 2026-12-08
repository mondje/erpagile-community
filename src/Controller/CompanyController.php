<?php

namespace App\Controller;

use App\Core\Upload\ImageUpload;
use App\Entity\Company;
use App\Routing\RouteRequirements;
use App\Shared\Enum\UserType;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\Routing\Annotation\Route;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(
    path: 'api/companies',
    name: 'app_companies_',
    requirements: ['id' => RouteRequirements::UUID]
)]
class CompanyController extends AbstractController
{
    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    #[Route(name: 'list', methods: ['GET'])]
    public function list(Request $request, EntityManagerInterface $em): Response
    {
        $user = $this->getUserOrThrow();
        $repository = $em->getRepository(Company::class);

        ['page' => $page, 'limit' => $limit, 'offset' => $offset] = $this->getPaginationParams($request);

        if ($user->isAdmin() || UserType::ADMIN === $user->getUserType()) {
            $items = $repository->findBy([], ['name' => 'ASC'], $limit, $offset);
            $total = $repository->count([]);
        } else {
            $authorizedCompanies = $user->getAuthorizedCompanies()->toArray();
            $total = count($authorizedCompanies);

            $items = array_slice($authorizedCompanies, $offset, $limit);
        }

        return $this->jsonPaginated($items, $total, $page, $limit, ['groups' => ['summary']]);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    #[Route(path: '/create', name: 'create', methods: ['POST'])]
    public function create(Request $request, EntityManagerInterface $em, ImageUpload $images): Response
    {
        $this->denyAccessUnlessGranted('create_companies', 'admin');
        $data = json_decode($request->getContent(), true) ?: [];
        $logo = $this->takeLogo($data);

        $company = $this->edit(new Company(), $data);
        if ($error = $this->applyLogo($company, $logo, $images)) {
            return $error;
        }

        if (null !== ($response = $this->validate($company, null, ['Create']))) {
            return $response;
        }

        $em->persist($company);
        // Qui crée une société y a accès : elle figure dans son sélecteur et il
        // apparaît parmi les personnes de la société (activités, mentions).
        $creator = $this->getUser();
        if ($creator instanceof \App\Entity\User && !$creator->isAuthorizedForCompany($company)) {
            $creator->grantCompanyAccess($company, makeDefault: false);
        }
        $em->flush();

        return $this->json($company, 201, context: ['groups' => 'summary']);
    }

    #[Route(path: '/{id}', name: 'read', methods: ['GET'])]
    public function read(Company $company): Response
    {
        $this->denyUnlessAuthorized($company);

        return $this->json($company);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    #[Route(path: '/{id}', name: 'update', methods: ['PUT', 'PATCH', 'POST'])]
    public function update(Request $request, Company $company, EntityManagerInterface $em, ImageUpload $images): Response
    {
        $this->denyAccessUnlessGranted('edit_companies', 'admin');
        $this->denyUnlessAuthorized($company);
        $data = json_decode($request->getContent(), true) ?: [];
        $logo = $this->takeLogo($data);

        $company = $this->edit($company, $data);
        if ($error = $this->applyLogo($company, $logo, $images)) {
            return $error;
        }

        if (null !== ($response = $this->validate($company, null, ['Update']))) {
            return $response;
        }

        $em->flush();

        return $this->json($company);
    }

    #[Route(path: '/{id}', name: 'delete', methods: ['DELETE'])]
    public function delete(Company $company, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('delete_companies', 'admin');
        $this->denyUnlessAuthorized($company);
        try {
            $em->remove($company);
            $em->flush();
        } catch (\Throwable $e) {
            $this->logErr($e, ['company_id' => $company->getId()]);
            throw new ConflictHttpException($this->getTranslator()->trans('http_error.request_cannot_be_processed', ['%id%' => $company->getId()], 'errors'), $e);
        }

        return new JsonResponse(null, 204);
    }

    /** Une société hors des sociétés autorisées de l'utilisateur n'existe pas pour lui. */
    private function denyUnlessAuthorized(Company $company): void
    {
        $user = $this->getUserOrThrow();
        if (!$user->isAdmin() && !$user->isAuthorizedForCompany($company)) {
            throw $this->createAccessDeniedException($this->getTranslator()->trans('http_error.access_denied_company', [], 'errors'));
        }
    }

    /**
     * Retire le logo de la charge utile : une image (data URI) à enregistrer,
     * null pour le retirer, absent pour n'y pas toucher.
     *
     * @param array<string, mixed> $data
     */
    private function takeLogo(array &$data): mixed
    {
        if (!array_key_exists('logo', $data)) {
            return false;
        }
        $logo = $data['logo'];
        unset($data['logo']);

        return $logo;
    }

    private function applyLogo(Company $company, mixed $logo, ImageUpload $images): ?Response
    {
        if (false === $logo || (is_string($logo) && $logo === $company->getLogo())) {
            return null;
        }
        if (null === $logo || '' === $logo) {
            $images->remove($company->getLogo());
            $company->setLogo(null);

            return null;
        }
        if (!ImageUpload::isDataUri($logo)) {
            return $this->logoError('upload.image.invalid');
        }
        try {
            // PNG ou JPEG : les formats que le moteur PDF sait imprimer.
            $path = $images->store($logo, 'logos', ['image/png', 'image/jpeg']);
        } catch (\InvalidArgumentException $e) {
            return $this->logoError($e->getMessage());
        } catch (\RuntimeException $e) {
            // Installation à corriger (droits du dossier), pas une erreur de saisie.
            $this->logErr($e->getPrevious() ?? $e);

            return $this->logoError($e->getMessage(), 500);
        }
        $images->remove($company->getLogo());
        $company->setLogo($path);

        return null;
    }

    private function logoError(string $key, int $status = 400): Response
    {
        $message = $this->getTranslator()->trans($key, [], 'validators');

        return $this->json(['title' => $this->getTranslator()->trans('http_error.bad_request', [], 'errors'), 'violations' => ['logo' => [$message]]], $status);
    }
}
