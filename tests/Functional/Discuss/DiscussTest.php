<?php

declare(strict_types=1);

namespace App\Tests\Functional\Discuss;

use App\Entity\User;
use App\Shared\Enum\UserType;
use App\Tests\Functional\ApiTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Discussion de bout en bout : accès de tout utilisateur actif sans droit sur
 * le module, canaux public et privé (nom unique, visibilité, adhésion,
 * invitation, départ et transmission), messages directs uniques, messages
 * (mentions limitées aux membres, réponse, modification et suppression par
 * l'auteur, modération), pièces jointes et note vocale (stockage privé,
 * lecture réservée, type contrôlé), réactions, suivi par repère, non-lus,
 * sourdine, recherche.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class DiscussTest extends ApiTestCase
{
    private string $uid;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uid = bin2hex(random_bytes(3));
    }

    private function colleague(string $first): User
    {
        $user = (new User())
            ->setEmail($first.'.'.$this->uid.'@discuss.test')
            ->setUsername($first.'_'.$this->uid)
            ->setFirstName(ucfirst($first))
            ->setLastName('Test'.$this->uid)
            ->setUserType(UserType::USER)
            ->setPassword('irrelevant')
            ->setDefaultCompany($this->company);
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

    private function upload(User $user, string $channel, array $fields, array $files): array
    {
        $this->client->request('POST', "/api/discuss/channels/{$channel}/messages", $fields, $files, ['HTTP_AUTHORIZATION' => 'Bearer '.$this->tokenFor($user)]);

        return ['status' => $this->client->getResponse()->getStatusCode(), 'body' => json_decode((string) $this->client->getResponse()->getContent(), true)];
    }

    private static function file(string $name, string $content, string $mime): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'dsc');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, $mime, null, true);
    }

    public function testCanauxMessagesFichiersEtNonLus(): void
    {
        // Sans aucun droit sur le module : la discussion reste ouverte.
        $awa = $this->colleague('awa');
        $paul = $this->colleague('paul');
        $ines = $this->colleague('ines');
        $zoe = $this->colleague('zoe');
        self::assertIsArray($this->as($awa, 'GET', '/api/discuss/channels'));
        // …et son application figure au lanceur, pour l'administrateur comme pour elle.
        foreach ([null, $awa] as $viewer) {
            $launcher = $this->as($viewer, 'GET', '/api/apps');
            $launcher = $launcher['data'] ?? $launcher;
            self::assertContains('/discuss', array_column(array_filter($launcher, static fn (array $a) => 'discuss' === $a['module']['code']), 'route'), 'Discussion au lanceur');
        }
        self::assertSame([], array_values(array_filter(array_column(array_column($launcher, 'module'), 'code'), static fn (string $c) => !\in_array($c, ['discuss', 'agenda', 'admin'], true))), 'Aucun autre module sans droit (hors modules ouverts à tous)');

        $public = $this->as($awa, 'POST', '/api/discuss/channels', ['name' => '#ventes-'.$this->uid, 'description' => 'Équipe commerciale', 'kind' => 'public'], 201);
        self::assertSame('ventes-'.$this->uid, $public['name'], 'Le # tapé est retiré');
        self::assertTrue($public['isOwner']);
        $this->as($paul, 'POST', '/api/discuss/channels', ['name' => 'VENTES-'.$this->uid, 'kind' => 'public'], 422);
        $this->as($paul, 'POST', '/api/discuss/channels', ['name' => str_repeat('x', 81)], 422);
        $private = $this->as($awa, 'POST', '/api/discuss/channels', ['name' => 'direction-'.$this->uid, 'kind' => 'private', 'memberIds' => [$paul->getId()]], 201);

        // Visibilité : le canal public se voit et se rejoint, le privé non.
        $browse = array_column($this->as($ines, 'GET', '/api/discuss/channels/browse'), 'id');
        self::assertContains($public['id'], $browse);
        self::assertNotContains($private['id'], $browse);
        $this->as($ines, 'GET', "/api/discuss/channels/{$private['id']}/messages", null, 403);
        $this->as($ines, 'POST', "/api/discuss/channels/{$private['id']}/messages", ['body' => 'intrus'], 403);
        $this->as($ines, 'GET', "/api/discuss/channels/{$public['id']}/messages");
        $this->as($ines, 'POST', "/api/discuss/channels/{$public['id']}/messages", ['body' => 'pas encore membre'], 403);
        $this->as($ines, 'POST', "/api/discuss/channels/{$public['id']}/join");
        $this->as($ines, 'POST', "/api/discuss/channels/{$public['id']}/join", null, 403);
        $this->as($paul, 'POST', "/api/discuss/channels/{$private['id']}/members", ['userIds' => [$ines->getId()]], 403);
        $this->as($awa, 'POST', "/api/discuss/channels/{$public['id']}/members", ['userIds' => [$paul->getId()]]);

        // Messages : mention d'un membre seulement, réponse dans la même conversation.
        $m1 = $this->as($awa, 'POST', "/api/discuss/channels/{$public['id']}/messages", ['body' => '@Paul tu peux relancer le client ?', 'mentions' => [$paul->getId(), $zoe->getId()]], 201);
        self::assertSame([$paul->getId()], $m1['mentions'], 'Mention hors du canal ignorée');
        $this->as($paul, 'POST', "/api/discuss/channels/{$public['id']}/messages", ['body' => ''], 422);
        $this->as($paul, 'POST', "/api/discuss/channels/{$private['id']}/messages", ['body' => 'réponse', 'parentId' => $m1['id']], 422);
        $reply = $this->as($paul, 'POST', "/api/discuss/channels/{$public['id']}/messages", ['body' => 'C\'est fait.', 'parentId' => $m1['id']], 201);
        self::assertSame($m1['id'], $reply['parent']['id']);

        // Non-lus : Paul a une mention, Ines deux messages ; écrire vaut lecture.
        $unread = $this->as($paul, 'GET', '/api/discuss/unread');
        self::assertSame(0, $unread['channels'][$public['id']]['unread'] ?? 0, 'Paul a écrit après la mention : conversation lue');
        $inesUnread = $this->as($ines, 'GET', '/api/discuss/unread');
        self::assertSame(2, $inesUnread['channels'][$public['id']]['unread']);
        self::assertSame(0, $inesUnread['channels'][$public['id']]['mentions']);
        $this->as($ines, 'POST', "/api/discuss/channels/{$public['id']}/mute");
        self::assertSame(0, $this->as($ines, 'GET', '/api/discuss/unread')['total'], 'Sourdine : hors du total');
        $this->as($ines, 'POST', "/api/discuss/channels/{$public['id']}/read", null, 204);
        self::assertArrayNotHasKey($public['id'], $this->as($ines, 'GET', '/api/discuss/unread')['channels']);

        // Suivi par repère : la réaction et la modification reviennent.
        usleep(2_100_000); // au-delà du recouvrement de deux secondes du suivi
        $page = $this->as($ines, 'GET', "/api/discuss/channels/{$public['id']}/messages");
        $cursor = $page['cursor'];
        $reacted = $this->as($ines, 'POST', "/api/discuss/messages/{$m1['id']}/reactions", ['emoji' => '👍']);
        self::assertSame([['emoji' => '👍', 'count' => 1, 'mine' => true, 'users' => [$ines->getFirstName().' '.$ines->getLastName()]]], $reacted['reactions']);
        $this->as($ines, 'POST', "/api/discuss/messages/{$m1['id']}/reactions", ['emoji' => '<b>'], 422);
        $changed = $this->as($ines, 'GET', "/api/discuss/channels/{$public['id']}/messages?since={$cursor}")['data'];
        self::assertContains($m1['id'], array_column($changed, 'id'));
        self::assertNotContains($reply['id'], array_column($changed, 'id'), 'Message inchangé non renvoyé');
        self::assertSame([], $this->as($ines, 'POST', "/api/discuss/messages/{$m1['id']}/reactions", ['emoji' => '👍'])['reactions'], 'Seconde réaction = retrait');

        // Modification et suppression : l'auteur ; le propriétaire du canal modère.
        $this->as($paul, 'PUT', "/api/discuss/messages/{$m1['id']}", ['body' => 'piraté'], 403);
        $edited = $this->as($awa, 'PUT', "/api/discuss/messages/{$m1['id']}", ['body' => '@Paul peux-tu relancer le client demain ?', 'mentions' => [$paul->getId()]]);
        self::assertNotNull($edited['editedAt']);
        $this->as($ines, 'DELETE', "/api/discuss/messages/{$reply['id']}", null, 403);
        $deleted = $this->as($awa, 'DELETE', "/api/discuss/messages/{$reply['id']}");
        self::assertTrue($deleted['deleted']);
        self::assertNull($deleted['body']);

        // Fichiers : document et note vocale ; lecture réservée aux membres ; HTML jamais affiché.
        $sent = $this->upload($paul, $private['id'], ['body' => 'Le contrat', 'voiceDuration' => '7'], [
            'files' => [self::file('contrat.html', '<script>alert(1)</script>', 'text/html'), self::file('photo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='), 'image/png')],
            'voice' => self::file('note.webm', "\x1A\x45\xDF\xA3".str_repeat("\0", 64), 'audio/webm'),
        ]);
        self::assertSame(201, $sent['status'], json_encode($sent['body']));
        $kinds = array_column($sent['body']['attachments'], 'kind', 'name');
        self::assertSame(['contrat.html' => 'file', 'photo.png' => 'image', 'note.webm' => 'voice'], $kinds);
        $voice = array_values(array_filter($sent['body']['attachments'], static fn (array $a) => 'voice' === $a['kind']))[0];
        self::assertSame(7, $voice['duration']);
        $html = array_values(array_filter($sent['body']['attachments'], static fn (array $a) => 'file' === $a['kind']))[0];
        $this->client->request('GET', $html['url'], server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->tokenFor($paul)]);
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertSame('application/octet-stream', $this->client->getResponse()->headers->get('Content-Type'));
        self::assertStringStartsWith('attachment', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
        $this->client->request('GET', $html['url'], server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->tokenFor($ines)]);
        self::assertSame(403, $this->client->getResponse()->getStatusCode(), 'Non-membre : pas de lecture');
        $bad = $this->upload($paul, $private['id'], [], ['voice' => self::file('note.txt', 'pas du son', 'text/plain')]);
        self::assertSame(422, $bad['status']);
        $projectDir = static::getContainer()->getParameter('kernel.project_dir');
        self::assertFileDoesNotExist($projectDir.'/public/uploads/discuss', 'Rien sous le dossier public servi');

        // Messages directs : une conversation par groupe de personnes, quel que soit l'ordre.
        $dm = $this->as($awa, 'POST', '/api/discuss/direct', ['userIds' => [$paul->getId()]], 201);
        self::assertSame('direct', $dm['kind']);
        self::assertSame($paul->getFirstName().' '.$paul->getLastName(), $dm['name']);
        self::assertSame($dm['id'], $this->as($paul, 'POST', '/api/discuss/direct', ['userIds' => [$awa->getId()]])['id']);
        $group = $this->as($awa, 'POST', '/api/discuss/direct', ['userIds' => [$paul->getId(), $ines->getId()]], 201);
        self::assertNotSame($dm['id'], $group['id']);
        $this->as($awa, 'POST', '/api/discuss/direct', ['userIds' => []], 422);
        $this->as($awa, 'POST', "/api/discuss/channels/{$dm['id']}/leave", null, 422);
        $this->as($awa, 'POST', "/api/discuss/channels/{$dm['id']}/members", ['userIds' => [$ines->getId()]], 403);

        // Départ du propriétaire : le canal est transmis au plus ancien membre.
        $this->as($awa, 'POST', "/api/discuss/channels/{$private['id']}/leave", null, 204);
        $after = $this->as($paul, 'GET', "/api/discuss/channels/{$private['id']}");
        self::assertTrue($after['isOwner']);
        self::assertSame(1, $after['membersCount']);

        // Recherche dans ses seules conversations.
        $found = $this->as($ines, 'GET', '/api/discuss/search?q=relancer');
        self::assertContains($m1['id'], array_column($found, 'id'));
        self::assertSame([], $this->as($ines, 'GET', '/api/discuss/search?q=contrat'), 'Message du canal privé introuvable pour un non-membre');
        self::assertNotEmpty(array_filter($this->as($ines, 'GET', '/api/discuss/users?q=paul'), static fn (array $u) => $u['id'] === $paul->getId()));
    }
}
