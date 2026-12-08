<?php

declare(strict_types=1);

namespace App\Tests\Functional\Discuss;

use App\Entity\User;
use App\Shared\Enum\UserType;
use App\Tests\Functional\ApiTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Discussion 1.1.0 : « en train d'écrire », lu par, présence et Ne pas
 * déranger, fils de réponses, épinglés, favoris, transfert vers une
 * conversation et vers une fiche, sondages, document de la GED partagé,
 * dernier non-lu pour les notifications.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class DiscussExtrasTest extends ApiTestCase
{
    private string $uid;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uid = bin2hex(random_bytes(3));
    }

    private function colleague(string $first): User
    {
        $user = (new User())->setEmail($first.'.'.$this->uid.'@discuss.test')->setUsername($first.'_'.$this->uid)
            ->setFirstName(ucfirst($first))->setLastName('Test'.$this->uid)->setUserType(UserType::USER)->setPassword('x')->setDefaultCompany($this->company);
        $user->addAuthorizedCompany($this->company);
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    /** @param array<string, mixed>|null $payload */
    private function as(?User $user, string $method, string $uri, ?array $payload = null, int $expected = 200): array
    {
        null === $user ? $this->request($method, $uri, $payload) : $this->requestAs($this->tokenFor($user), $method, $uri, $payload);
        $this->assertStatus($expected, "{$method} {$uri}");

        return $this->json() ?? [];
    }

    public function testFrappeLecturePresenceFilsEpinglesFavoris(): void
    {
        $awa = $this->colleague('awa');
        $paul = $this->colleague('paul');
        $zoe = $this->colleague('zoe');
        $dm = $this->as($awa, 'POST', '/api/discuss/direct', ['userIds' => [(string) $paul->getId()]], 201)['id'];

        // En train d'écrire : Paul voit Awa, Awa ne se voit pas ; l'envoi efface le signal.
        $this->as($awa, 'POST', "/api/discuss/channels/{$dm}/typing", null, 204);
        self::assertSame(['Awa Test'.$this->uid], array_column($this->as($paul, 'GET', "/api/discuss/channels/{$dm}/messages")['typing'], 'name'));
        self::assertSame([], $this->as($awa, 'GET', "/api/discuss/channels/{$dm}/messages")['typing']);
        $this->as($zoe, 'POST', "/api/discuss/channels/{$dm}/typing", null, 403);
        $hello = $this->as($awa, 'POST', "/api/discuss/channels/{$dm}/messages", ['body' => 'Bonjour Paul, le devis est prêt ?'], 201);
        self::assertSame([], $this->as($paul, 'GET', "/api/discuss/channels/{$dm}/messages")['typing']);

        // Lu par : Paul ouvre et marque lu.
        $this->as($paul, 'POST', "/api/discuss/channels/{$dm}/read", null, 204);
        $reads = $this->as($awa, 'GET', "/api/discuss/channels/{$dm}/messages")['reads'];
        self::assertSame($hello['id'], $reads[0]['lastReadMessageId']);

        // Présence : les deux viennent de lire, Zoé n'est jamais venue ; Ne pas déranger.
        $states = $this->as($awa, 'GET', '/api/discuss/presence?users='.$awa->getId().','.$paul->getId().','.$zoe->getId());
        self::assertSame('online', $states[(string) $paul->getId()]['state']);
        self::assertSame('offline', $states[(string) $zoe->getId()]['state']);
        $this->as($paul, 'PUT', '/api/discuss/presence/dnd', ['minutes' => 0], 422);
        self::assertNotNull($this->as($paul, 'PUT', '/api/discuss/presence/dnd', ['minutes' => 60])['dndUntil']);
        self::assertTrue($this->as($awa, 'GET', '/api/discuss/presence?users='.$paul->getId())[(string) $paul->getId()]['dnd']);
        self::assertNotNull($this->as($paul, 'GET', '/api/discuss/unread')['dndUntil']);
        self::assertNull($this->as($paul, 'PUT', '/api/discuss/presence/dnd', [])['dndUntil']);

        // Dernier non-lu pour la notification.
        $this->as($awa, 'POST', "/api/discuss/channels/{$dm}/messages", ['body' => 'Il me le faut avant midi.'], 201);
        $latest = $this->as($paul, 'GET', '/api/discuss/unread')['latest'];
        self::assertSame(['Awa Test'.$this->uid, 'Il me le faut avant midi.', true], [$latest['author'], $latest['body'], $latest['direct']]);

        // Fil de réponses.
        $this->as($paul, 'POST', "/api/discuss/channels/{$dm}/messages", ['body' => 'Oui, je l\'envoie.', 'parentId' => $hello['id']], 201);
        $this->as($awa, 'POST', "/api/discuss/channels/{$dm}/messages", ['body' => 'Merci !', 'parentId' => $hello['id']], 201);
        $thread = $this->as($awa, 'GET', "/api/discuss/messages/{$hello['id']}/thread");
        self::assertSame(2, $thread['root']['replyCount']);
        self::assertSame(['Oui, je l\'envoie.', 'Merci !'], array_column($thread['replies'], 'body'));
        $this->as($zoe, 'GET', "/api/discuss/messages/{$hello['id']}/thread", null, 403);

        // Épinglé (pour tous) et favori (pour moi).
        $pinned = $this->as($paul, 'POST', "/api/discuss/messages/{$hello['id']}/pin", ['pinned' => true]);
        self::assertTrue($pinned['pinned']);
        self::assertSame('Paul Test'.$this->uid, $pinned['pinnedBy']);
        self::assertSame([$hello['id']], array_column($this->as($awa, 'GET', "/api/discuss/channels/{$dm}/pins"), 'id'));
        self::assertFalse($this->as($awa, 'POST', "/api/discuss/messages/{$hello['id']}/pin", ['pinned' => false])['pinned']);
        self::assertSame([], $this->as($awa, 'GET', "/api/discuss/channels/{$dm}/pins"));

        self::assertTrue($this->as($awa, 'POST', "/api/discuss/messages/{$hello['id']}/star", ['starred' => true])['starred']);
        $starred = $this->as($awa, 'GET', '/api/discuss/starred');
        self::assertSame($hello['id'], $starred[0]['id']);
        self::assertSame($dm, $starred[0]['channel']['id']);
        self::assertSame([], $this->as($paul, 'GET', '/api/discuss/starred'), 'Les favoris sont personnels');
        $page = $this->as($awa, 'GET', "/api/discuss/channels/{$dm}/messages")['data'];
        $mine = array_values(array_filter($page, static fn ($m) => $m['id'] === $hello['id']))[0];
        self::assertTrue($mine['starred']);
        self::assertSame(2, $mine['replyCount']);
        $this->as($zoe, 'POST', "/api/discuss/messages/{$hello['id']}/star", ['starred' => true], 403);
    }

    public function testTransfertSondagesEtDocuments(): void
    {
        $this->requireModules('helpdesk');

        $awa = $this->colleague('awa');
        $paul = $this->colleague('paul');
        $sales = $this->as(null, 'POST', '/api/discuss/channels', ['name' => 'ventes-'.$this->uid, 'kind' => 'private', 'memberIds' => [(string) $awa->getId(), (string) $paul->getId()]], 201)['id'];
        $team = $this->as(null, 'POST', '/api/discuss/channels', ['name' => 'equipe-'.$this->uid, 'kind' => 'private', 'memberIds' => [(string) $awa->getId()]], 201)['id'];

        // Transfert vers une conversation, avec sa pièce jointe.
        $this->client->request('POST', "/api/discuss/channels/{$sales}/messages", ['body' => 'Liste des prix 2027'], ['files' => [new UploadedFile($this->tmp('prix 2027.txt', "Riz;6500\n"), 'prix 2027.txt', 'text/plain', null, true)]], ['HTTP_AUTHORIZATION' => 'Bearer '.$this->tokenFor($awa)]);
        $this->assertStatus(201);
        $source = $this->json();
        $this->as($paul, 'POST', "/api/discuss/messages/{$source['id']}/forward", ['channelId' => $team], 403);
        $forwarded = $this->as($awa, 'POST', "/api/discuss/messages/{$source['id']}/forward", ['channelId' => $team, 'comment' => 'Pour info'], 201);
        self::assertSame('Awa Test'.$this->uid.' · ventes-'.$this->uid, $forwarded['message']['forwardedFrom']);
        self::assertSame('Liste des prix 2027', $forwarded['message']['body']);
        self::assertCount(1, $forwarded['message']['attachments']);
        self::assertNotSame($source['attachments'][0]['id'], $forwarded['message']['attachments'][0]['id']);
        $teamBodies = array_column($this->as($awa, 'GET', "/api/discuss/channels/{$team}/messages")['data'], 'body');
        self::assertContains('Pour info', $teamBodies);

        // Transfert vers le fil d'activité d'une fiche (ticket SAV).
        $ticket = $this->as(null, 'POST', '/api/helpdesk/tickets/create', ['subject' => 'Écran à remplacer '.$this->uid, 'contactName' => 'Client'], 201);
        $result = $this->as(null, 'POST', "/api/discuss/messages/{$source['id']}/forward", ['record' => 'helpdesk:tickets:'.$ticket['id']], 201);
        self::assertSame('helpdesk:tickets', $result['record']['key']);
        $timeline = $this->as(null, 'GET', '/api/chatter/records/helpdesk/tickets/'.$ticket['id'])['timeline'];
        $notes = array_values(array_filter($timeline, static fn ($e) => 'message' === $e['type']));
        self::assertStringStartsWith('↪ ', $notes[0]['body']);
        self::assertStringContainsString('Liste des prix 2027', $notes[0]['body']);
        self::assertCount(1, $notes[0]['attachments']);
        $this->as($awa, 'POST', "/api/discuss/messages/{$source['id']}/forward", ['record' => 'helpdesk:tickets:'.$ticket['id']], 422);

        // Sondage : un choix, puis changement d'avis, multiple refusé, clôture.
        $this->as($awa, 'POST', "/api/discuss/channels/{$sales}/polls", ['question' => 'Réunion mardi ou jeudi ?', 'options' => ['Mardi']], 422);
        $poll = $this->as($awa, 'POST', "/api/discuss/channels/{$sales}/polls", ['question' => 'Réunion mardi ou jeudi ?', 'options' => ['Mardi', 'Jeudi', ' mardi ']], 201)['poll'];
        self::assertSame(['Mardi', 'Jeudi'], array_column($poll['options'], 'label'));
        $this->as($paul, 'POST', "/api/discuss/polls/{$poll['id']}/vote", ['options' => [0, 1]], 422);
        $this->as($paul, 'POST', "/api/discuss/polls/{$poll['id']}/vote", ['options' => [5]], 422);
        $this->as($paul, 'POST', "/api/discuss/polls/{$poll['id']}/vote", ['options' => [0]]);
        $after = $this->as($paul, 'POST', "/api/discuss/polls/{$poll['id']}/vote", ['options' => [1]])['poll'];
        self::assertSame([0, 1], array_column($after['options'], 'count'));
        self::assertTrue($after['options'][1]['mine']);
        $after = $this->as($awa, 'POST', "/api/discuss/polls/{$poll['id']}/vote", ['options' => [1]])['poll'];
        self::assertSame(2, $after['voters']);
        $this->as($paul, 'POST', "/api/discuss/polls/{$poll['id']}/close", null, 403);
        self::assertTrue($this->as($awa, 'POST', "/api/discuss/polls/{$poll['id']}/close")['poll']['closed']);
        $this->as($paul, 'POST', "/api/discuss/polls/{$poll['id']}/vote", ['options' => [0]], 422);

        // Document de la GED partagé : copié en pièce jointe ; inconnu refusé.
        $folders = $this->as(null, 'GET', '/api/documents/folders');
        $folder = ($folders['data'] ?? $folders['folders'] ?? $folders)[0]['id'];
        $this->client->request('POST', '/api/documents/files', ['folderId' => $folder], ['files' => [new UploadedFile($this->tmp('contrat.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF"), 'contrat.pdf', 'application/pdf', null, true)]], ['HTTP_AUTHORIZATION' => 'Bearer '.$this->tokenFor($this->admin)]);
        $this->assertStatus(201);
        $document = $this->json()['data'][0];
        $shared = $this->as(null, 'POST', "/api/discuss/channels/{$sales}/messages", ['body' => 'Le contrat signé', 'documentIds' => [$document['id']]], 201);
        self::assertSame('contrat.pdf', $shared['attachments'][0]['name']);
        $this->as(null, 'POST', "/api/discuss/channels/{$sales}/messages", ['documentIds' => ['01a0f957-b2b7-7b11-821b-62d85f9e2a5b']], 422);
        $this->as($awa, 'POST', "/api/discuss/channels/{$sales}/messages", ['documentIds' => [$document['id']]], 422);
    }

    private function tmp(string $name, string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'dscx');
        file_put_contents($path, $content);

        return $path;
    }
}
