<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Company;
use App\Entity\User;
use App\Shared\Enum\UserType;

/**
 * Écran des droits : niveau par module et sociétés autorisées, appliqués
 * aussitôt par le contrôle d'accès ; garde-fous contre l'élévation de droits.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class UserAccessTest extends ApiTestCase
{
    private function account(UserType $type = UserType::USER): User
    {
        $company = $this->em->getRepository(Company::class)->find($this->company->getId());
        $uid = bin2hex(random_bytes(4));
        $user = (new User())->setEmail("droits.{$uid}@example.com")->setUsername("droits_{$uid}")
            ->setFirstName('Awa')->setLastName('Traoré')->setUserType($type)->setPassword('x')->setDefaultCompany($company);
        $user->addAuthorizedCompany($company);
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    public function testLesNiveauxAccordesSAppliquentAussitot(): void
    {
        $user = $this->account();
        $token = $this->tokenFor($user);

        $this->requestAs($token, 'GET', '/api/crm/opportunities');
        self::assertSame(403, $this->status(), 'Sans accès au CRM');

        $this->request('GET', '/api/users/'.$user->getId().'/access');
        $this->assertStatus(200);
        $modules = array_column($this->json()['modules'], 'accessLevel', 'code');
        self::assertSame('NONE', $modules['crm']);

        $this->request('PUT', '/api/users/'.$user->getId().'/access', ['modules' => ['crm' => 'READ', 'hr' => 'WRITE']]);
        $this->assertStatus(200);

        $this->requestAs($token, 'GET', '/api/crm/opportunities');
        self::assertSame(200, $this->status(), 'Lecture du CRM accordée');
        $this->requestAs($token, 'POST', '/api/hr/jobs/create', ['title' => 'Magasinier '.bin2hex(random_bytes(2))]);
        self::assertContains($this->status(), [201, 400], 'Écriture RH accordée (201, ou 400 de validation)');
        $this->requestAs($token, 'DELETE', '/api/hr/leave-types/01a0f957-b2b7-7b11-821b-62d85f9e2a5b');
        self::assertSame(403, $this->status(), 'Supprimer relève de l\'administration du module');

        $this->request('PUT', '/api/users/'.$user->getId().'/access', ['modules' => ['crm' => 'NONE']]);
        $this->assertStatus(200);
        $this->requestAs($token, 'GET', '/api/crm/opportunities');
        self::assertSame(403, $this->status(), 'Accès retiré');
    }

    public function testLesSocietesAutoriseesSontModifiables(): void
    {
        $user = $this->account();
        $second = (new Company())->setName('Filiale droits '.bin2hex(random_bytes(3)))->setCountryCode('CI');
        $this->em->persist($second);
        $this->em->flush();

        $first = $this->em->getRepository(Company::class)->findOneBy([], ['createdAt' => 'ASC']);
        $this->request('PUT', '/api/users/'.$user->getId().'/access', ['companies' => [(string) $first->getId(), (string) $second->getId()], 'defaultCompanyId' => (string) $second->getId()]);
        $this->assertStatus(200);
        $companies = array_column($this->json()['companies'], null, 'id');
        self::assertTrue($companies[(string) $second->getId()]['authorized']);
        self::assertTrue($companies[(string) $second->getId()]['default']);

        $this->request('PUT', '/api/users/'.$user->getId().'/access', ['companies' => []]);
        self::assertSame(400, $this->status(), 'Au moins une société');
    }

    public function testPasDElevationDeDroits(): void
    {
        $manager = $this->account(UserType::USER);
        $this->request('PUT', '/api/users/'.$manager->getId().'/access', ['modules' => ['admin' => 'ADMIN', 'crm' => 'READ']]);
        $this->assertStatus(200);
        $token = $this->tokenFor($manager);

        $target = $this->account();
        $this->requestAs($token, 'PUT', '/api/users/'.$target->getId().'/access', ['modules' => ['crm' => 'WRITE']]);
        self::assertSame(403, $this->status(), 'Pas plus que son propre niveau');
        $this->requestAs($token, 'PUT', '/api/users/'.$target->getId().'/access', ['modules' => ['crm' => 'READ']]);
        self::assertSame(200, $this->status(), 'Jusqu\'à son propre niveau');

        $this->requestAs($token, 'PUT', '/api/users/'.$manager->getId().'/access', ['modules' => ['hr' => 'ADMIN']]);
        self::assertSame(403, $this->status(), 'Pas ses propres droits');

        $admin = $this->account(UserType::ADMIN);
        $this->requestAs($token, 'PUT', '/api/users/'.$admin->getId().'/access', ['modules' => ['crm' => 'NONE']]);
        self::assertSame(403, $this->status(), 'Pas les droits d\'un administrateur');

        $this->request('PUT', '/api/users/'.$target->getId().'/access', ['modules' => ['crm' => 'SUPER']]);
        self::assertSame(400, $this->status(), 'Niveau inconnu');
    }

    public function testLesDroitsFinsSAjoutentAuNiveau(): void
    {
        // Une demande de congé soumise, à décider.
        $uid = bin2hex(random_bytes(3));
        $this->request('POST', '/api/hr/employees/create', ['firstName' => 'Kadi', 'lastName' => 'Fin '.$uid, 'contractType' => 'permanent', 'hireDate' => '2024-01-08']);
        $this->assertStatus(201);
        $employee = $this->json()['id'];
        $this->request('GET', '/api/hr/leave-types');
        $types = array_column($this->json()['data'], 'id', 'code');
        $this->request('POST', '/api/hr/leaves/create', ['employeeId' => $employee, 'leaveTypeId' => $types['CP'], 'startDate' => '2026-12-07', 'endDate' => '2026-12-09']);
        $this->assertStatus(201);
        $leave = $this->json()['id'];
        $this->request('POST', "/api/hr/leaves/{$leave}/submit");
        $this->assertStatus(200);

        $user = $this->account();
        $token = $this->tokenFor($user);
        $this->request('PUT', '/api/users/'.$user->getId().'/access', ['modules' => ['hr' => 'READ']]);
        $this->assertStatus(200);
        $this->requestAs($token, 'POST', "/api/hr/leaves/{$leave}/approve");
        self::assertSame(403, $this->status(), 'La lecture seule ne décide pas');

        // Lecture + « approuver les congés » : l'approbation passe, rien d'autre.
        $this->request('PUT', '/api/users/'.$user->getId().'/access', ['permissions' => ['hr' => ['approve_leaves']]]);
        $this->assertStatus(200);
        $hr = array_column($this->json()['modules'], null, 'code')['hr'];
        $approve = array_column($hr['permissions'], null, 'name')['approve_leaves'];
        self::assertTrue($approve['granted']);
        self::assertFalse($approve['byLevel']);
        self::assertSame('ADMIN', $approve['level']);
        self::assertTrue(array_column($hr['permissions'], null, 'name')['view_leaves']['byLevel'], 'La consultation vient du niveau');

        $this->requestAs($token, 'POST', "/api/hr/leaves/{$leave}/approve");
        self::assertSame(200, $this->status(), 'Approbation accordée nommément');
        $this->requestAs($token, 'POST', '/api/hr/jobs/create', ['title' => 'Poste '.$uid]);
        self::assertSame(403, $this->status(), 'Le plancher assoupli laisse chaque action vérifier son droit');

        // Un rôle du module porte ses permissions.
        $module = $this->em->getRepository(\App\Entity\Module::class)->findOneBy(['code' => 'hr']);
        $role = (new \App\Entity\Role('ROLE_TEST_FRAIS_'.strtoupper($uid)))->setModule($module);
        $permission = $this->em->getRepository(\App\Entity\Permission::class)->findOneBy(['name' => 'approve_expenses']) ?? (new \App\Entity\Permission('approve_expenses'))->setModule($module);
        $this->em->persist($permission);
        $role->addPermission($permission);
        $this->em->persist($role);
        $this->em->flush();
        $this->request('PUT', '/api/users/'.$user->getId().'/access', ['roles' => ['hr' => [$role->getName()]]]);
        $this->assertStatus(200);
        $this->em->clear();
        $fresh = $this->em->getRepository(User::class)->find($user->getId());
        self::assertTrue($fresh->hasPermission('approve_expenses', 'hr'), 'Par le rôle');
        self::assertTrue($fresh->hasPermission('approve_leaves', 'hr'), 'Permission nommée conservée');
        self::assertFalse($fresh->hasPermission('delete_leaves', 'hr'));

        // Garde-fous.
        $this->request('PUT', '/api/users/'.$user->getId().'/access', ['permissions' => ['crm' => ['delete_quotes']]]);
        self::assertSame(400, $this->status(), 'Pas de droit fin sans lecture du module');
        $this->request('PUT', '/api/users/'.$user->getId().'/access', ['permissions' => ['hr' => ['launch_rockets']]]);
        self::assertSame(403, $this->status(), 'Permission hors catalogue');

        $manager = $this->account();
        $this->request('PUT', '/api/users/'.$manager->getId().'/access', ['modules' => ['admin' => 'ADMIN', 'hr' => 'WRITE']]);
        $this->assertStatus(200);
        $target = $this->account();
        $this->request('PUT', '/api/users/'.$target->getId().'/access', ['modules' => ['hr' => 'READ']]);
        $this->requestAs($this->tokenFor($manager), 'PUT', '/api/users/'.$target->getId().'/access', ['permissions' => ['hr' => ['approve_leaves']]]);
        self::assertSame(403, $this->status(), 'On n\'accorde pas une permission qu\'on n\'a pas');
        $this->requestAs($this->tokenFor($manager), 'PUT', '/api/users/'.$target->getId().'/access', ['permissions' => ['hr' => ['create_jobs']]]);
        self::assertSame(200, $this->status(), 'Une permission que l\'on a soi-même');
    }

    public function testLesEcrituresDuCrmControlentLeurDroit(): void
    {
        $user = $this->account();
        $token = $this->tokenFor($user);
        $this->request('PUT', '/api/users/'.$user->getId().'/access', ['modules' => ['crm' => 'READ'], 'permissions' => ['crm' => ['update_quotes']]]);
        $this->assertStatus(200);
        $this->requestAs($token, 'POST', '/api/crm/opportunities/create', ['title' => 'Test']);
        self::assertSame(403, $this->status(), 'Créer une opportunité demande create_opportunities');
    }
}
