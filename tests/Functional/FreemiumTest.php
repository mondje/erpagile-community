<?php

declare(strict_types=1);

namespace App\Tests\Functional;

/**
 * Offres des modules : Stock, Achats et Projets gratuits ; RH, CRM et
 * Comptabilité freemium (seules leurs applications premium passent en lecture
 * seule après l'essai) ; Paie entièrement payante.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class FreemiumTest extends ApiTestCase
{
    private function endTrial(string $code): void
    {
        $db = $this->em->getConnection();
        $db->executeStatement('DELETE FROM instance_settings WHERE setting_key = ?', ['trial_started:'.$code]);
        $db->executeStatement('INSERT INTO instance_settings (setting_key, setting_value, updated_at) VALUES (?, ?, NOW())', ['trial_started:'.$code, (new \DateTimeImmutable('-40 days'))->format('Y-m-d')]);
    }

    /** @return array<string, array<string, mixed>> */
    private function licenses(): array
    {
        $this->request('GET', '/api/licenses');
        $this->assertStatus(200);

        return array_column($this->json()['data'], null, 'module');
    }

    public function testLesOffresDesModules(): void
    {
        $licenses = $this->licenses();
        foreach (['inventory', 'purchase', 'project', 'admin'] as $free) {
            self::assertArrayNotHasKey($free, $licenses, $free.' est gratuit : aucune licence');
        }
        foreach (['hr', 'crm', 'accounting'] as $freemium) {
            self::assertSame('freemium', $licenses[$freemium]['edition'], $freemium);
            self::assertNotEmpty($licenses[$freemium]['premiumApps'], $freemium.' : applications premium déclarées');
        }
        if (self::hasModule('payroll')) {
            self::assertSame('subscription', $licenses['payroll']['edition']);
            self::assertSame([], $licenses['payroll']['premiumApps']);
        }
        self::assertSame(['recruitment', 'expenses', 'attendances'], array_column($licenses['hr']['premiumApps'], 'code'));
        self::assertSame('Recruitment', $licenses['hr']['premiumApps'][0]['label'], 'Libellé dans la langue de la requête');
        self::assertSame('trial', $licenses['hr']['state']);
    }

    public function testApresLEssaiSeulesLesApplicationsPremiumSontLimitees(): void
    {
        $this->endTrial('hr');
        self::assertSame('missing', $this->licenses()['hr']['state']);
        $uid = bin2hex(random_bytes(3));

        // Applications gratuites du module : écriture permise.
        $this->request('POST', '/api/hr/employees/create', ['firstName' => 'Libre', 'lastName' => $uid, 'contractType' => 'permanent']);
        $this->assertStatus(201, 'Employés restent gratuits');

        // Application premium : lecture permise, écriture refusée en 402 avec un message clair.
        $this->request('GET', '/api/hr/jobs');
        $this->assertStatus(200, 'Lecture toujours permise');
        $this->request('POST', '/api/hr/jobs/create', ['title' => 'Poste '.$uid]);
        $this->assertStatus(402);
        self::assertStringContainsString('"Recruitment" is part of this module\'s Premium plan', $this->json()['error']);
        self::assertSame('hr', $this->json()['license']['module']);
        $this->request('POST', '/api/hr/expenses/create', ['title' => 'Taxi']);
        $this->assertStatus(402, 'Notes de frais : premium');
    }

    public function testUnModulePremiumEstEntierementEnLectureSeuleApresLEssai(): void
    {
        $this->requireModules('payroll');

        $this->endTrial('payroll');
        $this->request('POST', '/api/payroll/settings/create', ['name' => 'Régime test']);
        $this->assertStatus(402);
        self::assertStringContainsString('free trial of this module ended', $this->json()['error']);
    }

    public function testUnModuleGratuitNEstJamaisLimite(): void
    {
        $this->endTrial('project');
        $this->request('POST', '/api/project/projects/create', ['name' => 'Projet libre '.bin2hex(random_bytes(3))]);
        $this->assertStatus(201);
    }
}
