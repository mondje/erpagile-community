<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Shared\Enum\UserType;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Fil d'activité d'une fiche : historique des modifications (champs nommés
 * comme à l'écran), notes avec mentions et pièces jointes, activités
 * planifiées, « Mes activités », avertissement par la Discussion, droits.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class ChatterTest extends ApiTestCase
{
    private function user(string $name, array $modules): User
    {
        $uid = bin2hex(random_bytes(3));
        $user = (new User())->setEmail("{$name}.{$uid}@example.com")->setUsername("{$name}_{$uid}")
            ->setFirstName(ucfirst($name))->setLastName('Test')->setUserType(UserType::USER)->setPassword('x')->setDefaultCompany($this->company);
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

    /**
     * Liste des personnes à qui confier une activité : soi-même toujours en tête
     * (même un administrateur non rattaché à la société affichée), homonymes
     * distingués par leur email.
     */
    public function testSoiMemeEnTeteEtHomonymesDistingues(): void
    {
        $first = $this->user('homonyme', ['crm' => 'READ']);
        $second = $this->user('homonyme', ['crm' => 'READ']);

        $admin = $this->em->getRepository(User::class)->find($this->admin->getId());
        $company = $this->em->getRepository(\App\Entity\Company::class)->find($this->company->getId());
        $admin->removeAuthorizedCompany($company);
        $this->em->flush();
        try {
            $people = $this->as(null, 'GET', '/api/chatter/users?module=crm');
            self::assertTrue($people[0]['me'] ?? false, 'Soi-même en tête');
            self::assertSame((string) $this->admin->getId(), $people[0]['id']);
            self::assertCount(1, array_filter($people, static fn (array $p): bool => $p['me']));

            $namesakes = array_values(array_filter($this->as(null, 'GET', '/api/chatter/users?module=crm&q=homonyme'), static fn (array $p): bool => \in_array($p['id'], [(string) $first->getId(), (string) $second->getId()], true)));
            self::assertCount(2, $namesakes);
            self::assertSame($first->getEmail(), array_column($namesakes, 'detail', 'id')[(string) $first->getId()]);
            self::assertArrayNotHasKey('detail', $people[0]);

            // L'activité confiée à soi-même compte dans « Mes activités ».
            $uid = bin2hex(random_bytes(3));
            $customer = $this->as(null, 'POST', '/api/customers/create', ['name' => "Client soi {$uid}", 'type' => 'company', 'email' => "soi.{$uid}@test.ci"], 201);
            $before = $this->as(null, 'GET', '/api/chatter/activities')['counts']['today'];
            $this->as(null, 'POST', "/api/chatter/records/crm/customers/{$customer['id']}/activities", ['kind' => 'call', 'dueDate' => (new \DateTimeImmutable('today'))->format('Y-m-d'), 'assignedToId' => $people[0]['id']], 201);
            self::assertSame($before + 1, $this->as(null, 'GET', '/api/chatter/activities')['counts']['today']);
        } finally {
            $admin = $this->em->getRepository(User::class)->find($this->admin->getId());
            $admin->addAuthorizedCompany($this->em->getRepository(\App\Entity\Company::class)->find($this->company->getId()));
            $this->em->flush();
        }
    }

    public function testFilDActiviteDUneFiche(): void
    {
        $uid = bin2hex(random_bytes(3));
        $awa = $this->user('awa', ['crm' => 'READ']);
        $outsider = $this->user('paul', ['hr' => 'READ']);

        $customer = $this->as(null, 'POST', '/api/customers/create', ['name' => "Client fil {$uid}", 'type' => 'company', 'email' => "fil.{$uid}@test.ci"], 201);
        $this->as(null, 'PUT', '/api/customers/'.$customer['id'], ['phone' => '07'.random_int(10000000, 99999999), 'type' => 'individual']);
        $base = "/api/chatter/records/crm/customers/{$customer['id']}";

        $feed = $this->as(null, 'GET', $base);
        self::assertSame("Client fil {$uid}", $feed['record']['label']);
        self::assertSame('/crm/customers/'.$customer['id'], $feed['record']['route']);
        $types = array_column($feed['timeline'], 'type');
        self::assertContains('created', $types);
        $changed = array_values(array_filter($feed['timeline'], static fn (array $i) => 'changed' === $i['type']))[0];
        $byField = array_column($changed['changes'], null, 'field');
        self::assertSame('Téléphone', $byField['phone']['label'], 'Champ nommé comme dans le formulaire');
        self::assertSame(['Entreprise', 'Particulier'], [$byField['type']['before'], $byField['type']['after']], 'Choix traduits');
        self::assertArrayNotHasKey('updatedAt', $byField);

        // Note avec mention : Awa (qui voit la fiche) est avertie par la Discussion.
        $note = $this->as(null, 'POST', "{$base}/messages", ['body' => '@Awa Test peux-tu rappeler ce client ?', 'mentions' => [(string) $awa->getId(), (string) $outsider->getId()]], 201);
        self::assertSame([(string) $awa->getId()], $note['mentions'], 'Seules les personnes qui lisent le module sont mentionnées');
        $mine = $this->as($awa, 'GET', $base);
        $message = array_values(array_filter($mine['timeline'], static fn (array $i) => 'message' === $i['type']))[0];
        self::assertTrue($message['mentionsMe']);
        self::assertFalse($message['mine']);
        $this->as($awa, 'PUT', '/api/chatter/messages/'.$note['id'], ['body' => 'piraté'], 403);
        $unread = $this->as($awa, 'GET', '/api/discuss/unread');
        self::assertGreaterThan(0, $unread['mentions'] ?? $unread['total'] ?? 0, 'Message direct de la Discussion');

        // Pièce jointe : lisible par qui voit la fiche, pas par les autres.
        $path = tempnam(sys_get_temp_dir(), 'ch');
        file_put_contents($path, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
        $this->client->request('POST', "{$base}/messages", ['body' => 'Contrat signé'], ['files' => [new UploadedFile($path, 'contrat.pdf', 'application/pdf', null, true)]], ['HTTP_AUTHORIZATION' => 'Bearer '.$this->tokenFor($this->admin)]);
        $this->assertStatus(201);
        $attachment = json_decode((string) $this->client->getResponse()->getContent(), true)['attachments'][0];
        self::assertSame('contrat.pdf', $attachment['name']);
        $this->client->request('GET', $attachment['url'], server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->tokenFor($awa)]);
        $this->assertStatus(200);
        self::assertSame("default-src 'none'; sandbox", $this->client->getResponse()->headers->get('Content-Security-Policy'));
        $this->client->request('GET', $attachment['url'], server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->tokenFor($outsider)]);
        $this->assertStatus(404);
        $this->as($outsider, 'GET', $base, null, 404);
        $this->as(null, 'POST', "{$base}/messages", ['body' => '  '], 422);

        // Activité attribuée à Awa, pour aujourd'hui ; elle la fait avec un compte rendu.
        $today = (new \DateTimeImmutable('today'))->format('Y-m-d');
        $activity = $this->as(null, 'POST', "{$base}/activities", ['kind' => 'call', 'summary' => 'Rappeler pour le devis', 'dueDate' => $today, 'assignedToId' => (string) $awa->getId()], 201);
        self::assertSame(['call', 'today', 'Awa Test'], [$activity['kind'], $activity['state'], $activity['assignedTo']['name']]);
        $this->as(null, 'POST', "{$base}/activities", ['kind' => 'meeting', 'dueDate' => 'demain'], 422);
        $this->as(null, 'POST', "{$base}/activities", ['kind' => 'meeting', 'assignedToId' => (string) $outsider->getId(), 'dueDate' => $today], 422);
        $this->as(null, 'POST', "{$base}/activities", ['kind' => 'meeting', 'dueDate' => $today], 201);

        $list = $this->as($awa, 'GET', '/api/chatter/activities');
        self::assertSame(1, $list['counts']['today']);
        self::assertSame("Client fil {$uid}", $list['data'][0]['record']['label']);
        self::assertSame('/crm/customers/'.$customer['id'], $list['data'][0]['record']['route']);

        $done = $this->as($awa, 'POST', "/api/chatter/activities/{$activity['id']}/done", ['feedback' => 'Devis accepté par téléphone']);
        self::assertSame('done', $done['state']);
        $this->as($awa, 'POST', "/api/chatter/activities/{$activity['id']}/done", [], 422);
        $feed = $this->as(null, 'GET', $base);
        $logged = array_values(array_filter($feed['timeline'], static fn (array $i) => 'activity' === $i['type']))[0];
        self::assertSame('Devis accepté par téléphone', $logged['feedback']);
        self::assertCount(1, $feed['activities'], 'Reste la réunion');
        self::assertSame(0, $this->as($awa, 'GET', '/api/chatter/activities')['counts']['today']);

        // L'auteur supprime sa note ; fiche inconnue.
        $this->as(null, 'DELETE', '/api/chatter/messages/'.$note['id'], null, 204);
        $this->as(null, 'GET', '/api/chatter/records/crm/customers/01a1c8d7-0000-7000-8000-000000000000', null, 404);
        $this->as(null, 'GET', '/api/chatter/records/crm/inconnu/'.$customer['id'], null, 404);
    }
}
