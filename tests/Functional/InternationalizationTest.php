<?php

declare(strict_types=1);

namespace App\Tests\Functional;

/**
 * Traduction des messages d'erreur et de validation selon Accept-Language.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class InternationalizationTest extends ApiTestCase
{
    /** @return array<string, list<string>> */
    private function violationsIn(string $language): array
    {
        $this->client->request(
            'POST',
            '/api/users/create',
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_ACCEPT_LANGUAGE' => $language,
                'HTTP_AUTHORIZATION' => 'Bearer '.$this->bearerToken(),
            ],
            content: json_encode(['phone' => '1234567890'])
        );

        $this->assertStatus(400, 'Validation '.$language);

        return $this->json()['violations'] ?? [];
    }

    public function testValidationMessagesInEnglish(): void
    {
        $violations = $this->violationsIn('en');

        self::assertArrayHasKey('email', $violations);
        self::assertContains('Email is required', $violations['email']);
    }

    public function testValidationMessagesInFrench(): void
    {
        $violations = $this->violationsIn('fr');

        self::assertArrayHasKey('email', $violations);
        self::assertContains("L'email est requis", $violations['email']);
    }

    public function testTranslationFilesExist(): void
    {
        foreach (['errors', 'validators', 'enums'] as $domain) {
            foreach (['fr', 'en'] as $locale) {
                self::assertFileExists(sprintf('%s/../../translations/%s.%s.yaml', __DIR__, $domain, $locale));
            }
        }
    }
}
