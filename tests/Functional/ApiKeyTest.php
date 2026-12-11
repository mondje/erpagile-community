<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Shared\Enum\UserType;

/**
 * Public API: a key acts as its user, read-only keys only read, revoked keys
 * are refused, key management stays out of reach of keys, rate headers, and
 * the OpenAPI description of the installation.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class ApiKeyTest extends ApiTestCase
{
    private function user(array $modules): User
    {
        $uid = bin2hex(random_bytes(3));
        $user = (new User())->setEmail("integration.{$uid}@example.com")->setUsername("integration_{$uid}")
            ->setFirstName('Intégration')->setLastName('Boutique')->setUserType(UserType::USER)->setPassword('x')->setDefaultCompany($this->company);
        $user->addAuthorizedCompany($this->company);
        $this->em->persist($user);
        $this->em->flush();
        $this->request('PUT', '/api/users/'.$user->getId().'/access', ['modules' => $modules]);
        $this->assertStatus(200);

        return $user;
    }

    private function withKey(string $key, string $method, string $uri, ?array $payload = null): void
    {
        $this->client->request($method, $uri, server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_ACCEPT_LANGUAGE' => 'fr', 'HTTP_X_API_KEY' => $key], content: null === $payload ? null : json_encode($payload));
    }

    public function testCleAgitCommeSonUtilisateur(): void
    {
        $user = $this->user(['crm' => 'WRITE']);
        $this->request('POST', '/api/system/api-keys', ['name' => 'Site marchand', 'userId' => (string) $user->getId()]);
        $this->assertStatus(201);
        $created = $this->json();
        self::assertStringStartsWith('eak_', $created['key']);
        self::assertSame(substr($created['key'], 0, 12).'…', $created['hint']);
        self::assertTrue($created['active']);

        // The key itself is never listed again.
        $this->request('GET', '/api/system/api-keys');
        $listed = array_column($this->json()['data'], null, 'id')[$created['id']];
        self::assertArrayNotHasKey('key', $listed);

        $this->withKey($created['key'], 'POST', '/api/customers/create', ['name' => 'Client par API '.bin2hex(random_bytes(2)), 'type' => 'company', 'email' => 'api.'.bin2hex(random_bytes(3)).'@test.ci']);
        $this->assertStatus(201, 'écriture permise par le niveau du compte');
        $this->withKey($created['key'], 'GET', '/api/customers?limit=1');
        $this->assertStatus(200);
        $response = $this->client->getResponse();
        self::assertSame('120', $response->headers->get('X-RateLimit-Limit'));
        self::assertNotNull($response->headers->get('X-RateLimit-Remaining'));

        // Rights of the user, not more: no HR, no key management.
        $this->withKey($created['key'], 'GET', '/api/hr/employees');
        $this->assertStatus(403);
        $this->withKey($created['key'], 'GET', '/api/system/api-keys');
        $this->assertStatus(403);

        $this->request('POST', '/api/system/api-keys/'.$created['id'].'/revoke');
        $this->assertStatus(200);
        self::assertFalse($this->json()['active']);
        $this->withKey($created['key'], 'GET', '/api/customers');
        $this->assertStatus(401);
        self::assertStringContainsString('API', $this->json()['error'] ?? '');

        $this->withKey('eak_inconnue', 'GET', '/api/customers');
        $this->assertStatus(401);
    }

    public function testCleEnLectureSeuleEtCleAdministrateur(): void
    {
        $user = $this->user(['crm' => 'WRITE']);
        $this->request('POST', '/api/system/api-keys', ['name' => 'Tableau de bord', 'userId' => (string) $user->getId(), 'readOnly' => true]);
        $key = $this->json()['key'];
        $this->withKey($key, 'GET', '/api/customers');
        $this->assertStatus(200);
        $this->withKey($key, 'POST', '/api/customers/create', ['name' => 'Refusé', 'type' => 'company']);
        $this->assertStatus(403);
        self::assertStringContainsString('lecture seule', $this->json()['error']);

        // Even an administrator's key cannot manage keys or webhooks.
        $this->request('POST', '/api/system/api-keys', ['name' => 'Admin', 'userId' => (string) $this->admin->getId()]);
        $adminKey = $this->json()['key'];
        $this->withKey($adminKey, 'POST', '/api/system/api-keys', ['name' => 'Rebond', 'userId' => (string) $this->admin->getId()]);
        $this->assertStatus(403);
        $this->withKey($adminKey, 'GET', '/api/system/webhooks');
        $this->assertStatus(403);
    }

    public function testControlesDeSaisie(): void
    {
        $this->request('POST', '/api/system/api-keys', ['name' => '', 'userId' => 'pas-un-uuid', 'expiresAt' => '2001-01-01']);
        $this->assertStatus(400);
        self::assertEqualsCanonicalizing(['name', 'userId', 'expiresAt'], array_keys($this->json()['violations']));

        $user = $this->user(['crm' => 'READ']);
        $this->requestAs($this->tokenFor($user), 'GET', '/api/system/api-keys');
        $this->assertStatus(403, 'réservé aux administrateurs');
    }

    public function testDescriptionOpenApi(): void
    {
        $this->request('POST', '/api/system/api-keys', ['name' => 'Docs', 'userId' => (string) $this->user(['crm' => 'READ'])->getId(), 'readOnly' => true]);
        $this->withKey($this->json()['key'], 'GET', '/api/docs/openapi.json');
        $this->assertStatus(200);
        $spec = $this->json();
        self::assertSame('3.1.0', $spec['openapi']);
        self::assertSame(['type' => 'apiKey', 'in' => 'header', 'name' => 'X-Api-Key'], $spec['components']['securitySchemes']['apiKey']);
        self::assertArrayHasKey('/api/customers', $spec['paths']);
        $list = $spec['paths']['/api/crm/portal-accesses']['get'];
        self::assertContains('q', array_column($list['parameters'], 'name'));
        self::assertSame('#/components/schemas/CrmPortalAccess', $list['responses']['200']['content']['application/json']['schema']['properties']['data']['items']['$ref']);
        self::assertArrayHasKey('CrmPortalAccess', $spec['components']['schemas']);
        self::assertArrayHasKey('/api/crm/portal-accesses/{id}', $spec['paths']);
        self::assertSame(['get', 'put', 'patch', 'delete'], array_keys($spec['paths']['/api/crm/portal-accesses/{id}']));
        self::assertArrayNotHasKey('/api/system/api-keys', $spec['paths']);
        self::assertArrayHasKey('crm.customer.created', $spec['webhooks']);
        self::assertArrayHasKey('webhook.ping', $spec['webhooks']);
    }
}
