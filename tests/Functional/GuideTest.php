<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Core\Guide\GuideCatalog;
use App\Entity\Company;
use App\Entity\Menu;
use App\Entity\User;
use App\Shared\Enum\UserType;

/**
 * Guides de prise en main : contrat du contenu (un guide par module qui a des
 * écrans, en français et en anglais, de même structure, dont chaque lien mène
 * à un écran existant) et API (langue, droits).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class GuideTest extends ApiTestCase
{
    /** Pages construites à la main dans le frontend (hors menus). */
    private const PAGES = ['/', '/guide', '/account/password', '/admin/apps', '/accounting/reconciliation', '/payroll/simulation'];

    private function catalog(): GuideCatalog
    {
        return static::getContainer()->get(GuideCatalog::class);
    }

    /** @return list<string> codes des modules installés qui ont des menus */
    private function modulesWithScreens(): array
    {
        $codes = [];
        foreach ($this->em->getRepository(Menu::class)->findAll() as $menu) {
            $codes[$menu->getModule()->getCode()] = true;
        }
        $codes = array_keys($codes);
        sort($codes);

        return $codes;
    }

    public function testChaqueModuleAvecDesEcransASonGuideDansLesDeuxLangues(): void
    {
        $catalog = $this->catalog();
        foreach ([GuideCatalog::START, ...$this->modulesWithScreens()] as $code) {
            foreach (GuideCatalog::LOCALES as $locale) {
                $path = $catalog->path($code, $locale);
                self::assertNotNull($path, "Module {$code} sans dossier Guide/");
                self::assertFileExists($path, "Guide {$code} ({$locale}) manquant");
                $outline = GuideCatalog::outline((string) file_get_contents($path));
                self::assertNotSame('', $outline['title'], "{$path} : titre de niveau 1 manquant");
                self::assertNotSame('', $outline['summary'], "{$path} : résumé manquant sous le titre");
            }
        }
    }

    public function testLesVersionsFrancaiseEtAnglaiseOntLaMemeStructure(): void
    {
        $catalog = $this->catalog();
        foreach ([GuideCatalog::START, ...$catalog->moduleCodes()] as $code) {
            $fr = (string) file_get_contents((string) $catalog->path($code, 'fr'));
            $en = (string) file_get_contents((string) $catalog->path($code, 'en'));
            self::assertSame(self::shape($fr), self::shape($en), "Guide {$code} : titres, tableaux ou listes différents entre fr et en");
            self::assertSame(self::links($fr), self::links($en), "Guide {$code} : liens différents entre fr et en");
        }
    }

    public function testChaqueLienMeneAUnEcranQuiExiste(): void
    {
        $catalog = $this->catalog();
        $routes = array_fill_keys(self::PAGES, true);
        foreach ($this->em->getRepository(Menu::class)->findAll() as $menu) {
            if (null !== $menu->getRoute()) {
                $routes[parse_url($menu->getRoute(), PHP_URL_PATH) ?: $menu->getRoute()] = true;
            }
        }
        foreach ($catalog->moduleCodes() as $code) {
            $routes['/'.$code.'/guide'] = true;
        }

        $broken = [];
        foreach ([GuideCatalog::START, ...$catalog->moduleCodes()] as $code) {
            foreach (GuideCatalog::LOCALES as $locale) {
                foreach (self::links((string) file_get_contents((string) $catalog->path($code, $locale))) as $link) {
                    $path = (string) (parse_url($link, PHP_URL_PATH) ?: $link);
                    // A link to a Premium module left out of this edition (Community) is not broken.
                    if (preg_match('#^/([a-z_]+)/#', $path, $m) && self::absentModule($m[1])) {
                        continue;
                    }
                    if (!isset($routes[$path])) {
                        $broken[] = "{$code}.{$locale} → {$link}";
                    }
                }
            }
        }

        self::assertSame([], $broken, 'Liens de guide vers un écran inexistant');
    }

    public function testLAdministrateurVoitTousLesGuidesDansSaLangue(): void
    {
        $this->request('GET', '/api/guides');
        $this->assertStatus(200);
        $codes = array_column($this->json()['data'], 'code');
        self::assertSame(GuideCatalog::START, $codes[0], 'Le guide général vient en premier');
        foreach ($this->modulesWithScreens() as $code) {
            self::assertContains($code, $codes);
        }

        $this->client->request('GET', '/api/guides/accounting', server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_ACCEPT_LANGUAGE' => 'en', 'HTTP_AUTHORIZATION' => 'Bearer '.$this->tokenFor($this->admin)]);
        $this->assertStatus(200);
        $guide = $this->json();
        self::assertSame('en', $guide['locale']);
        self::assertStringStartsWith('# Accounting', $guide['markdown']);
        self::assertSame('Accounting', $guide['module']);

        $this->request('GET', '/api/guides/inconnu');
        $this->assertStatus(404);
    }

    public function testUnUtilisateurNeLitQueLesGuidesDeSesModules(): void
    {
        $company = $this->em->getRepository(Company::class)->find($this->company->getId());
        $uid = bin2hex(random_bytes(4));
        $user = (new User())->setEmail("guide.{$uid}@example.com")->setUsername("guide_{$uid}")
            ->setFirstName('Awa')->setLastName('Guide')->setUserType(UserType::USER)->setPassword('x')->setDefaultCompany($company);
        $user->addAuthorizedCompany($company);
        $this->em->persist($user);
        $this->em->flush();
        $this->request('PUT', '/api/users/'.$user->getId().'/access', ['modules' => ['hr' => 'READ']]);
        $this->assertStatus(200);
        $token = $this->tokenFor($user);

        $this->requestAs($token, 'GET', '/api/guides');
        $this->assertStatus(200);
        $codes = array_column($this->json()['data'], 'code');
        self::assertSame(GuideCatalog::START, $codes[0]);
        // La discussion et l'agenda sont ouverts à tous : leurs guides aussi.
        self::assertEqualsCanonicalizing(['hr', 'discuss', 'agenda'], array_slice($codes, 1));

        $this->requestAs($token, 'GET', '/api/guides/start');
        $this->assertStatus(200);
        $this->requestAs($token, 'GET', '/api/guides/hr');
        $this->assertStatus(200);
        if (self::hasModule('payroll')) {
            $this->requestAs($token, 'GET', '/api/guides/payroll');
            $this->assertStatus(403);
        }
    }

    /** @return list<string> forme du document : niveaux de titre, lignes de tableau, puces, étapes */
    private static function shape(string $markdown): array
    {
        $shape = [];
        foreach (preg_split('/\R/', $markdown) ?: [] as $line) {
            $shape[] = match (true) {
                (bool) preg_match('/^(#+) /', $line, $m) => 'h'.strlen($m[1]),
                str_starts_with($line, '|') => 'table',
                (bool) preg_match('/^\s*- /', $line) => 'li',
                (bool) preg_match('/^\s*\d+\. /', $line) => 'ol',
                default => null,
            };
        }

        return array_values(array_filter($shape));
    }

    /** @return list<string> cibles des liens, dans l'ordre */
    private static function links(string $markdown): array
    {
        preg_match_all('/\]\((\/[^)\s]*)\)/', $markdown, $matches);

        return $matches[1];
    }
}
