<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Core\Notification\Notifier;
use App\Entity\User;
use App\Shared\Enum\UserType;

/**
 * Centre de notifications : mention et activité confiée sur une fiche, texte
 * dans la langue de l'écran, compteur, lecture, tout marquer comme lu ; chacun
 * ne voit que les siennes ; l'auteur n'est pas averti de son geste.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class NotificationTest extends ApiTestCase
{
    private function user(string $name, array $modules): User
    {
        $uid = bin2hex(random_bytes(3));
        $company = $this->admin->getDefaultCompany() ?? $this->company;
        $user = (new User())->setEmail("{$name}.{$uid}@example.com")->setUsername("{$name}_{$uid}")
            ->setFirstName(ucfirst($name))->setLastName('Notif')->setUserType(UserType::USER)->setPassword('x')->setDefaultCompany($company);
        $user->addAuthorizedCompany($company);
        $this->em->persist($user);
        $this->em->flush();
        $this->request('PUT', '/api/users/'.$user->getId().'/access', ['modules' => $modules]);
        $this->assertStatus(200);

        return $user;
    }

    /** @return array<string, mixed> */
    private function as(User $user, string $method, string $uri, string $lang = 'fr'): array
    {
        $this->client->request($method, $uri, server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_ACCEPT_LANGUAGE' => $lang, 'HTTP_AUTHORIZATION' => 'Bearer '.$this->tokenFor($user)]);

        return json_decode((string) $this->client->getResponse()->getContent(), true) ?? [];
    }

    public function testMentionsActivitesEtLecture(): void
    {
        $uid = bin2hex(random_bytes(3));
        $awa = $this->user('awa', ['crm' => 'READ']);
        $paul = $this->user('paul', ['crm' => 'READ']);
        $customer = $this->createRecord('/api/customers', ['name' => "Client notifié {$uid}", 'type' => 'company', 'email' => "notif.{$uid}@test.ci"]);
        $base = "/api/chatter/records/crm/customers/{$customer}";

        $this->request('POST', "{$base}/messages", ['body' => '@Awa peux-tu rappeler ce client ?', 'mentions' => [(string) $awa->getId()]]);
        $this->assertStatus(201);
        $this->request('POST', "{$base}/activities", ['kind' => 'call', 'summary' => 'Rappeler', 'dueDate' => date('Y-m-d'), 'assignedToId' => (string) $awa->getId()]);
        $this->assertStatus(201);

        $list = $this->as($awa, 'GET', '/api/notifications');
        self::assertSame(2, $list['unread']);
        $byKind = array_column($list['data'], null, 'kind');
        [$activity, $mention] = [$byKind['activity'], $byKind['mention']];
        self::assertSame('activity', $activity['kind']);
        self::assertSame('mention', $mention['kind']);
        self::assertStringContainsString("vous a mentionné sur Client notifié {$uid}", $mention['text']);
        self::assertStringContainsString('peux-tu rappeler', $mention['text']);
        self::assertSame('/crm/customers/'.$customer, $mention['route']);
        self::assertFalse($mention['read']);
        self::assertNotNull($mention['actor']);
        $en = $this->as($awa, 'GET', '/api/notifications', 'en');
        self::assertStringContainsString('mentioned you on', array_column($en['data'], null, 'kind')['mention']['text']);

        // Les siennes seulement.
        self::assertSame(0, $this->as($paul, 'GET', '/api/notifications/count')['unread']);
        $this->as($paul, 'POST', '/api/notifications/'.$mention['id'].'/read');
        self::assertSame(404, $this->status());

        self::assertSame(1, $this->as($awa, 'POST', '/api/notifications/'.$mention['id'].'/read')['unread']);
        self::assertCount(1, $this->as($awa, 'GET', '/api/notifications?unread=1')['data']);
        self::assertSame(0, $this->as($awa, 'POST', '/api/notifications/read-all')['unread']);
        self::assertSame(0, $this->as($awa, 'GET', '/api/notifications/count')['unread']);
    }

    public function testAuteurNonAverti(): void
    {
        $awa = $this->user('awa', ['crm' => 'READ']);
        $notifier = static::getContainer()->get(Notifier::class);
        self::assertSame(0, $notifier->notify($awa, 'mention', 'chatter.mention', [], null, $awa));
        self::assertSame(1, $notifier->notify([$awa, $awa, null], 'mention', 'chatter.mention', ['%record%' => 'X', '%excerpt%' => 'Y']));
        $label = $this->as($awa, 'GET', '/api/notifications')['data'][0]['text'];
        self::assertStringContainsString('X', $label);
    }
}
