<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Shared\Enum\UserType;

/**
 * Recherche globale : fiches de plusieurs modules, droits de lecture
 * respectés, société active seulement, deux caractères au moins.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class SearchTest extends ApiTestCase
{
    public function testRechercheDansLesModulesLisibles(): void
    {
        $this->requireModules('helpdesk');

        $uid = bin2hex(random_bytes(4));
        $customer = $this->createRecord('/api/customers', ['name' => "Zébulon {$uid} SARL", 'type' => 'company', 'email' => "zeb-{$uid}@client.ci"]);
        $this->request('POST', '/api/helpdesk/tickets/create', ['subject' => "Panne Zébulon {$uid}", 'customerId' => $customer]);
        $this->assertStatus(201);

        $this->request('GET', '/api/search?q='.rawurlencode("zébulon {$uid}"));
        $this->assertStatus(200);
        $groups = array_column($this->json()['groups'], null, 'code');
        self::assertSame('/crm/customers/'.$customer, $groups['crm.customers']['items'][0]['route']);
        self::assertSame('Customers', $groups['crm.customers']['label'], 'Libellé dans la langue de la requête');
        self::assertArrayHasKey('helpdesk.helpdesk_tickets', $groups);

        $this->request('GET', '/api/search?q=z');
        self::assertSame([], $this->json()['groups']);

        // Un utilisateur sans accès au CRM ne voit pas les clients.
        $em = static::getContainer()->get(\Doctrine\ORM\EntityManagerInterface::class);
        $company = $em->find(\App\Entity\Company::class, ($this->admin->getDefaultCompany() ?? $this->company)->getId());
        $user = (new User())->setEmail("cherche.{$uid}@example.com")->setUsername("cherche_{$uid}")->setFirstName('Cherche')->setLastName('Test')
            ->setUserType(UserType::USER)->setPassword('x')->setDefaultCompany($company);
        $user->addAuthorizedCompany($company);
        $em->persist($user);
        $em->flush();
        $this->request('PUT', '/api/users/'.$user->getId().'/access', ['modules' => ['helpdesk' => 'READ']]);
        $this->requestAs($this->tokenFor($user), 'GET', '/api/search?q='.rawurlencode("zébulon {$uid}"));
        $codes = array_column($this->json()['groups'], 'code');
        self::assertNotContains('crm.customers', $codes);
        self::assertContains('helpdesk.helpdesk_tickets', $codes);
    }
}
