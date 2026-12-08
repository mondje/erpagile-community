<?php

namespace App\Controller;

use App\Domain\User\UserDeletionService;
use App\Domain\User\UserDepartmentAssigner;
use App\Entity\Company;
use App\Entity\Department;
use App\Entity\Module;
use App\Entity\Permission;
use App\Entity\Role;
use App\Entity\User;
use App\Entity\UserModuleAccess;
use App\Routing\RouteRequirements;
use App\Security\PasswordPolicy;
use App\Service\UserPhotos;
use App\Shared\Enum\UserType;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(
    path: '/api/users',
    name: 'app_users',
    requirements: ['id' => RouteRequirements::UUID]
)]
class UserController extends AbstractController
{
    /** Types d'image acceptés pour une photo de profil, et leur extension. */
    private const PHOTO_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    private const PHOTO_MAX_BYTES = 5 * 1024 * 1024;

    private function photoDirectory(): string
    {
        $directory = (string) $this->getParameter('profile_photos_directory');
        if (!is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        return $directory;
    }

    /**
     * @throws \Throwable
     */
    #[Route(name: 'list', methods: ['GET'])]
    public function list(Request $request, EntityManagerInterface $em): Response
    {
        // Annuaire de la société : sert aussi aux listes de choix (responsable,
        // assigné…) de tous les modules ; la fiche complète et l'édition
        // restent réservées à l'administration.
        $this->getUserOrThrow();

        return $this->listEntitiesByCompany(
            $request, $em,
            User::class,
            companyField: 'defaultCompany',
            serializationGroups: ['summary']
        );
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    #[Route(path: '/create', name: 'create', methods: ['POST'])]
    public function create(Request $request, EntityManagerInterface $em, UserPasswordHasherInterface $passwordHasher, ValidatorInterface $validator, UserDepartmentAssigner $departmentAssigner, PasswordPolicy $policy, UserPhotos $photos): Response
    {
        $this->denyAccessUnlessGranted('create_users', 'admin');
        $data = json_decode($request->getContent(), true) ?: [];
        $this->guardPrivilegeEscalation(null, $data);
        $passwordErrors = $policy->violations(isset($data['password']) ? (string) $data['password'] : null);
        if ([] !== $passwordErrors) {
            unset($data['password']);
        }
        $user = new User();
        if ([] !== $passwordErrors) {
            // Empreinte provisoire pour que la validation de l'entité porte sur
            // les autres champs : toutes les erreurs sont rendues ensemble.
            $user->setPassword('!');
        }

        $photo = $this->takePhoto($data);
        $user = $this->editUser($request, $user, $data, $em, $passwordHasher, $departmentAssigner);
        if (false !== $photo && null !== ($response = $this->applyPhoto($photos, $user, $photo))) {
            return $response;
        }

        // Formulaire sans société : le compte rejoint la société active, qui
        // devient sa société par défaut (les droits se règlent ensuite).
        if ($user->getAuthorizedCompanies()->isEmpty()) {
            $user->grantCompanyAccess($this->resolveCompanyOrThrow($request, $em), makeDefault: true);
        }

        $response = $this->validate($user, null, ['Default', 'Create']);
        if (null !== $response || [] !== $passwordErrors) {
            $body = null !== $response ? (json_decode((string) $response->getContent(), true) ?: []) : [];
            $violations = $body['violations'] ?? [];
            if ([] !== $passwordErrors) {
                $violations['password'] = $passwordErrors;
            }

            return $this->json(['title' => $body['title'] ?? $this->getTranslator()->trans('http_error.bad_request', [], 'errors'), 'violations' => $violations], 400);
        }

        $em->persist($user);
        $em->flush();

        return $this->json($user, 201, context: ['groups' => ['details']]);
    }

    /**
     * @throws \ReflectionException
     */
    #[Route(path: '/{id}', methods: ['GET'])]
    public function read(Request $request, EntityManagerInterface $em): Response
    {
        $user = $this->getEntityOr404($em, User::class, $request->attributes->get('id'), $request);
        if ($user !== $this->getUserOrThrow()) {
            $this->denyAccessUnlessGranted('view_users', 'admin');
        }

        return $this->json($user, 200, context: ['groups' => ['summary', 'details']]);
    }

    /**
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     */
    #[Route(path: '/{id}', methods: ['PUT', 'PATCH'])]
    public function update(User $user, Request $request, EntityManagerInterface $em, ValidatorInterface $validator, UserPasswordHasherInterface $passwordHasher, UserDepartmentAssigner $departmentAssigner, PasswordPolicy $policy, UserPhotos $photos): Response
    {
        $this->denyAccessUnlessGranted('edit_users', 'admin');
        $payload = json_decode($request->getContent(), true) ?: [];
        if (!empty($payload['password']) && null !== ($response = $this->passwordViolations($policy, $payload['password']))) {
            return $response;
        }
        $this->guardPrivilegeEscalation($user, $payload);

        $company = $this->resolveCompanyOrThrow($request, $em);
        if ($user->getDefaultCompany() && $user->getDefaultCompany()->getId() !== $company->getId()) {
            throw $this->createAccessDeniedException($this->getTranslator()->trans('http_error.forbidden', [], 'errors'));
        }

        $data = json_decode($request->getContent(), true) ?: [];
        $photo = $this->takePhoto($data);
        $previous = $user->getProfilePicture();

        $user = $this->editUser($request, $user, $data, $em, $passwordHasher, $departmentAssigner);
        if (false !== $photo && null !== ($response = $this->applyPhoto($photos, $user, $photo))) {
            return $response;
        }

        if (null !== ($response = $this->validate($user, null, ['Default', 'Update']))) {
            return $response;
        }

        $em->flush();
        if ($previous !== $user->getProfilePicture() && null !== $previous && !str_starts_with($previous, '/uploads/employees/')) {
            $photos->remove($previous);
        }

        return $this->json($user, Response::HTTP_OK, context: ['groups' => 'details']);
    }

    /**
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     */
    #[Route(path: '/{id}', methods: ['DELETE'])]
    public function delete(Request $request, User $user, EntityManagerInterface $em, UserDeletionService $deletionService): Response
    {
        $this->denyAccessUnlessGranted('delete_users', 'admin');
        $this->resolveCompanyOrThrow($request, $em);
        if ($user === $this->getUserOrThrow()) {
            throw $this->createAccessDeniedException($this->getTranslator()->trans('http_error.forbidden', [], 'errors'));
        }
        $this->guardPrivilegeEscalation($user, []);

        try {
            $em->remove($user);
            $deletionService->delete($user, $em);
            $em->flush();
        } catch (\Exception $e) {
            $this->logErr($e, ['user_id' => $user->getId(), 'action' => 'delete_user']);
            throw new ConflictHttpException($this->getTranslator()->trans('http_error.request_cannot_be_processed', ['%id%' => $user->getId()], 'errors'), $e);
        }

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    /**
     * Changement de mot de passe. Pour son propre compte, le mot de passe
     * actuel est exigé ; pour un autre compte, le droit de modifier les
     * utilisateurs. Les sessions ouvertes avant le changement sont fermées.
     */
    #[Route(path: '/{id}/change-password', methods: ['POST'])]
    public function changePassword(User $user, Request $request, UserPasswordHasherInterface $passwordHasher, EntityManagerInterface $em, PasswordPolicy $policy): Response
    {
        $data = json_decode($request->getContent(), true) ?: [];
        $current = $this->getUserOrThrow();

        if ($user === $current) {
            if (!$passwordHasher->isPasswordValid($user, (string) ($data['currentPassword'] ?? ''))) {
                return $this->json(['title' => $this->getTranslator()->trans('http_error.bad_request', [], 'errors'), 'violations' => ['currentPassword' => [$this->getTranslator()->trans('security.current_password', [], 'errors')]]], 400);
            }
        } else {
            $this->denyAccessUnlessGranted('edit_users', 'admin');
            $this->guardPrivilegeEscalation($user, []);
        }

        $newPassword = $data['newPassword'] ?? null;
        if (null !== ($response = $this->passwordViolations($policy, $newPassword, 'newPassword'))) {
            return $response;
        }

        $user->changePassword($passwordHasher->hashPassword($user, (string) $newPassword));
        $em->flush();

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /** Réponse 400 si le mot de passe en clair ne respecte pas la règle, null sinon. */
    private function passwordViolations(PasswordPolicy $policy, mixed $plain, string $field = 'password'): ?Response
    {
        $violations = $policy->violations(is_string($plain) ? $plain : null);

        return [] === $violations ? null : $this->json([
            'title' => $this->getTranslator()->trans('http_error.bad_request', [], 'errors'),
            'violations' => [$field => $violations],
        ], 400);
    }

    /**
     * Seul un administrateur crée, modifie ou supprime un compte administrateur,
     * ou donne le profil administrateur : un gestionnaire des utilisateurs ne
     * peut pas s'octroyer davantage de droits qu'il n'en a.
     *
     * @param array<string, mixed> $payload
     */
    private function guardPrivilegeEscalation(?User $target, array $payload): void
    {
        if ($this->getUserOrThrow()->isAdmin()) {
            return;
        }
        $grantsAdmin = UserType::ADMIN->value === ($payload['userType'] ?? null);
        if ($grantsAdmin || ($target && $target->isAdmin())) {
            throw $this->createAccessDeniedException($this->getTranslator()->trans('http_error.forbidden', [], 'errors'));
        }
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    #[Route(path: '/upload-profile-photo/{userId}', name: 'upload_profile_photo', methods: ['POST'])]
    public function uploadProfilePhoto(string $userId, Request $request, EntityManagerInterface $em): Response
    {
        $user = $em->getRepository(User::class)->find($userId);
        if (!$user) {
            return $this->json(['status' => 'User not found'], 404);
        }

        $currentUser = $this->getUserOrThrow();
        if ($user !== $currentUser) {
            $this->denyAccessUnlessGranted('edit_users', 'admin');
        }
        if (!$currentUser->isAuthorizedForCompany($user->getDefaultCompany())) {
            return $this->json(['message' => 'Forbidden'], 403);
        }

        $file = $request->files->get('photo');
        if ($file) {
            // Une image, et rien d'autre : le fichier est servi tel quel depuis public/.
            $extension = self::PHOTO_TYPES[(string) $file->getMimeType()] ?? null;
            if (null === $extension || $file->getSize() > self::PHOTO_MAX_BYTES || false === @getimagesize($file->getPathname())) {
                return $this->json(['status' => $this->getTranslator()->trans('http_error.bad_request', [], 'errors')], 400);
            }
            $filename = bin2hex(random_bytes(12)).'.'.$extension;
            $file->move($this->photoDirectory(), $filename);

            $user->setProfilePicture('/uploads/profile_photos/'.$filename);
            $em->flush();
        }

        return $this->json(['profilePhotoUrl' => $user->getProfilePicture()]);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    #[Route(path: '/upload-profile-photoFromBs64/{userId}', name: 'upload_profile_photoFromBs64', methods: ['POST'])]
    public function uploadProfilePhotoFromBs64(string $userId, Request $request, EntityManagerInterface $em): Response
    {
        $user = $em->getRepository(User::class)->find($userId);
        if (!$user) {
            return $this->json(['status' => 'User not found'], 404);
        }

        $currentUser = $this->getUserOrThrow();
        if ($user !== $currentUser) {
            $this->denyAccessUnlessGranted('edit_users', 'admin');
        }
        if (!$currentUser->isAuthorizedForCompany($user->getDefaultCompany())) {
            return $this->json(['message' => 'Forbidden'], 403);
        }

        $base64Image = $request->request->get('image');
        if ($base64Image) {
            $data = base64_decode((string) preg_replace('#^data:image/[a-z]+;base64,#', '', (string) $base64Image), true);
            $info = false === $data || strlen($data) > self::PHOTO_MAX_BYTES ? false : @getimagesizefromstring($data);
            $extension = false === $info ? null : (self::PHOTO_TYPES[(string) $info['mime']] ?? null);
            if (null === $extension) {
                return $this->json(['status' => $this->getTranslator()->trans('http_error.bad_request', [], 'errors')], 400);
            }
            $filename = bin2hex(random_bytes(12)).'.'.$extension;
            $filePath = $this->photoDirectory().'/'.$filename;

            if (file_put_contents($filePath, $data)) {
                $user->setProfilePicture('/uploads/profile_photos/'.$filename);
                $em->flush();

                return $this->json(['profilePhotoUrl' => $user->getProfilePicture()]);
            }

            return $this->json(['status' => 'Failed to save image'], 500);
        }

        return $this->json(['status' => 'No image data provided'], 400);
    }

    /**
     * Manages the population of the User entity from the request data, including complex relationships.
     * This method handles complex fields, then delegates scalar fields to AbstractController::edit.
     *
     * @param Request                          $request        The current request
     * @param User                             $user           The User entity to populate
     * @param array                            $requestContent The decoded JSON body of the request
     * @param EntityManagerInterface           $em             The entity manager
     * @param UserPasswordHasherInterface|null $passwordHasher Optional password hasher for new/updated passwords
     *
     * @return object The populated User entity
     */
    public function editUser(Request $request, User $user, array $requestContent, EntityManagerInterface $em, ?UserPasswordHasherInterface $passwordHasher, UserDepartmentAssigner $departmentAssigner): object
    {
        // -------------------------------------------------
        // 1. Password
        if (isset($requestContent['password']) && '' !== $requestContent['password'] && null !== $passwordHasher) {
            $user->changePassword($passwordHasher->hashPassword($user, (string) $requestContent['password']));
        }
        unset($requestContent['password']);

        // -------------------------------------------------
        // Repositories
        $companyRepo = $em->getRepository(Company::class);
        $roleRepo = $em->getRepository(Role::class);
        $permRepo = $em->getRepository(Permission::class);
        $moduleRepo = $em->getRepository(Module::class);
        $departmentRepo = $em->getRepository(Department::class);

        // -------------------------------------------------
        // 2. Authorized companies (STABLE VERSION)
        // -------------------------------------------------
        if (isset($requestContent['authorizedCompanies']) && is_array($requestContent['authorizedCompanies'])) {
            $companies = [];

            foreach ($requestContent['authorizedCompanies'] as $id) {
                if (!is_string($id) || !Uuid::isValid($id)) {
                    throw new BadRequestHttpException("Invalid company UUID: {$id}");
                }

                $company = $companyRepo->find($id);

                if (!$company) {
                    throw new NotFoundHttpException($this->getTranslator()->trans('company.some_not_found', [], 'validators'));
                }

                $companies[] = $company;
            }

            $user->setAuthorizedCompanies(new ArrayCollection($companies));

            unset($requestContent['authorizedCompanies']);
        }

        // -------------------------------------------------
        // 3. Default company
        $defaultCompanyKey = $requestContent['defaultCompanyId']
            ?? $requestContent['defaultCompany']
            ?? null;

        if (null !== $defaultCompanyKey) {
            if (!is_string($defaultCompanyKey) || empty($defaultCompanyKey)) {
                $user->setDefaultCompany(null);
            } else {
                $defaultCompany = $companyRepo->find($defaultCompanyKey);
                if (!$defaultCompany) {
                    throw new NotFoundHttpException('Default company not found.');
                }

                if (!$user->getAuthorizedCompanies()->contains($defaultCompany)) {
                    throw new \InvalidArgumentException('Default company must be authorized.');
                }

                $user->setDefaultCompany($defaultCompany);
            }

            unset($requestContent['defaultCompanyId'], $requestContent['defaultCompany']);
        }

        // -------------------------------------------------
        // 4. MODULES (UserModuleAccess)
        if (isset($requestContent['modules']) && is_array($requestContent['modules'])) {
            // Remove existing module access
            foreach ($user->getModules() as $oldAccess) {
                $em->remove($oldAccess);
            }
            $user->getModules()->clear();

            $defaultCompany = $user->getDefaultCompany();
            if (!$defaultCompany) {
                throw new \LogicException('Default company is required before assigning modules.');
            }

            foreach ($requestContent['modules'] as $index => $data) {
                if (!is_array($data) || empty($data['module'])) {
                    throw new BadRequestHttpException("Invalid module payload at index {$index}.");
                }

                // --- Module (UUID → Entity)
                $module = $moduleRepo->find($data['module']);
                if (!$module) {
                    throw new NotFoundHttpException(sprintf('Module "%s" not found.', $data['module']));
                }

                $moduleAccess = new UserModuleAccess();
                $moduleAccess->setModule($module);
                $moduleAccess->setUser($user);
                $moduleAccess->setCompany($defaultCompany);

                // --- Access level
                $accessLevel = strtoupper($data['accessLevel'] ?? 'READ');
                if (!in_array($accessLevel, ['NONE', 'READ', 'WRITE', 'ADMIN'], true)) {
                    throw new BadRequestHttpException(sprintf('Invalid accessLevel "%s".', $accessLevel));
                }
                $moduleAccess->setAccessLevel($accessLevel);

                // --- Role (optional)
                if (!empty($data['role'])) {
                    $role = $roleRepo->find($data['role'])
                        ?? $roleRepo->findOneBy(['name' => $data['role']]);

                    if (!$role) {
                        throw new BadRequestHttpException(sprintf('Role "%s" not found.', $data['role']));
                    }

                    $moduleAccess->addRole($role);
                }

                // --- Permissions (optional) ✅
                $permissionsInput = $data['permissions'] ?? [];
                if (!is_array($permissionsInput)) {
                    throw new BadRequestHttpException('Permissions must be an array.');
                }

                $permissionEntities = [];
                foreach ($permissionsInput as $permValue) {
                    $permission = $permRepo->find($permValue)
                        ?? $permRepo->findOneBy(['name' => $permValue]);

                    if (!$permission) {
                        throw new BadRequestHttpException(sprintf('Permission "%s" not found.', $permValue));
                    }

                    $permissionEntities[] = $permission;
                }

                $moduleAccess->setPermissions($permissionEntities);

                $user->addModule($moduleAccess);
            }

            unset($requestContent['modules']);
        }

        // -------------------------------------------------
        // 5. Departments (STABLE VERSION)
        // -------------------------------------------------
        $departmentIds =
            $requestContent['departments']
            ?? $requestContent['departmentIds']
            ?? null;

        if (null !== $departmentIds) {
            if (!is_array($departmentIds)) {
                throw new BadRequestHttpException('Departments must be an array of UUID.');
            }

            $departments = [];

            foreach ($departmentIds as $id) {
                if (!is_string($id) || !Uuid::isValid($id)) {
                    throw new BadRequestHttpException("Invalid UUID format: {$id}");
                }

                $department = $departmentRepo->find($id);

                if (!$department) {
                    throw new NotFoundHttpException($this->getTranslator()->trans('department.some_not_found', [], 'validators'));
                }

                $departments[] = $department;
            }

            $departmentAssigner->assign($user, $departments);

            unset($requestContent['departments'], $requestContent['departmentIds']);
        }

        // -------------------------------------------------
        // 6. Scalar fields
        return $this->edit($user, $requestContent);
    }

    /**
     * Photo envoyée par le formulaire (`photo`) ; `false` = champ absent. Le
     * chemin `profilePicture` ne s'écrit jamais directement.
     */
    private function takePhoto(array &$data): mixed
    {
        $photo = array_key_exists('photo', $data) ? $data['photo'] : false;
        unset($data['photo'], $data['profilePicture']);

        return $photo;
    }

    private function applyPhoto(UserPhotos $photos, User $user, mixed $photo): ?Response
    {
        try {
            $photos->apply($user, $photo);
        } catch (\InvalidArgumentException $e) {
            return $this->json(['title' => $this->getTranslator()->trans('http_error.bad_request', [], 'errors'), 'violations' => ['photo' => [$this->getTranslator()->trans($e->getMessage(), [], 'validators')]]], 400);
        }

        return null;
    }
}
