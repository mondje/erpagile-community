<?php

namespace App\Controller;

use App\Entity\Company;
use App\Entity\User;
use App\Routing\RouteRequirements;
use App\Service\AclInstaller;
use App\Shared\Enum\UserType;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 *
 * @todo
 *  - Upon app installation, offer to configure the default apiBaseUrl located at
 *    'public/assets/config.json' in the app's file, and test it by verifying a boolean
 *    value returned to the 'has-initial-user' API. Then, use the configured API to validate
 *    that the API is indeed installed and available.
 *
 *  - Add methods for user authentication and authorization.
 */
#[Route(
    path: '/system/users',
    name: 'app_system_users',
    requirements: ['id' => RouteRequirements::UUID]
)]
class systemController extends AbstractController
{
    /**
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     */
    #[Route(path: '/create-initial', name: 'create_initial', methods: ['POST'])]
    public function createInitial(Request $request, AclInstaller $aclInstaller, EntityManagerInterface $em, UserPasswordHasherInterface $passwordHasher, ValidatorInterface $validator, \App\Core\Module\ModuleInstaller $moduleInstaller, \App\Security\PasswordPolicy $policy): Response
    {
        // Do not allow creation of initial user if one already exists
        if ($em->getRepository(User::class)->count([]) > 0) {
            return $this->json(
                $this->getTranslator()->trans('http_error.initial_user_already_exist', ['%id%' => 'null'], 'errors'),
                status: 403
            );
        }

        $data = json_decode($request->getContent(), associative: true) ?? [];
        // « modules » désigne ici les modules à installer, pas la propriété
        // User::$modules (accès par module) : on le retire avant l'hydratation.
        $requested = array_values(array_filter((array) ($data['modules'] ?? []), 'is_string'));
        unset($data['modules']);
        // Règle de robustesse sur le mot de passe en clair, avant tout hachage.
        if ([] !== ($violations = $policy->violations(isset($data['password']) ? (string) $data['password'] : null))) {
            return $this->json(['title' => $this->getTranslator()->trans('http_error.bad_request', [], 'errors'), 'violations' => ['password' => $violations]], 400);
        }
        $plainPassword = (string) $data['password'];
        unset($data['password']);

        $user = new User();
        $this->edit($user, $data);
        $user->setUserType(userType: UserType::ADMIN);

        $user->changePassword($passwordHasher->hashPassword($user, $plainPassword));

        $company = new Company();
        $companyData = $data['company'] ?? [];

        $company->setName(name: $companyData['name'] ?? 'Default Company');
        $company->setDescription(description: $companyData['description'] ?? '');
        $company->setEmail(email: $companyData['email'] ?? null);
        $company->setPhone(phone: $companyData['phone'] ?? null);
        $company->setAddress(address: $companyData['address'] ?? '');
        $company->setAddress2(address2: $companyData['address2'] ?? null);
        $company->setWebsite(website: $companyData['website'] ?? null);
        $company->setCity($companyData['city'] ?? null);
        // Le pays désigne le pack pays (plan comptable, taxes, paie…) ; la
        // devise, si elle n'est pas choisie, est celle du pays.
        $company->setCountryCode($companyData['countryCode'] ?? null);
        $company->setCurrency($companyData['currency'] ?? null);

        $user->grantCompanyAccess($company, makeDefault: true); // associate the user with the company

        // Create default module access for the user on this company
        $moduleRepo = $em->getRepository(\App\Entity\Module::class);
        $modules = $moduleRepo->findBy(['installed' => true]);
        foreach ($modules as $module) {
            $moduleAccess = new \App\Entity\UserModuleAccess();
            $moduleAccess->setUser($user);
            $moduleAccess->setModule($module);
            $moduleAccess->setCompany($company);
            // Admin users get ADMIN access level by default
            $moduleAccess->setAccessLevel('ADMIN');
            // Optionally, you could also assign all permissions here
            // For now, the access level system will handle permission inheritance
            $em->persist($moduleAccess);
            $user->addModule($moduleAccess);
        }

        // Validate the user and company entities

        $userValidationResponse = $this->validate($user, constraint: null, groups: ['Default', 'Create']);
        if (null !== $userValidationResponse) {
            return $userValidationResponse;
        }

        $companyValidationResponse = $this->validate($company, constraint: null, groups: ['Default', 'Create']);
        if (null !== $companyValidationResponse) {
            return $companyValidationResponse;
        }

        $em->persist($company); // Persist company before user due to foreign key constraints
        $em->persist($user);
        $em->flush();

        // Modules choisis à l'étape 3 de l'assistant, installés dépendances d'abord.
        // La société existe déjà : chaque installeur la dote de ses données de
        // référence (plan comptable, types de congés, entrepôt…).
        $moduleInstaller->installWithDependencies($requested);

        // INSTALL ACL JUST AFTER FIRST USER CREATION
        $aclInstaller->install();

        return $this->json($user, status: Response::HTTP_CREATED, context: ['groups' => 'details']);
    }

    /**
     * Pays disposant d'un pack (assistant d'installation, étape 2) : code ISO,
     * nom dans la langue de la requête, devise et référentiel comptable.
     * Donnée publique, sans rapport avec l'instance.
     */
    #[Route(path: '/countries', name: 'countries', methods: ['GET'])]
    public function countries(Request $request): Response
    {
        $locale = $request->getLocale();
        $catalog = \App\Core\Localization\Localization::catalog($locale);
        foreach ($catalog as &$country) {
            $framework = \App\Core\Localization\Localization::framework($country['framework']);
            $country['frameworkName'] = $framework ? \App\Core\Localization\Localization::text($framework['name'] ?? null, $locale) : null;
        }

        return $this->json([
            'countries' => $catalog,
            'currencies' => \App\Core\Localization\Localization::currencies($locale),
        ]);
    }

    /**
     * Modules proposés par l'assistant d'installation (étape 3).
     *
     * Public tant qu'aucun utilisateur n'existe — c'est le seul moment où l'on
     * installe sans être connecté —, refusé ensuite : le catalogue complet est
     * alors servi aux administrateurs par GET /api/modules/catalog.
     */
    #[Route(path: '/available-modules', name: 'available_modules', methods: ['GET'])]
    public function availableModules(Request $request, EntityManagerInterface $em, \App\Core\Module\ModuleDiscovery $discovery, \App\Core\License\LicenseRegistry $licenses, \App\Core\View\UiTranslator $ui, #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%app.modules_path%')] string $modulesPath): Response
    {
        if ($em->getRepository(User::class)->count([]) > 0) {
            return $this->json($this->getTranslator()->trans('http_error.initial_user_already_exist', ['%id%' => 'null'], 'errors'), status: 403);
        }

        $discovery->sync($em, $modulesPath);

        $out = [];
        foreach ($em->getRepository(\App\Entity\Module::class)->findBy([], ['name' => 'ASC']) as $module) {
            $manifestPath = rtrim($modulesPath, '/').'/'.$this->dirName($module->getCode()).'/module.php';
            $manifest = is_file($manifestPath) ? (include $manifestPath) : [];
            $apps = is_array($manifest['apps'] ?? null) ? $manifest['apps'] : [];
            $out[] = [
                'code' => $module->getCode(),
                'name' => $module->getName(),
                'description' => $module->getDescription(),
                'icon' => $module->getIcon(),
                'color' => $apps[0]['color'] ?? null,
                'isCore' => $module->isCore(),
                'installed' => $module->isInstalled(),
                'dependencies' => array_values(array_map(static fn ($d) => is_array($d) ? ($d['code'] ?? '') : (string) $d, $module->getDependencies())),
                // Offre : l'assistant ne pré-coche que les modules gratuits.
                'edition' => $licenses->edition($module->getCode()),
                'trialDays' => $licenses->requiresLicense($module->getCode()) ? $licenses->trialDays($module->getCode()) : 0,
                'premiumApps' => array_map(static fn (array $a) => $ui->text($a['label'], $request->getLocale()), $licenses->premiumApps($module->getCode())),
            ];
        }

        return $this->json($out);
    }

    /** Dossier d'un module, sans tenir compte de la casse : 'crm' → CRM, 'inventory' → Inventory. */
    private function dirName(string $code): string
    {
        $wanted = str_replace('_', '', strtolower($code));
        foreach (glob($this->getParameter('app.modules_path').'/*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (strtolower(basename($dir)) === $wanted) {
                return basename($dir);
            }
        }

        return strtoupper($code);
    }

    #[Route(path: '/has-initial-user', name: 'has_initial', methods: ['GET'])]
    public function hasInitialUser(EntityManagerInterface $em): Response
    {
        $count = $em->getRepository(User::class)->count([]);

        // Return a JSON response indicating whether an initial user exists
        return $this->json(['hasUser' => $count > 0]);
    }
}
