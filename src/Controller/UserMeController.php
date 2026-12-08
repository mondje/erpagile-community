<?php

namespace App\Controller;

use App\Entity\Company;
use App\Entity\User;
use App\Routing\RouteRequirements;
use App\Service\UserPhotos;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(
    path: '/api/me',
    name: 'api_me_',
    requirements: ['id' => RouteRequirements::UUID]
)]
class UserMeController extends AbstractController
{
    #[Route(path: '/permissions', name: 'create_permissions', methods: ['GET'])]
    public function permissions(\App\Security\TwoFactor\TwoFactor $twoFactor): JsonResponse
    {
        /** @var User|null $user */
        $user = $this->getUser();

        if (!$user) {
            return $this->json(['error' => 'Unauthenticated'], 401);
        }

        $modules = [];

        foreach ($user->getModules() as $moduleAccess) {
            $permissions = [];

            foreach ($moduleAccess->getPermissions() as $perm) {
                $permissions[] = $perm->getName();
            }
            // Permissions portées par les rôles attribués sur ce module.
            foreach ($moduleAccess->getRoles() as $role) {
                foreach ($role->getPermissions() as $perm) {
                    $permissions[] = $perm->getName();
                }
            }
            $permissions = array_values(array_unique($permissions));

            /*
             * IMPORTANT:
             * - id   : technical identifier (UUID)
             * - key  : business identifier used by frontend (hr, crm, accounting...)
             */
            $modules[] = [
                'module' => [
                    'id' => $moduleAccess->getModule()->getId(),
                    'key' => $moduleAccess->getModule()->getCode(), // ex: 'hr'
                ],
                'accessLevel' => $moduleAccess->getAccessLevel(),
                'permissions' => $permissions,
            ];
        }

        $defaultCompany = $user->getDefaultCompany();

        return $this->json([
            'user' => [
                'id' => $user->getId(),
                'username' => $user->getUsername(),
                'firstName' => $user->getFirstName(),
                'lastName' => $user->getLastName(),
                'email' => $user->getEmail(),
                'jobTitle' => $user->getJobTitle(),
                'profilePicture' => $user->getProfilePicture(),
                'photo' => $user->getPhoto(),
                'isActive' => $user->isActive(),
                'type' => $user->getUserType()->value,
                'defaultCompany' => $defaultCompany ? [
                    'id' => $defaultCompany->getId(),
                    'name' => $defaultCompany->getName(),
                ] : null,
                'authorizedCompanies' => array_map(
                    static fn (Company $company) => ['id' => $company->getId(), 'name' => $company->getName()],
                    $user->getAuthorizedCompanies()->toArray()
                ),
            ],
            'modules' => $modules,
            // Double authentification : l'écran envoie à sa mise en place un administrateur qui doit l'activer.
            'security' => ['twoFactorEnabled' => $user->isTwoFactorEnabled(), 'mustSetupTwoFactor' => $twoFactor->mustSetup($user)],
        ]);
    }

    /**
     * Sa propre photo de profil : `{photo: data URI}` pour la changer,
     * `{photo: null}` pour la retirer. Elle s'affiche dans la barre du haut,
     * la Discussion, le fil d'activité des fiches, l'Agenda et les modules.
     */
    #[Route(path: '/photo', name: 'photo', methods: ['PUT', 'POST'])]
    public function photo(Request $request, EntityManagerInterface $em, UserPhotos $photos): JsonResponse
    {
        $user = $this->getUserOrThrow();
        $data = json_decode($request->getContent(), true);
        if (!is_array($data) || !array_key_exists('photo', $data)) {
            return $this->json(['title' => $this->getTranslator()->trans('http_error.bad_request', [], 'errors'), 'violations' => ['photo' => [$this->getTranslator()->trans('upload.image.invalid', [], 'validators')]]], 400);
        }
        try {
            $previous = $photos->apply($user, $data['photo']);
        } catch (\InvalidArgumentException $e) {
            return $this->json(['title' => $this->getTranslator()->trans('http_error.bad_request', [], 'errors'), 'violations' => ['photo' => [$this->getTranslator()->trans($e->getMessage(), ['{{ limit }}' => '2'], 'validators')]]], 400);
        }
        $em->flush();
        $photos->remove($previous);

        return $this->json(['photo' => $user->getPhoto()]);
    }
}
