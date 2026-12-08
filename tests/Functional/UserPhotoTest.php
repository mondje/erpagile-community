<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Shared\Enum\UserType;

/**
 * Photo de profil : choisie par la personne (/api/me/photo) ou par
 * l'administrateur, reprise de la fiche d'employé tant qu'aucune n'est
 * choisie, puis servie partout où la personne apparaît (Discussion, fil
 * d'activité, Maintenance…). Le logo de la société part en tête des e-mails.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class UserPhotoTest extends ApiTestCase
{
    /** PNG 1×1 valide. */
    private const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private function file(string $public): string
    {
        return static::getContainer()->getParameter('app.uploads_path').substr($public, strlen('/uploads'));
    }

    public function testLaPhotoDuCompteSuitLaPersonnePartout(): void
    {
        $this->requireModules('maintenance');

        $uid = bin2hex(random_bytes(3));
        // Société active de l'administrateur : c'est là que les requêtes s'appliquent.
        $company = $this->admin->getDefaultCompany() ?? $this->company;
        $awa = (new User())->setEmail("awa.{$uid}@example.com")->setUsername("awa_{$uid}")->setFirstName('Awa')->setLastName('Photo')
            ->setUserType(UserType::USER)->setPassword('x')->setDefaultCompany($company);
        $awa->addAuthorizedCompany($company);
        $this->em->persist($awa);
        $this->em->flush();
        $awaId = (string) $awa->getId();
        $token = $this->tokenFor($awa);

        // Sa propre photo : refus d'un faux PNG, puis enregistrement.
        $this->requestAs($token, 'PUT', '/api/me/photo', ['photo' => 'data:image/png;base64,'.base64_encode('<?php echo 1;')]);
        self::assertSame(400, $this->status());
        $this->requestAs($token, 'PUT', '/api/me/photo', ['photo' => '/uploads/private/discuss/x.png']);
        self::assertSame(400, $this->status(), 'Un chemin n\'est pas une photo');
        $this->requestAs($token, 'PUT', '/api/me/photo', ['photo' => self::PNG]);
        $this->assertStatus(200);
        $own = (string) $this->json()['photo'];
        self::assertMatchesRegularExpression('#^/uploads/users/[0-9a-f]{24}\.png$#', $own);
        self::assertFileExists($this->file($own));
        $this->requestAs($token, 'GET', '/api/me/permissions');
        self::assertSame($own, $this->json()['user']['photo']);

        // Servie dans la liste des utilisateurs et par la Discussion.
        $this->request('GET', '/api/users/'.$awaId);
        self::assertSame($own, $this->json()['photo']);
        $this->requestAs($token, 'GET', '/api/discuss/users?q=awa.'.$uid);
        $people = array_values(array_filter($this->json()['data'] ?? $this->json(), static fn (array $p) => ($p['id'] ?? null) === $awaId));
        self::assertSame($own, $people[0]['photo'] ?? null);

        // Le chemin ne s'écrit jamais directement par le formulaire.
        $this->request('PUT', '/api/users/'.$awaId, ['profilePicture' => '/uploads/private/x.png', 'firstName' => 'Awa']);
        $this->assertStatus(200);
        self::assertSame($own, $this->json()['photo']);

        // Une fiche d'employé reliée ne remplace pas une photo choisie.
        $employee = $this->createRecord('/api/hr/employees', ['firstName' => 'Awa', 'lastName' => 'Photo', 'email' => "awa.emp.{$uid}@example.com", 'hireDate' => date('Y-m-d'), 'userId' => $awaId, 'photo' => self::PNG]);
        $this->request('GET', '/api/users/'.$awaId);
        self::assertSame($own, $this->json()['photo']);

        // Photo retirée : celle de la fiche d'employé prend le relais.
        $this->requestAs($token, 'PUT', '/api/me/photo', ['photo' => null]);
        $this->assertStatus(200);
        self::assertFileDoesNotExist($this->file($own), 'Ancienne photo effacée');
        $this->request('PUT', '/api/hr/employees/'.$employee, ['photo' => self::PNG]);
        $this->assertStatus(200);
        $employeePhoto = (string) $this->json()['photo'];
        self::assertStringStartsWith('/uploads/employees/', $employeePhoto);
        $this->request('GET', '/api/users/'.$awaId);
        self::assertSame($employeePhoto, $this->json()['photo'], 'Photo de la fiche reportée sur le compte');

        // Nouvelle photo de la fiche : le compte suit, jamais vers un fichier effacé.
        $this->request('PUT', '/api/hr/employees/'.$employee, ['photo' => self::PNG]);
        $next = (string) $this->json()['photo'];
        self::assertNotSame($employeePhoto, $next);
        $this->request('GET', '/api/users/'.$awaId);
        self::assertSame($next, $this->json()['photo']);

        // Fiche reliée à un autre compte : Awa perd la photo de la fiche.
        $this->request('PUT', '/api/hr/employees/'.$employee, ['userId' => (string) $this->admin->getId()]);
        $this->assertStatus(200);
        $this->request('GET', '/api/users/'.$awaId);
        self::assertNull($this->json()['photo'] ?? null);

        // L'administrateur pose la photo d'un compte depuis le formulaire.
        $this->request('PUT', '/api/users/'.$awaId, ['photo' => self::PNG]);
        $this->assertStatus(200);
        $byAdmin = (string) $this->json()['photo'];
        self::assertStringStartsWith('/uploads/users/', $byAdmin);

        // Les modules servent la même photo (technicien de la maintenance).
        $equipment = $this->createRecord('/api/maintenance/equipment', ['code' => 'PH-'.$uid, 'name' => 'Climatiseur', 'technicianId' => $awaId]);
        $this->request('GET', '/api/maintenance/equipment/'.$equipment);
        self::assertSame($byAdmin, $this->json()['technician']['photo']);
    }

    public function testLeLogoDeLaSocietePartEnTeteDesEmails(): void
    {
        $uid = bin2hex(random_bytes(3));
        $company = (string) ($this->admin->getDefaultCompany() ?? $this->company)->getId();
        $this->request('PUT', '/api/companies/'.$company, ['logo' => self::PNG]);
        $this->assertStatus(200);
        try {
            $customer = $this->createRecord('/api/customers', ['name' => 'Client logo '.$uid, 'type' => 'company', 'email' => "logo-{$uid}@client.ci"]);
            $this->request('POST', '/api/accounting/invoices/create', ['type' => 'customer_invoice', 'customerId' => $customer, 'invoiceDate' => date('Y-m-d')]);
            $invoice = $this->json()['id'];
            $this->request('POST', "/api/accounting/invoices/{$invoice}/lines", ['description' => 'Prestation', 'quantity' => 1, 'unitPrice' => 50000, 'taxRate' => 18]);
            $this->request('POST', "/api/accounting/invoices/{$invoice}/post");
            $this->request('POST', "/api/accounting/invoices/{$invoice}/send");
            $this->assertStatus(200);

            $email = self::getMailerMessage();
            self::assertEmailHtmlBodyContains($email, 'cid:company-logo');
            $inline = array_filter($email->getAttachments(), static fn ($part) => 'inline' === $part->getDisposition());
            self::assertCount(1, $inline, 'Logo joint en image intégrée');
        } finally {
            $this->request('PUT', '/api/companies/'.$company, ['logo' => null]);
        }
    }
}
