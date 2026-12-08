<?php

declare(strict_types=1);

namespace App\Tests\Functional\Crm;

use App\Entity\Company;
use App\Entity\Module;
use App\Entity\User;
use App\Entity\UserModuleAccess;
use App\Shared\Enum\UserType;
use App\Tests\Functional\ApiTestCase;

/**
 * Cloisonnement des données entre sociétés d'une même instance.
 *
 * L'instance est multi-société par conception : plusieurs sociétés partagent la
 * base et se distinguent par company_id. Toute la suite s'exécutait pourtant
 * sous le compte administrateur, qui contourne délibérément ces contrôles —
 * rien ne vérifiait donc qu'un utilisateur restreint reste dans la sienne.
 *
 * L'utilisateur de test possède tous les droits du module CRM sur sa propre
 * société. C'est le point important : un refus ne peut pas s'expliquer par une
 * permission manquante, seulement par la société. Sans cette précaution, le test
 * passerait pour la mauvaise raison.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class CompanyIsolationTest extends ApiTestCase
{
    use CrmResourceCases;

    private User $outsider;
    private string $outsiderToken;
    private string $foreignCustomerId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->foreignCustomerId = $this->createRecord('/api/customers', [
            'name' => 'Client de la société A '.bin2hex(random_bytes(4)),
            'type' => 'company',
            'email' => sprintf('societe-a-%s@tests.local', bin2hex(random_bytes(4))),
        ]);

        $this->outsider = $this->ensureOutsider();
        $this->outsiderToken = $this->tokenFor($this->outsider);
    }

    /**
     * Utilisateur d'une seconde société, doté de tous les droits CRM sur elle.
     */
    private function ensureOutsider(): User
    {
        $email = 'outsider.tests@example.com';
        $existing = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);

        if ($existing) {
            return $existing;
        }

        $otherCompany = $this->em->getRepository(Company::class)->findOneBy(['name' => 'Société B de test']);

        if (!$otherCompany) {
            $otherCompany = new Company();
            $otherCompany->setName('Société B de test');
            $this->em->persist($otherCompany);
        }

        $user = new User();
        $user
            ->setEmail($email)
            ->setUsername('outsider_tests')
            ->setFirstName('Outsider')
            ->setLastName('Tests')
            ->setUserType(UserType::USER)
            ->setPassword('irrelevant-les-tests-signent-un-jeton')
            ->setDefaultCompany($otherCompany);
        $user->addAuthorizedCompany($otherCompany);

        // Niveau ADMIN sur le module CRM : l'utilisateur a donc toutes les
        // permissions du module, et seul le cloisonnement peut lui refuser
        // quelque chose.
        $crm = $this->em->getRepository(Module::class)->findOneBy(['code' => 'crm']);
        $access = new UserModuleAccess();
        $access->setModule($crm)->setAccessLevel('ADMIN')->setUser($user);
        $user->addModule($access);

        $this->em->persist($access);
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    public function testUnUtilisateurNeVoitPasLesEnregistrementsDuneAutreSociete(): void
    {
        $this->requestAs($this->outsiderToken, 'GET', '/api/customers');
        $this->assertStatus(200, 'Listing des clients par un utilisateur restreint');

        $body = $this->json();
        $rows = $body['data'] ?? $body;
        self::assertIsArray($rows);

        $ids = array_map(static fn (array $row): string => (string) ($row['id'] ?? ''), $rows);

        self::assertNotContains(
            $this->foreignCustomerId,
            $ids,
            'Un utilisateur d\'une autre société ne doit pas voir ce client dans sa liste.'
        );
    }

    public function testUnUtilisateurNePeutPasLireUnEnregistrementDuneAutreSociete(): void
    {
        $this->requestAs($this->outsiderToken, 'GET', '/api/customers/'.$this->foreignCustomerId);

        self::assertContains(
            $this->status(),
            [403, 404],
            sprintf(
                'Lire un client d\'une autre société doit être refusé (obtenu %d). '
                .'Un 200 signifierait que l\'identifiant seul suffit à franchir le cloisonnement.',
                $this->status()
            )
        );
    }

    public function testUnUtilisateurNePeutPasModifierNiSupprimerUnEnregistrementDuneAutreSociete(): void
    {
        foreach ([['PATCH', ['name' => 'Renommé par un tiers']], ['DELETE', null]] as [$method, $payload]) {
            $this->requestAs($this->outsiderToken, $method, '/api/customers/'.$this->foreignCustomerId, $payload);

            self::assertContains(
                $this->status(),
                [403, 404],
                sprintf('%s sur un client d\'une autre société doit être refusé (obtenu %d).', $method, $this->status())
            );
        }

        // L'enregistrement doit être intact : un refus qui laisse passer l'effet
        // de bord ne protège rien.
        $this->request('GET', '/api/customers/'.$this->foreignCustomerId);
        $this->assertStatus(200, 'Le client visé doit toujours exister');
        self::assertStringStartsWith(
            'Client de la société A',
            (string) ($this->json()['name'] ?? ''),
            'Le nom ne doit pas avoir été modifié par un utilisateur d\'une autre société.'
        );
    }

    /**
     * La société se résout depuis le corps, un en-tête ou l'URL : ces trois
     * chemins doivent être également gardés, sans quoi le paramètre le moins
     * surveillé devient le passage.
     */
    public function testDesignerUneAutreSocieteExplicitementEstRefuse(): void
    {
        $foreignCompanyId = (string) $this->company->getId();

        foreach ([
            sprintf('/api/customers?companyId=%s', $foreignCompanyId),
            sprintf('/api/customers?company_id=%s', $foreignCompanyId),
        ] as $uri) {
            $this->requestAs($this->outsiderToken, 'GET', $uri);

            self::assertContains(
                $this->status(),
                [403, 404],
                sprintf('Cibler une autre société par l\'URL (%s) doit être refusé (obtenu %d).', $uri, $this->status())
            );
        }

        $this->client->request('GET', '/api/customers', server: [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->outsiderToken,
            'HTTP_X_COMPANY_ID' => $foreignCompanyId,
        ]);

        self::assertContains(
            $this->status(),
            [403, 404],
            sprintf('Cibler une autre société par en-tête doit être refusé (obtenu %d).', $this->status())
        );
    }

    /**
     * Le cloisonnement doit tenir sur *chaque* ressource, pas seulement en
     * théorie.
     *
     * Les contrôles vivent dans AbstractController et sont donc partagés — mais
     * rien n'oblige un contrôleur à s'en servir. Les devis l'ont montré : leur
     * service n'appelait jamais setCompany, et chaque devis créé par l'API
     * devenait orphelin. Ce balayage vérifie la serrure porte par porte plutôt
     * que de conclure du mécanisme à son emploi.
     */
    public function testChaqueRessourceRefuseUnEnregistrementDuneAutreSociete(): void
    {
        $swept = 0;

        foreach ($this->cases() as $label => [$endpoint, $payload]) {
            // L'administrateur crée dans la société A.
            $id = $this->createRecord($endpoint, $payload);

            $this->requestAs($this->outsiderToken, 'GET', sprintf('%s/%s', $endpoint, $id));
            self::assertContains(
                $this->status(),
                [403, 404],
                sprintf(
                    '%s : un utilisateur d\'une autre société a lu l\'enregistrement %s (HTTP %d). '
                    .'Ce contrôleur ne passe pas par le contrôle de société.',
                    $label,
                    $id,
                    $this->status()
                )
            );

            $this->requestAs($this->outsiderToken, 'DELETE', sprintf('%s/%s', $endpoint, $id));
            self::assertContains(
                $this->status(),
                [403, 404],
                sprintf('%s : suppression depuis une autre société acceptée (HTTP %d).', $label, $this->status())
            );

            ++$swept;
        }

        self::assertGreaterThanOrEqual(13, $swept, 'Toutes les ressources écrivables doivent être balayées.');
    }

    /**
     * On ne rattache pas à son propre enregistrement celui d'une autre société.
     *
     * Le cloisonnement d'un enregistrement ne suffit pas si les identifiants
     * qu'on lui passe ne le sont pas : un devis créé chez soi mais pointant vers
     * le client d'une autre société en exposerait le nom, l'adresse et l'email
     * sur sa propre fiche. La porte est fermée, mais la fenêtre reste ouverte.
     */
    public function testUnEnregistrementNePeutPasReferencerCeluiDuneAutreSociete(): void
    {
        $suffix = bin2hex(random_bytes(4));

        $foreignContactId = $this->createRecord('/api/contacts', [
            'customerId' => $this->foreignCustomerId,
            'firstName' => 'Contact',
            'lastName' => 'Société A '.$suffix,
            'email' => sprintf('contact-a-%s@tests.local', $suffix),
        ]);

        $this->requestAs($this->outsiderToken, 'POST', '/api/quotes/create', [
            'customerId' => $this->foreignCustomerId,
            'contactId' => $foreignContactId,
            'currency' => 'XOF',
        ]);

        self::assertGreaterThanOrEqual(
            400,
            $this->status(),
            sprintf(
                'Un devis a été créé en référençant le client d\'une autre société (HTTP %d). '
                .'Sa fiche exposerait le nom et les coordonnées de ce client.',
                $this->status()
            )
        );
    }

    /**
     * Ce que l'utilisateur crée reste chez lui.
     *
     * Le défaut symétrique du précédent : un enregistrement créé sans société,
     * ou rattaché à la mauvaise, devient invisible ou visible de trop de monde.
     * Les devis ont eu ce défaut — le service n'appelait jamais setCompany.
     */
    public function testUnEnregistrementCreeAppartientALaSocieteDeSonAuteur(): void
    {
        $suffix = bin2hex(random_bytes(4));

        $this->requestAs($this->outsiderToken, 'POST', '/api/customers/create', [
            'name' => 'Client de la société B '.$suffix,
            'type' => 'company',
            'email' => sprintf('societe-b-%s@tests.local', $suffix),
        ]);
        $this->assertStatus(201, 'Un utilisateur restreint doit pouvoir créer chez lui');

        $createdId = (string) ($this->json()['id'] ?? '');
        self::assertNotSame('', $createdId);

        // Il le relit.
        $this->requestAs($this->outsiderToken, 'GET', '/api/customers/'.$createdId);
        $this->assertStatus(200, 'L\'auteur doit relire son propre enregistrement');

        // Et il apparaît dans sa liste, pas ailleurs.
        $this->requestAs($this->outsiderToken, 'GET', '/api/customers');
        $this->assertStatus(200, 'Listing après création');
        $rows = $this->json()['data'] ?? $this->json();
        $ids = array_map(static fn (array $row): string => (string) ($row['id'] ?? ''), $rows);

        self::assertContains($createdId, $ids, 'L\'enregistrement créé doit apparaître dans la liste de son auteur.');
    }
}
