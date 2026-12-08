<?php

declare(strict_types=1);

namespace App\Tests\Functional\Documents;

use App\Entity\User;
use App\Shared\Enum\UserType;
use App\Tests\Functional\ApiTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * GED : dossiers (privé, doublon, boucle, suppression d'un dossier plein),
 * envoi de plusieurs fichiers, recherche et étiquettes, versions et
 * restauration, fiche liée, droits par niveau, lien de partage public
 * (expiration, révocation), fichiers jamais servis sans contrôle.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class DocumentsTest extends ApiTestCase
{
    private function user(string $name, array $modules): User
    {
        $uid = bin2hex(random_bytes(3));
        $user = (new User())->setEmail("{$name}.{$uid}@example.com")->setUsername("{$name}_{$uid}")
            ->setFirstName(ucfirst($name))->setLastName('Ged')->setUserType(UserType::USER)->setPassword('x')->setDefaultCompany($this->company);
        $user->addAuthorizedCompany($this->company);
        $this->em->persist($user);
        $this->em->flush();
        if ([] !== $modules) {
            $this->request('PUT', '/api/users/'.$user->getId().'/access', ['modules' => $modules]);
            $this->assertStatus(200);
        }

        return $user;
    }

    /** @return array<string, mixed> */
    private function as(?User $user, string $method, string $uri, ?array $payload = null, int $status = 200): array
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_ACCEPT_LANGUAGE' => 'fr', 'HTTP_AUTHORIZATION' => 'Bearer '.$this->tokenFor($user ?? $this->admin)];
        $this->client->request($method, $uri, server: $server, content: null === $payload ? null : json_encode($payload));
        $this->assertStatus($status, "{$method} {$uri}");

        return json_decode((string) $this->client->getResponse()->getContent(), true) ?? [];
    }

    private function file(string $name, string $content): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'ged');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    /** @param list<UploadedFile> $files @return array<string, mixed> */
    private function upload(?User $user, string $uri, array $fields, array $files, int $status = 201): array
    {
        $this->client->request('POST', $uri, $fields, $files, ['HTTP_AUTHORIZATION' => 'Bearer '.$this->tokenFor($user ?? $this->admin), 'HTTP_ACCEPT_LANGUAGE' => 'fr']);
        $this->assertStatus($status, "POST {$uri}");

        return json_decode((string) $this->client->getResponse()->getContent(), true) ?? [];
    }

    public function testDossiersFichiersVersionsEtPartage(): void
    {
        $uid = bin2hex(random_bytes(3));
        $writer = $this->user('awa', []);
        $reader = $this->user('paul', []);
        $outsider = $this->user('zoe', []);
        foreach ([[$writer, ['documents' => 'WRITE', 'crm' => 'READ']], [$reader, ['documents' => 'READ']], [$outsider, ['hr' => 'READ']]] as [$user, $modules]) {
            $this->request('PUT', '/api/users/'.$user->getId().'/access', ['modules' => $modules]);
            $this->assertStatus(200);
        }

        // Dossiers : création, doublon, sous-dossier, boucle, privé.
        $root = $this->as($writer, 'POST', '/api/documents/folders', ['name' => "Projets {$uid}"], 201);
        $this->as($writer, 'POST', '/api/documents/folders', ['name' => "projets {$uid}"], 409);
        $child = $this->as($writer, 'POST', '/api/documents/folders', ['name' => 'Chantier Plateau', 'parentId' => $root['id']], 201);
        $this->as($writer, 'PUT', "/api/documents/folders/{$root['id']}", ['parentId' => $child['id']], 422);
        $private = $this->as($writer, 'POST', '/api/documents/folders', ['name' => "Perso {$uid}", 'private' => true], 201);
        $readerFolders = array_column($this->as($reader, 'GET', '/api/documents/folders')['data'], 'name');
        self::assertContains("Projets {$uid}", $readerFolders);
        self::assertNotContains("Perso {$uid}", $readerFolders, 'Dossier privé invisible des autres');
        self::assertContains('Général', $readerFolders, 'Dossiers de départ de la société');
        $this->as($outsider, 'GET', '/api/documents/folders', null, 403);

        // Envoi de deux fichiers, avec étiquettes ; le lecteur ne peut pas envoyer.
        $pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $sent = $this->upload($writer, '/api/documents/files', ['folderId' => $child['id'], 'tags' => ['Contrat', 'Client']], ['files' => [$this->file("contrat-{$uid}.pdf", $pdf), $this->file('plan.png', $png)]]);
        self::assertCount(2, $sent['data']);
        [$contract, $plan] = $sent['data'];
        self::assertSame(["contrat-{$uid}", 'application/pdf', true, 1], [$contract['name'], $contract['mimeType'], $contract['previewable'], $contract['version']]);
        self::assertTrue($plan['image']);
        $this->upload($reader, '/api/documents/files', ['folderId' => $child['id']], ['files' => [$this->file('x.pdf', $pdf)]], 403);
        $this->upload($writer, '/api/documents/files', ['folderId' => $private['id']], [], 422);

        // Recherche, étiquettes, sous-dossiers.
        self::assertSame([$contract['id']], array_column($this->as($reader, 'GET', "/api/documents/files?q=contrat-{$uid}")['data'], 'id'));
        self::assertCount(2, $this->as($reader, 'GET', "/api/documents/files?folder={$root['id']}&deep=1")['data']);
        self::assertCount(0, $this->as($reader, 'GET', "/api/documents/files?folder={$root['id']}")['data']);
        self::assertContains($contract['id'], array_column($this->as($reader, 'GET', '/api/documents/files?tag=contrat')['data'], 'id'));
        self::assertContains('Contrat', $this->as($reader, 'GET', '/api/documents/folders')['tags']);

        // Aperçu du PDF en ligne, protégé ; refusé hors module.
        $this->client->request('GET', "/api/documents/files/{$contract['id']}/download", server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->tokenFor($reader)]);
        $this->assertStatus(200);
        self::assertSame('application/pdf', $this->client->getResponse()->headers->get('Content-Type'));
        self::assertStringStartsWith('inline', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
        self::assertSame("default-src 'none'; sandbox", $this->client->getResponse()->headers->get('Content-Security-Policy'));
        $this->client->request('GET', "/api/documents/files/{$contract['id']}/download", server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->tokenFor($outsider)]);
        $this->assertStatus(403);

        // Nouvelle version, puis restauration de la première (copie en version 3).
        $v2 = $this->upload($writer, "/api/documents/files/{$contract['id']}/versions", ['comment' => 'Signé par le client'], ['file' => $this->file('contrat-signe.pdf', $pdf."\n% signé")]);
        self::assertSame([2, 'contrat-signe.pdf', 'Signé par le client'], [$v2['version'], $v2['fileName'], $v2['versions'][0]['comment']]);
        $v3 = $this->as($writer, 'POST', "/api/documents/files/{$contract['id']}/versions/1/restore");
        self::assertSame([3, "contrat-{$uid}.pdf"], [$v3['version'], $v3['fileName']]);
        self::assertSame($v3['versions'][2]['sha256'], $v3['versions'][0]['sha256'], 'Même contenu que la version 1');
        $this->as($writer, 'POST', "/api/documents/files/{$contract['id']}/versions/9/restore", null, 422);

        // Renommer, étiqueter, lier à une fiche client, déplacer ; le lecteur ne modifie pas.
        $customer = $this->as(null, 'POST', '/api/customers/create', ['name' => "Client GED {$uid}", 'type' => 'company', 'email' => "ged.{$uid}@test.ci"], 201);
        $updated = $this->as($writer, 'PUT', "/api/documents/files/{$contract['id']}", ['name' => 'Contrat de maintenance', 'tags' => ['Contrat', ' contrat ', 'Signé'], 'record' => "crm:customers:{$customer['id']}", 'folderId' => $root['id']]);
        self::assertSame(['Contrat de maintenance', ['Contrat', 'Signé'], '/crm/customers/'.$customer['id'], $root['id']], [$updated['name'], $updated['tags'], $updated['record']['route'], $updated['folderId']]);
        self::assertSame([$contract['id']], array_column($this->as($reader, 'GET', "/api/documents/files?record=crm:customers:{$customer['id']}")['data'], 'id'));
        $this->as($reader, 'PUT', "/api/documents/files/{$contract['id']}", ['name' => 'Piraté'], 403);
        $this->as($writer, 'PUT', "/api/documents/files/{$contract['id']}", ['record' => 'crm:customers:01a1c8d7-0000-7000-8000-000000000000'], 422);

        // Partage public : lien montré une fois, téléchargement compté, révocation.
        $this->as($writer, 'POST', "/api/documents/files/{$contract['id']}/shares", ['expiresAt' => (new \DateTimeImmutable('+200 days'))->format('Y-m-d')], 422);
        $share = $this->as($writer, 'POST', "/api/documents/files/{$contract['id']}/shares", ['expiresAt' => (new \DateTimeImmutable('+7 days'))->format('Y-m-d'), 'note' => 'Pour le notaire'], 201);
        $path = (string) parse_url($share['url'], PHP_URL_PATH);
        self::assertMatchesRegularExpression('#^/system/documents/share/[A-Za-z0-9_-]{43}$#', $path);
        $this->client->request('GET', $path);
        $this->assertStatus(200);
        self::assertSame('noindex', $this->client->getResponse()->headers->get('X-Robots-Tag'));
        $listed = $this->as($writer, 'GET', "/api/documents/files/{$contract['id']}/shares")['data'][0];
        self::assertSame([1, true, 'Pour le notaire'], [$listed['downloads'], $listed['active'], $listed['note']]);
        self::assertArrayNotHasKey('url', $listed, 'Le lien complet n\'est jamais relu');
        $this->as($writer, 'POST', "/api/documents/shares/{$share['id']}/revoke", null, 204);
        $this->client->request('GET', $path);
        $this->assertStatus(404);
        $this->client->request('GET', '/system/documents/share/'.str_repeat('A', 43));
        $this->assertStatus(404);

        // Archivage (hors des listes) ; un dossier plein ne se supprime pas ; suppression réservée.
        $this->as($writer, 'PUT', "/api/documents/files/{$plan['id']}", ['archived' => true]);
        self::assertNotContains($plan['id'], array_column($this->as($writer, 'GET', "/api/documents/files?folder={$child['id']}")['data'], 'id'));
        self::assertContains($plan['id'], array_column($this->as($writer, 'GET', "/api/documents/files?folder={$child['id']}&archived=1")['data'], 'id'));
        $this->as(null, 'DELETE', "/api/documents/folders/{$child['id']}", null, 409);
        $this->as($writer, 'DELETE', "/api/documents/files/{$plan['id']}", null, 403);
        $this->as(null, 'DELETE', "/api/documents/files/{$plan['id']}", null, 204);
        $this->as(null, 'DELETE', "/api/documents/folders/{$child['id']}", null, 204);
        $this->as($reader, 'GET', "/api/documents/files/{$plan['id']}", null, 404);
    }
}
