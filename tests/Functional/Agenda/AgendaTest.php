<?php

declare(strict_types=1);

namespace App\Tests\Functional\Agenda;

use App\Entity\User;
use App\Shared\Enum\UserType;
use App\Tests\Functional\ApiTestCase;

/**
 * Agenda partagé : invitation et réponses, agendas des collègues côte à côte
 * (privé = « Occupé »), conflit signalé, nouvel horaire qui redemande les
 * réponses, répétition et occurrence supprimée, fiche liée, activités des
 * fiches, export iCalendar, droits.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class AgendaTest extends ApiTestCase
{
    private function user(string $name): User
    {
        $uid = bin2hex(random_bytes(3));
        $user = (new User())->setEmail("{$name}.{$uid}@example.com")->setUsername("{$name}_{$uid}")
            ->setFirstName(ucfirst($name))->setLastName('Agenda')->setUserType(UserType::USER)->setPassword('x')->setDefaultCompany($this->company);
        $user->addAuthorizedCompany($this->company);
        $this->em->persist($user);
        $this->em->flush();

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

    public function testAgendaPartage(): void
    {
        $awa = $this->user('awa');
        $paul = $this->user('paul');
        $day = (new \DateTimeImmutable('monday next week +'.random_int(10, 2000).' weeks', new \DateTimeZone('UTC')))->format('Y-m-d');
        $range = '?from='.$day.'T00:00:00Z&to='.(new \DateTimeImmutable($day))->modify('+7 days')->format('Y-m-d').'T00:00:00Z';

        // Paul a un rendez-vous privé le lundi de 9 h 30 à 10 h 30.
        $private = $this->as($paul, 'POST', '/api/agenda/events', ['title' => 'Médecin', 'start' => "{$day}T09:30:00Z", 'end' => "{$day}T10:30:00Z", 'privacy' => 'private'], 201);
        self::assertSame('Médecin', $private['title']);

        // L'administrateur invite Awa et Paul de 9 h à 10 h : Paul est déjà pris.
        $meeting = $this->as(null, 'POST', '/api/agenda/events', [
            'title' => 'Revue du pipeline', 'start' => "{$day}T09:00:00Z", 'end' => "{$day}T10:00:00Z", 'timezone' => 'Africa/Abidjan',
            'location' => 'Salle Lagune', 'videoUrl' => 'https://meet.example.com/revue', 'attendeeIds' => [(string) $awa->getId(), (string) $paul->getId()],
        ], 201);
        self::assertSame(['Paul Agenda'], $meeting['conflicts']);
        self::assertSame('accepted', $meeting['myStatus'], 'L\'organisateur participe');
        $statuses = array_column($meeting['attendees'], 'status', 'name');
        self::assertSame('needs_action', $statuses['Awa Agenda']);
        $unread = $this->as($awa, 'GET', '/api/discuss/unread');
        self::assertGreaterThan(0, $unread['total'] ?? 0, 'Invitation reçue dans la discussion');

        // L'agenda de Paul vu par l'administrateur : le privé est « Occupé ».
        $seen = $this->as(null, 'GET', '/api/agenda/events'.$range.'&users='.$paul->getId());
        $titles = array_column($seen['data'], 'title');
        self::assertContains('Occupé', $titles);
        self::assertNotContains('Médecin', $titles);
        $masked = array_values(array_filter($seen['data'], static fn (array $e) => $e['masked']))[0];
        self::assertNull($masked['location']);
        self::assertSame([], $masked['attendees']);
        $this->as(null, 'GET', "/api/agenda/events/{$private['id']}/ics", null, 404);

        // Awa répond, ne peut pas modifier ; refus invalides.
        self::assertSame('accepted', $this->as($awa, 'POST', "/api/agenda/events/{$meeting['id']}/respond", ['status' => 'accepted'])['myStatus']);
        $this->as($awa, 'PUT', "/api/agenda/events/{$meeting['id']}", ['title' => 'Piraté'], 403);
        $this->as($awa, 'POST', "/api/agenda/events/{$private['id']}/respond", ['status' => 'accepted'], 403);
        $this->as(null, 'POST', '/api/agenda/events', ['title' => 'x', 'start' => "{$day}T10:00:00Z", 'end' => "{$day}T09:00:00Z"], 422);
        $this->as(null, 'POST', '/api/agenda/events', ['title' => ' ', 'start' => "{$day}T09:00:00Z", 'end' => "{$day}T10:00:00Z"], 422);
        $this->as(null, 'POST', '/api/agenda/events', ['title' => 'x', 'start' => "{$day}T09:00:00Z", 'end' => "{$day}T10:00:00Z", 'videoUrl' => 'javascript:alert(1)'], 422);

        // Nouvel horaire : la réponse d'Awa est redemandée.
        $moved = $this->as(null, 'PUT', "/api/agenda/events/{$meeting['id']}", ['start' => "{$day}T14:00:00Z", 'end' => "{$day}T15:00:00Z"]);
        self::assertSame([], $moved['conflicts']);
        self::assertSame('needs_action', array_column($moved['attendees'], 'status', 'name')['Awa Agenda']);
        self::assertSame('Salle Lagune', $moved['location'], 'Les autres champs sont gardés');

        // Point quotidien répété 5 jours ; on supprime le mercredi.
        $daily = $this->as($awa, 'POST', '/api/agenda/events', ['title' => 'Point du matin', 'start' => "{$day}T08:00:00Z", 'end' => "{$day}T08:15:00Z", 'recurrence' => 'daily', 'recurrenceUntil' => (new \DateTimeImmutable($day))->modify('+4 days')->format('Y-m-d')], 201);
        $wednesday = (new \DateTimeImmutable($day))->modify('+2 days')->format('Y-m-d');
        $this->as($awa, 'DELETE', "/api/agenda/events/{$daily['id']}?occurrence={$wednesday}", null, 204);
        $this->as($awa, 'DELETE', "/api/agenda/events/{$daily['id']}?occurrence=".(new \DateTimeImmutable($day))->modify('+9 days')->format('Y-m-d'), null, 422);
        $mine = $this->as($awa, 'GET', '/api/agenda/events'.$range);
        $points = array_values(array_filter($mine['data'], static fn (array $e) => 'Point du matin' === $e['title']));
        self::assertCount(4, $points);
        self::assertNotContains($wednesday, array_column($points, 'occurrence'));
        self::assertContains('Revue du pipeline', array_column($mine['data'], 'title'));

        // Les deux agendas côte à côte : `calendars` dit à qui appartient chaque événement.
        $both = $this->as(null, 'GET', '/api/agenda/events'.$range.'&users='.$awa->getId().','.$paul->getId());
        $review = array_values(array_filter($both['data'], static fn (array $e) => 'Revue du pipeline' === $e['title']))[0];
        self::assertEqualsCanonicalizing([(string) $awa->getId(), (string) $paul->getId()], $review['calendars']);
        self::assertCount(2, $both['users']);

        // Événement lié à une fiche, et mes activités des fiches dans l'agenda.
        $customer = $this->as(null, 'POST', '/api/customers/create', ['name' => 'Client agenda '.($u = bin2hex(random_bytes(3))), 'type' => 'company', 'email' => "agenda.{$u}@test.ci"], 201);
        $visit = $this->as(null, 'POST', '/api/agenda/events', ['title' => 'Visite client', 'allDay' => true, 'start' => $day, 'end' => $day, 'record' => ['module' => 'crm', 'resource' => 'customers', 'id' => $customer['id']]], 201);
        self::assertSame('/crm/customers/'.$customer['id'], $visit['record']['route']);
        self::assertSame($day, $visit['start']);
        $this->as(null, 'POST', '/api/agenda/events', ['title' => 'x', 'allDay' => true, 'start' => $day, 'end' => $day, 'record' => ['module' => 'crm', 'resource' => 'customers', 'id' => '01a1c8d7-0000-7000-8000-000000000000']], 422);
        $this->as(null, 'POST', "/api/chatter/records/crm/customers/{$customer['id']}/activities", ['kind' => 'call', 'summary' => 'Appeler avant la visite', 'dueDate' => $day], 201);
        $withActivities = $this->as(null, 'GET', '/api/agenda/events'.$range.'&activities=1');
        $activity = array_values(array_filter($withActivities['data'], static fn (array $e) => 'activity' === $e['type']))[0];
        self::assertSame(['Appeler avant la visite', $day, '/crm/customers/'.$customer['id']], [$activity['title'], $activity['start'], $activity['record']['route']]);

        // Export iCalendar, puis annulation (les participants sont avertis).
        $this->client->request('GET', "/api/agenda/events/{$meeting['id']}/ics", server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->tokenFor($awa)]);
        $this->assertStatus(200);
        $ics = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('SUMMARY:Revue du pipeline', $ics);
        self::assertStringContainsString('PARTSTAT=NEEDS-ACTION', $ics);
        $this->as(null, 'DELETE', "/api/agenda/events/{$meeting['id']}", null, 204);
        $this->as($awa, 'GET', "/api/agenda/events/{$meeting['id']}", null, 404);
        $this->as(null, 'GET', '/api/agenda/events?from=2026-01-01T00:00:00Z&to=2027-01-01T00:00:00Z', null, 422);
    }
}
