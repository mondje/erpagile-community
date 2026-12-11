<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Core\Webhook\WebhookDispatcher;
use App\Entity\Webhook;
use App\Tests\Support\WebhookReceiver;

/**
 * Webhooks: address checks, secret shown once, signed events on creation and
 * change of a record, test ping, retries, switch-off after repeated failures
 * with the administrators told.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class WebhookTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        WebhookReceiver::reset();
    }

    protected function tearDown(): void
    {
        // Webhooks left behind would deliver during the other tests.
        static::getContainer()->get('doctrine.dbal.default_connection')->executeStatement('DELETE FROM webhooks');
        WebhookReceiver::reset();
        parent::tearDown();
    }

    private function createWebhook(array $events = ['crm.customer.*']): array
    {
        $this->request('POST', '/api/system/webhooks', ['name' => 'Boutique en ligne', 'url' => 'https://boutique.example.com/erp', 'events' => $events]);
        $this->assertStatus(201);

        return $this->json();
    }

    /** @return array{0: array<string, mixed>, 1: array<string, string>} */
    private function received(int $index): array
    {
        $request = WebhookReceiver::$requests[$index];

        return [json_decode($request['body'], true), $request['headers']];
    }

    public function testControleDeLAdresseEtDesEvenements(): void
    {
        $this->request('POST', '/api/system/webhooks', ['name' => 'X', 'url' => 'http://boutique.example.com/erp', 'events' => ['crm.customer.created']]);
        $this->assertStatus(400);
        self::assertArrayHasKey('url', $this->json()['violations']);
        $this->request('POST', '/api/system/webhooks', ['name' => 'X', 'url' => 'https://u:p@example.com', 'events' => []]);
        self::assertEqualsCanonicalizing(['url', 'events'], array_keys($this->json()['violations']));
        $this->request('POST', '/api/system/webhooks', ['name' => 'X', 'url' => 'https://example.com', 'events' => ['DROP TABLE']]);
        self::assertArrayHasKey('events', $this->json()['violations']);

        // Plain http only towards this machine or the local network.
        self::assertNull(\App\Controller\WebhookController::urlError('http://192.168.1.20:8000/hook'));
        self::assertNull(\App\Controller\WebhookController::urlError('http://localhost/hook'));
        self::assertSame('webhook.url_https', \App\Controller\WebhookController::urlError('http://8.8.8.8/hook'));
        self::assertSame('webhook.url_invalid', \App\Controller\WebhookController::urlError('ftp://example.com'));

        $this->request('GET', '/api/system/webhooks/events');
        $this->assertStatus(200);
        $crm = array_column($this->json()['modules'], null, 'module')['crm'];
        self::assertContains('crm.customer.created', $crm['events']);
    }

    public function testEvenementsSignesEtTest(): void
    {
        $hook = $this->createWebhook();
        self::assertStringStartsWith('whsec_', $hook['secret']);
        $this->request('GET', '/api/system/webhooks');
        self::assertArrayNotHasKey('secret', array_column($this->json()['data'], null, 'id')[$hook['id']]);

        $uid = bin2hex(random_bytes(3));
        $customer = $this->createRecord('/api/customers', ['name' => "Client webhook {$uid}", 'type' => 'company', 'email' => "hook.{$uid}@test.ci"]);
        self::assertCount(1, WebhookReceiver::$requests);
        [$payload, $headers] = $this->received(0);
        self::assertSame('https://boutique.example.com/erp', WebhookReceiver::$requests[0]['url']);
        self::assertSame('crm.customer.created', $payload['event']);
        self::assertSame('crm.customer.created', $headers['x-erpagile-event']);
        self::assertSame($payload['id'], $headers['x-erpagile-delivery']);
        self::assertSame(['type' => 'crm.customer', 'id' => $customer], array_intersect_key($payload['data']['object'], ['type' => 1, 'id' => 1]));
        self::assertSame((string) $this->company->getId(), $payload['company']['id']);

        // Signature: HMAC-SHA256 of "<t>.<raw body>" with the secret.
        self::assertMatchesRegularExpression('/^t=(\d+),v1=([0-9a-f]{64})$/', $headers['x-erpagile-signature']);
        preg_match('/^t=(\d+),v1=([0-9a-f]{64})$/', $headers['x-erpagile-signature'], $m);
        self::assertSame(hash_hmac('sha256', $m[1].'.'.WebhookReceiver::$requests[0]['body'], $hook['secret']), $m[2]);

        $this->request('PUT', '/api/customers/'.$customer, ['name' => "Client webhook {$uid} SARL", 'type' => 'company', 'email' => "hook.{$uid}@test.ci"]);
        $this->assertStatus(200);
        [$updated] = $this->received(count(WebhookReceiver::$requests) - 1);
        self::assertSame('crm.customer.updated', $updated['event']);
        self::assertSame(["Client webhook {$uid}", "Client webhook {$uid} SARL"], $updated['data']['changes']['name']);

        $this->request('GET', "/api/system/webhooks/{$hook['id']}/deliveries");
        $deliveries = $this->json()['data'];
        self::assertSame(['delivered'], array_values(array_unique(array_column($deliveries, 'status'))));

        $this->request('POST', "/api/system/webhooks/{$hook['id']}/test");
        $this->assertStatus(200);
        self::assertTrue($this->json()['ok']);
        [$ping] = $this->received(count(WebhookReceiver::$requests) - 1);
        self::assertSame('webhook.ping', $ping['event']);

        // A rotated secret signs from now on.
        $this->request('POST', "/api/system/webhooks/{$hook['id']}/rotate-secret");
        $secret = $this->json()['secret'];
        self::assertNotSame($hook['secret'], $secret);
        $this->request('POST', "/api/system/webhooks/{$hook['id']}/test");
        $last = WebhookReceiver::$requests[count(WebhookReceiver::$requests) - 1];
        preg_match('/^t=(\d+),v1=([0-9a-f]{64})$/', $last['headers']['x-erpagile-signature'], $m);
        self::assertSame(hash_hmac('sha256', $m[1].'.'.$last['body'], $secret), $m[2]);
    }

    public function testRelancesPuisDesactivation(): void
    {
        $hook = $this->createWebhook(['crm.customer.created']);
        WebhookReceiver::$status = 500;
        $uid = bin2hex(random_bytes(3));
        $this->createRecord('/api/customers', ['name' => "Client relance {$uid}", 'type' => 'company', 'email' => "relance.{$uid}@test.ci"]);
        $this->request('GET', "/api/system/webhooks/{$hook['id']}/deliveries");
        $delivery = $this->json()['data'][0];
        self::assertSame('pending', $delivery['status']);
        self::assertSame(1, $delivery['attempts']);
        self::assertSame(500, $delivery['responseCode']);
        self::assertNotNull($delivery['nextAttemptAt']);

        // A test that fails is reported, never retried.
        $this->request('POST', "/api/system/webhooks/{$hook['id']}/test");
        self::assertFalse($this->json()['ok']);
        self::assertSame(500, $this->json()['responseCode']);

        // Retries by the scheduled job until the last delay, then failed.
        $dispatcher = static::getContainer()->get(WebhookDispatcher::class);
        $at = new \DateTimeImmutable();
        for ($i = 0; $i < 8; ++$i) {
            $at = $at->modify('+2 days');
            $dispatcher->deliver(50, null, $at);
        }
        $this->request('GET', "/api/system/webhooks/{$hook['id']}/deliveries?status=failed");
        $failed = array_values(array_filter($this->json()['data'], static fn (array $d) => 'crm.customer.created' === $d['event']));
        self::assertCount(1, $failed);
        self::assertSame(8, $failed[0]['attempts']);

        // Manual retry, now accepted.
        WebhookReceiver::$status = 200;
        $this->request('POST', "/api/system/webhooks/deliveries/{$failed[0]['id']}/retry");
        self::assertSame('delivered', $this->json()['status']);

        // Ten failed deliveries in a row switch the webhook off and tell the administrators.
        WebhookReceiver::$status = 410;
        $db = static::getContainer()->get('doctrine.dbal.default_connection');
        $db->executeStatement('UPDATE webhooks SET failure_count = ? WHERE id = ?', [Webhook::MAX_FAILURES - 1, $hook['id']]);
        $ids = $dispatcher->queue((string) $this->company->getId(), 'crm.customer.created', ['object' => ['type' => 'crm.customer', 'id' => 'x', 'label' => 'x']]);
        $db->executeStatement('UPDATE webhook_deliveries SET attempts = 7 WHERE id = ?', [$ids[0]]);
        $dispatcher->deliver(1, $ids);
        $this->request('GET', '/api/system/webhooks');
        $state = array_column($this->json()['data'], null, 'id')[$hook['id']];
        self::assertFalse($state['enabled']);
        $this->request('GET', '/api/notifications');
        self::assertContains('webhook', array_column($this->json()['data'], 'kind'));

        // Enabled again: the count starts over.
        $this->request('PATCH', "/api/system/webhooks/{$hook['id']}", ['enabled' => true]);
        $this->assertStatus(200);
        self::assertTrue($this->json()['enabled']);
        self::assertSame(0, $this->json()['failureCount']);
    }
}
