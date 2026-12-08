<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Core\View\UiTranslator;
use App\Entity\Menu;
use App\Entity\Module;
use App\Entity\ModuleApp;
use App\Entity\ModuleView;

/**
 * Textes d'écran déclarés par les modules : chacun a sa traduction anglaise
 * (translations/ui.en.json, clé = texte français). Un nouveau libellé de
 * seeder sans traduction fait échouer ce test.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class UiTranslationTest extends ApiTestCase
{
    private const KEYS = ['label', 'title', 'hint', 'placeholder', 'confirm', 'successMessage', 'subtitle', 'description'];

    /** @param array<string, true> $out */
    private static function collect(mixed $node, array &$out): void
    {
        if (!is_array($node)) {
            return;
        }
        foreach ($node as $key => $value) {
            if ('options' === $key) {
                continue;
            }
            if (is_string($value) && in_array($key, self::KEYS, true) && '' !== trim($value)) {
                $out[$value] = true;
            } else {
                self::collect($value, $out);
            }
        }
    }

    public function testChaqueTexteDEcranATraductionAnglaise(): void
    {
        $catalogue = json_decode((string) file_get_contents(static::getContainer()->getParameter('kernel.project_dir').'/translations/ui.en.json'), true);
        self::assertIsArray($catalogue);

        $texts = [];
        foreach ($this->em->getRepository(ModuleView::class)->findAll() as $view) {
            $texts[(string) $view->getTitle()] = true;
            self::collect($view->getSchema(), $texts);
            self::collect($view->getFilters(), $texts);
            self::collect($view->getActions(), $texts);
        }
        foreach ($this->em->getRepository(Menu::class)->findAll() as $menu) {
            $texts[$menu->getLabel()] = true;
        }
        foreach ($this->em->getRepository(ModuleApp::class)->findAll() as $app) {
            $texts[(string) $app->getLabel()] = true;
            if ($app->getDescription()) {
                $texts[$app->getDescription()] = true;
            }
        }
        foreach ($this->em->getRepository(Module::class)->findBy(['installed' => true]) as $module) {
            $texts[$module->getName()] = true;
        }
        unset($texts['']);

        $missing = array_values(array_filter(array_keys($texts), static fn (string $t) => !array_key_exists($t, $catalogue)));
        sort($missing);
        self::assertSame([], $missing, 'Textes sans traduction anglaise dans translations/ui.en.json');
    }

    public function testLesEcransSontServisDansLaLangueDeLaRequete(): void
    {
        $ui = static::getContainer()->get(UiTranslator::class);
        self::assertSame('Fiscal years', $ui->text('Exercices comptables', 'en'));
        self::assertSame('Exercices comptables', $ui->text('Exercices comptables', 'fr'));
        self::assertSame('Texte inconnu', $ui->text('Texte inconnu', 'en'), 'Sans traduction : le français reste');

        $this->client->request('GET', '/api/modules/accounting/menus', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->bearerToken(), 'HTTP_ACCEPT_LANGUAGE' => 'en']);
        $labels = array_column(json_decode((string) $this->client->getResponse()->getContent(), true), 'label');
        self::assertContains('Dashboard', $labels);
    }
}
