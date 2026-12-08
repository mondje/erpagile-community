<?php

declare(strict_types=1);

namespace App\Tests\Functional\Erp;

use App\Core\Localization\Localization;
use App\Entity\Company;
use App\Modules\Accounting\Domain\Entity\Account;
use App\Modules\Accounting\Domain\Entity\Journal;
use App\Modules\Accounting\Domain\Entity\Tax;
use App\Modules\Payroll\Domain\Entity\PayrollPolicy;
use App\Tests\Functional\ApiTestCase;

/**
 * Packs pays : le pays d'une société décide de son plan comptable, de ses
 * taxes, de sa paie, de sa devise et du libellé de ses identifiants légaux.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class LocalizationTest extends ApiTestCase
{
    public function testLeCatalogueDesPaysEstPublic(): void
    {
        $this->request('GET', '/system/users/countries');
        $this->assertStatus(200);
        $body = $this->json() ?? [];

        $ci = array_values(array_filter($body['countries'] ?? [], static fn (array $c) => 'CI' === $c['code']))[0] ?? null;
        self::assertNotNull($ci, 'La Côte d\'Ivoire a un pack');
        self::assertSame('XOF', $ci['currency']);
        self::assertSame('syscohada', $ci['framework']);
        self::assertTrue($ci['payroll']);
        self::assertArrayHasKey('XOF', $body['currencies'] ?? []);
        self::assertArrayHasKey('EUR', $body['currencies'] ?? []);
    }

    public function testUneNouvelleSocieteRecoitLePackDeSonPays(): void
    {
        $name = 'Filiale '.bin2hex(random_bytes(3));
        $this->request('POST', '/api/companies/create', ['name' => $name, 'countryCode' => 'ci']);
        $this->assertStatus(201);
        $created = $this->json() ?? [];
        self::assertSame('CI', $created['countryCode'], 'Code pays normalisé');
        self::assertSame('XOF', $created['currency'], 'Devise du pays par défaut');

        $this->em->clear();
        $company = $this->em->getRepository(Company::class)->findOneBy(['name' => $name]);
        self::assertInstanceOf(Company::class, $company);

        $codes = array_map(static fn (Account $a) => $a->getCode(), $this->em->getRepository(Account::class)->findBy(['company' => $company]));
        foreach (['411', '401', '4431', '4452', '422', '891'] as $code) {
            self::assertContains($code, $codes, "Compte {$code} du référentiel SYSCOHADA");
        }
        $label = $this->em->getRepository(Account::class)->findOneBy(['company' => $company, 'code' => '421'])?->getName();
        self::assertSame('Personnel, avances et acomptes', $label, 'Libellés dans la langue du pays');

        $sales = $this->em->getRepository(Journal::class)->findOneBy(['company' => $company, 'code' => 'VEN']);
        self::assertSame('701', $sales?->getDefaultAccount()?->getCode(), 'Compte par défaut du journal, résolu par rôle');

        $rates = array_map(static fn (Tax $t) => $t->getRate(), $this->em->getRepository(Tax::class)->findBy(['company' => $company]));
        self::assertContains(18.0, $rates);
        self::assertContains(9.0, $rates, 'Taux réduit ivoirien');

        if (self::hasModule('payroll')) {
            $policy = $this->em->getRepository(PayrollPolicy::class)->findOneBy(['company' => $company]);
            self::assertSame('CI', $policy?->getCountry(), 'Régime de paie du pays');
            self::assertGreaterThan(10, $policy?->getRules()->count());
        }
    }

    public function testUneSocieteSenegalaiseRecoitLePackDuSenegal(): void
    {
        $name = 'Dakar '.bin2hex(random_bytes(3));
        $this->request('POST', '/api/companies/create', ['name' => $name, 'countryCode' => 'SN', 'taxId' => '007654321 2G3']);
        $this->assertStatus(201);

        $this->em->clear();
        $company = $this->em->getRepository(Company::class)->findOneBy(['name' => $name]);
        self::assertSame('XOF', $company?->getCurrency());
        self::assertSame('NINEA', Localization::legal($company, 'taxId', 'fr', 'short'));

        $rates = array_map(static fn (Tax $t) => $t->getRate(), $this->em->getRepository(Tax::class)->findBy(['company' => $company]));
        self::assertContains(10.0, $rates, 'Taux tourisme sénégalais');
        self::assertNotContains(9.0, $rates, 'Pas de taux ivoirien');

        if (self::hasModule('payroll')) {
            $policy = $this->em->getRepository(PayrollPolicy::class)->findOneBy(['company' => $company]);
            self::assertSame('SN', $policy?->getCountry());
            self::assertNotNull($policy?->findRule('TRIMF'));
            self::assertNull($policy?->findRule('ITS'), 'Pas de rubrique ivoirienne');
        }

        $codes = array_map(static fn (Account $a) => $a->getCode(), $this->em->getRepository(Account::class)->findBy(['company' => $company]));
        self::assertContains('432', $codes, 'Caisse de retraite (IPRES) au plan');
    }

    /** Tous les États de l'OHADA disposant d'un pack reçoivent le SYSCOHADA et leur devise. */
    public function testLesPaysDeLOhadaSontProposes(): void
    {
        $this->request('GET', '/system/users/countries');
        $countries = array_column($this->json()['countries'] ?? [], null, 'code');
        $expected = ['BJ' => 'XOF', 'BF' => 'XOF', 'CM' => 'XAF', 'CF' => 'XAF', 'CG' => 'XAF', 'CI' => 'XOF', 'GA' => 'XAF', 'GN' => 'GNF', 'GW' => 'XOF', 'GQ' => 'XAF', 'ML' => 'XOF', 'NE' => 'XOF', 'CD' => 'CDF', 'SN' => 'XOF', 'TD' => 'XAF', 'TG' => 'XOF'];
        foreach ($expected as $code => $currency) {
            self::assertArrayHasKey($code, $countries, "Pack {$code}");
            self::assertSame($currency, $countries[$code]['currency'], "Devise de {$code}");
            self::assertSame('syscohada', $countries[$code]['framework'], "Référentiel de {$code}");
        }
        self::assertTrue($countries['CM']['payroll'], 'Paie camerounaise');

        $name = 'Douala '.bin2hex(random_bytes(3));
        $this->request('POST', '/api/companies/create', ['name' => $name, 'countryCode' => 'CM']);
        $this->assertStatus(201);
        $this->em->clear();
        $company = $this->em->getRepository(Company::class)->findOneBy(['name' => $name]);
        self::assertSame('XAF', $company?->getCurrency());
        self::assertSame('NIU', Localization::legal($company, 'taxId', 'fr', 'short'));
        $rates = array_map(static fn (Tax $t) => $t->getRate(), $this->em->getRepository(Tax::class)->findBy(['company' => $company]));
        self::assertContains(19.25, $rates, 'TVA 17,5 % + CAC');
        if (self::hasModule('payroll')) {
            self::assertSame('CM', $this->em->getRepository(PayrollPolicy::class)->findOneBy(['company' => $company])?->getCountry());
        }
    }

    public function testUnPaysOuUneDeviseInconnusSontRefuses(): void
    {
        $this->request('POST', '/api/companies/create', ['name' => 'X '.bin2hex(random_bytes(3)), 'countryCode' => 'ZZ', 'currency' => 'ABC']);
        $this->assertStatus(400);
        $violations = $this->json()['violations'] ?? [];
        self::assertArrayHasKey('countryCode', $violations);
        self::assertArrayHasKey('currency', $violations);
    }

    public function testLeFormulaireSocieteSAdapteAuPays(): void
    {
        $this->request('GET', '/api/modules/admin/views/form?resource=companies');
        $this->assertStatus(200);
        $fields = [];
        foreach ($this->json()['schema']['sections'] ?? [] as $section) {
            foreach ($section['fields'] ?? [] as $field) {
                $fields[$field['name']] = $field;
            }
        }

        self::assertArrayHasKey('CI', $fields['countryCode']['options'] ?? [], 'Pays proposés : ceux qui ont un pack');
        self::assertArrayHasKey('XOF', $fields['currency']['options'] ?? []);
        self::assertSame('XOF', array_key_first($fields['currency']['options']), 'Devise de la société en tête');
        self::assertSame('countryCode', $fields['taxId']['variants']['field'] ?? null);
        self::assertStringContainsString('NCC', (string) ($fields['taxId']['variants']['label']['CI'] ?? ''));
        self::assertStringContainsString('NINEA', (string) ($fields['taxId']['variants']['label']['SN'] ?? ''), 'Libellé sénégalais');
        self::assertArrayHasKey('SN', $fields['countryCode']['options']);
    }

    public function testLesComptesSontResolusParRole(): void
    {
        $company = (new Company())->setCountryCode('CI');
        self::assertSame('411', Localization::account($company, 'receivable'));
        self::assertSame('4431', Localization::account($company, 'vat_collected'));
        self::assertSame('6011', Localization::account($company, '6011'), 'Un numéro reste un numéro');
        self::assertSame('NCC', Localization::legal($company, 'taxId', 'fr', 'short'));
        self::assertSame(0, Localization::decimals('XOF'));
        self::assertSame(2, Localization::decimals('EUR'));
    }
}
