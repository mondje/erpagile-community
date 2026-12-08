<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Company;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Le scénario de démonstration se charge de bout en bout par l'API, et donne
 * une société cohérente : états équilibrés, ventes facturées, stock, paie.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class DemoLoadTest extends ApiTestCase
{
    public function testLeScenarioSeChargeEtLesEtatsSontCoherents(): void
    {
        $name = 'Démo test '.bin2hex(random_bytes(3));
        $tester = new CommandTester((new Application(self::$kernel))->find('erpagile:demo:load'));
        self::assertSame(0, $tester->execute(['--name' => $name, '--admin' => 'admin.tests@example.com', '--users' => true]), $tester->getDisplay());
        // Adresse suffixée si une démonstration précédente l'a déjà prise.
        self::assertMatchesRegularExpression('/Responsable RH\s+(rh[.a-z0-9]*@lagune-equipement\.demo)\s+Demo-/', $tester->getDisplay(), 'Comptes de démonstration affichés');
        preg_match('/Responsable RH\s+(\S+@lagune-equipement\.demo)/', $tester->getDisplay(), $rhEmail);

        $company = $this->em->getRepository(Company::class)->findOneBy(['name' => $name]);
        self::assertNotNull($company);
        $q = 'companyId='.$company->getId();

        $this->request('GET', '/api/accounting/invoices?limit=100&'.$q);
        $invoices = $this->json()['data'];
        self::assertGreaterThanOrEqual(8, count($invoices));
        self::assertContains('paid', array_column($invoices, 'status'));

        $year = date('Y');
        foreach (['balance-sheet?to='.$year.'-12-31', 'income-statement?from='.$year.'-01-01&to='.$year.'-12-31'] as $report) {
            $this->request('GET', "/api/accounting/reports/{$report}&{$q}");
            $this->assertStatus(200);
            foreach ($this->json()['checks'] as $check) {
                self::assertTrue($check['ok'], $report.' : '.$check['label']);
            }
        }

        if (self::hasModule('payroll')) {
            $this->request('GET', '/api/payroll/runs?'.$q);
            $runs = $this->json()['data'];
            self::assertCount(3, $runs, 'Trois mois de paie');
            self::assertSame(['validated'], array_values(array_unique(array_column($runs, 'status'))));

            // Dernier mois : congé payé du magasinier, solde de tout compte du livreur licencié.
            usort($runs, static fn (array $a, array $b) => strcmp($a['periodStart'], $b['periodStart']));
            $this->request('GET', '/api/payroll/payslips?limit=50&runId='.end($runs)['id'].'&'.$q);
            $lines = [];
            foreach ($this->json()['data'] as $slip) {
                $this->request('GET', '/api/payroll/payslips/'.$slip['id'].'?'.$q);
                foreach ($this->json()['lines'] as $line) {
                    $lines[$slip['employeeName']][$line['code']] = (float) $line['amount'];
                }
            }
            self::assertGreaterThan(-$lines['Yves Gnagne']['LEAVE_ABSENCE'], $lines['Yves Gnagne']['LEAVE_PAY'], 'Allocation sur la moyenne (heures supplémentaires incluses)');
            foreach (['EXIT_NOTICE_PAY', 'SEVERANCE', 'LEAVE_SETTLEMENT_PAY'] as $code) {
                self::assertGreaterThan(0, $lines['Moussa Ouattara'][$code] ?? 0, $code);
            }

            $end = (new \DateTimeImmutable('last day of last month'))->format('Y-m-d');
            $this->request('GET', "/api/payroll/reports/leave-provision?to={$end}&".$q);
            self::assertTrue($this->json()['checks'][0]['ok'], 'Provision comptabilisée');
        }

        // Organigramme : le directeur général en tête, son équipe en dessous.
        $this->request('GET', '/api/hr/employees/org-chart?'.$q);
        $nodes = array_column($this->json()['nodes'], null, 'name');
        self::assertNull($nodes['Koffi N\'Dri']['managerId']);
        foreach (['Adjoua Brou', 'Ibrahim Traoré', 'Yves Gnagne', 'Awa Coulibaly'] as $member) {
            self::assertSame($nodes['Koffi N\'Dri']['id'], $nodes[$member]['managerId'], $member);
        }
        self::assertSame('Comptabilité et finances', $nodes['Adjoua Brou']['department']['name']);
        self::assertArrayNotHasKey('Moussa Ouattara', $nodes, 'Le salarié sorti n\'y figure plus');

        // Droits fins : la responsable RH, en lecture, approuve la demande en attente.
        $rh = $this->em->getRepository(\App\Entity\User::class)->findOneBy(['email' => $rhEmail[1]]);
        self::assertNotNull($rh);
        $this->request('GET', '/api/hr/leaves?limit=50&'.$q);
        $pending = array_values(array_filter($this->json()['data'], static fn (array $l) => 'submitted' === $l['status']))[0]['id'];
        $this->requestAs($this->tokenFor($rh), 'POST', "/api/hr/leaves/{$pending}/approve", ['companyId' => (string) $company->getId()]);
        self::assertSame(200, $this->status(), 'Approbation par droit fin');
        $this->requestAs($this->tokenFor($rh), 'POST', '/api/hr/jobs/create', ['companyId' => (string) $company->getId(), 'title' => 'Poste test']);
        self::assertSame(403, $this->status(), 'Lecture seule pour le reste');

        if (self::hasModule('hotel')) {
            // Hôtel : arrivée du jour, deux clients en séjour, un départ réglé, l'étage à jour.
            $this->request('GET', '/api/hotel/reservations?limit=50&'.$q);
            $stays = array_column($this->json()['data'], null, 'guestName');
            self::assertSame('checked_out', $stays['Koffi Yao']['status']);
            self::assertEquals(0, $stays['Koffi Yao']['balance']);
            self::assertSame('checked_in', $stays['Michel Bamba']['status']);
            self::assertGreaterThan(0, $stays['Michel Bamba']['balance'], 'Solde à encaisser au départ');
            self::assertSame('checked_in', $stays['Jean-Marc Kouassi']['status']);
            self::assertSame('confirmed', $stays['Fatou Diallo']['status']);
            self::assertSame('tentative', $stays['Grace Aka']['status']);
            self::assertEquals(70000, $stays['Grace Aka']['averageRate'], 'Haute saison');
            $this->request('GET', '/api/hotel/rooms?limit=50&'.$q);
            $rooms = array_column($this->json()['data'], 'housekeepingStatus', 'number');
            self::assertSame('dirty', $rooms['101'], 'Chambre libérée ce matin');
            self::assertSame('out_of_order', $rooms['104']);
            $this->request('GET', '/api/hotel/dashboard?'.$q);
            self::assertEquals(25.0, $this->json()['occupancyToday'], '2 chambres occupées sur 8');
        }

        if (self::hasModule('hotel') && self::hasModule('restaurant')) {
            // Restaurant : service en cours, addition remise, déjeuner porté sur la chambre de M. Kouassi.
            $this->request('GET', '/api/restaurant/orders?today=true&limit=50&'.$q);
            $today = array_count_values(array_column($this->json()['data'], 'status'));
            self::assertSame(2, $today['paid'] ?? 0, 'Deux commandes réglées ce midi');
            self::assertSame(2, $today['open'] ?? 0, 'Deux tables en cours');
            self::assertSame(1, $today['billed'] ?? 0, 'Une addition remise');
            self::assertSame(1, $today['charged'] ?? 0, 'Un repas porté sur la chambre');
            $kouassi = $stays['Jean-Marc Kouassi']['id'];
            $this->request('GET', "/api/hotel/reservations/{$kouassi}?".$q);
            self::assertNotEmpty(array_filter($this->json()['charges'], static fn (array $c): bool => str_starts_with($c['description'], 'Restaurant')), 'Ligne du restaurant au folio');
            $this->request('GET', '/api/restaurant/kitchen/board?'.$q);
            self::assertNotEmpty($this->json()['tickets'], 'Plats en cuisine');
        }

        if (self::hasModule('restaurant') && self::hasModule('retail') && self::hasModule('ticketing') && self::hasModule('pharmacy')) {
            // Caisse : une session par jour de service passé, celle d'hier à comptabiliser, celle du jour
            // ouverte ; quatre caisses tournent chaque jour (restaurant, boutique, billetterie, pharmacie).
            $this->request('GET', '/api/pos/sessions?limit=100&'.$q);
            $sessions = array_count_values(array_column($this->json()['data'], 'status'));
            self::assertSame(4, $sessions['open'] ?? 0);
            if ((int) date('z') >= 13) {
                self::assertSame(4, $sessions['closed'] ?? 0, 'Sessions d\'hier à comptabiliser');
                self::assertSame(48, $sessions['posted'] ?? 0);
                $this->request('GET', '/api/restaurant/dashboard?'.$q);
                self::assertGreaterThan(0, $this->json()['revenueMonth']);
                self::assertNotEmpty($this->json()['topItems']);
            }
            $this->request('GET', '/api/restaurant/bookings?today=true&'.$q);
            self::assertCount(2, $this->json()['data'], 'Deux réservations ce soir');
        }

        if (self::hasModule('retail')) {
            // Point de vente : tickets du jour à tous les stades, articles lus par code-barres et balance, retour d'hier.
            $this->request('GET', '/api/retail/sales?today=true&limit=50&'.$q);
            $tickets = array_count_values(array_column($this->json()['data'], 'status'));
            self::assertSame(3, $tickets['paid'] ?? 0, 'Trois tickets réglés');
            self::assertSame(1, $tickets['held'] ?? 0, 'Un ticket en attente');
            self::assertSame(1, $tickets['open'] ?? 0, 'Un ticket en cours à la caisse');
            $this->request('GET', '/api/retail/checkout/lookup?code=6190001000018&'.$q);
            self::assertSame('Riz parfumé 5 kg', $this->json()['product']['name']);
            self::assertLessThan(40, $this->json()['product']['stock'], 'Ventes sorties du stock');
            $this->request('GET', '/api/retail/checkout/lookup?code=2000101015000&'.$q);
            self::assertSame('Tomates fraîches', $this->json()['product']['name']);
            self::assertEquals(1.5, $this->json()['quantity'], 'Étiquette de balance du guide');
            $this->request('GET', '/api/retail/checkout/lookup?code=6190002000116&'.$q);
            self::assertEquals(6, $this->json()['quantity'], 'Pack de 6 du guide');
            if ((int) date('z') >= 1) {
                $this->request('GET', '/api/retail/returns?'.$q);
                self::assertCount(1, $this->json()['data'], 'Ampoule rendue hier');
            }
            $this->request('GET', '/api/retail/dashboard?'.$q);
            self::assertEquals(3, $this->json()['salesToday']);
        }

        if (self::hasModule('hotel') && self::hasModule('ticketing')) {
            // Loisirs : ventes et entrées du jour, refus au contrôle, billets sur la chambre, groupe accueilli.
            $this->request('GET', '/api/ticketing/orders?today=true&limit=50&'.$q);
            $sales = array_count_values(array_column($this->json()['data'], 'status'));
            self::assertGreaterThanOrEqual(5, $sales['paid'] ?? 0, 'Ventes réglées du jour, groupe compris');
            self::assertSame(1, $sales['open'] ?? 0, 'Une vente en cours au guichet');
            self::assertSame(1, $sales['charged'] ?? 0, 'Billets portés sur la chambre');
            $this->request('GET', "/api/hotel/reservations/{$kouassi}?".$q);
            self::assertNotEmpty(array_filter($this->json()['charges'], static fn (array $c): bool => 'leisure' === $c['category']), 'Loisirs au folio');
            $this->request('GET', '/api/ticketing/scans?today=true&refused=true&'.$q);
            self::assertEqualsCanonicalizing(['already_used', 'passback', 'unknown'], array_column($this->json()['data'], 'reasonCode'));
            $this->request('GET', '/api/ticketing/bookings?limit=50&'.$q);
            $groups = array_column($this->json()['data'], 'status', 'organisation');
            self::assertSame('arrived', $groups['École primaire Les Cocotiers'] ?? null, 'Groupe accueilli ce matin, acompte déduit');
            self::assertSame('requested', $groups['Anniversaire de Léa'] ?? null);
            $this->request('GET', '/api/ticketing/dashboard?'.$q);
            self::assertGreaterThan(30, $this->json()['entriesToday'], 'Entrées du jour, groupe compris');
            self::assertSame(3, $this->json()['refusedToday']);
        }

        if (self::hasModule('pharmacy')) {
            // Pharmacie : délivrances du jour, ordonnances à délivrer, alertes, codes du guide, créances.
            $this->request('GET', '/api/pharmacy/sales?today=true&limit=50&'.$q);
            $dispensed = array_count_values(array_column($this->json()['data'], 'status'));
            self::assertSame(3, $dispensed['paid'] ?? 0, 'Trois délivrances réglées aujourd\'hui');
            self::assertSame(1, $dispensed['open'] ?? 0, 'Une délivrance en cours au comptoir');
            $this->request('GET', '/api/pharmacy/prescriptions?pending=true&'.$q);
            self::assertCount(2, $this->json()['data'], 'Deux ordonnances à délivrer');
            $this->request('GET', '/api/pharmacy/counter/lookup?code=6191000000016&'.$q);
            self::assertSame('Paracétamol 500 mg', $this->json()['name']);
            self::assertSame('PA2410', $this->json()['lots'][0]['lotNumber'] ?? null, 'Lot qui périme le premier proposé d\'abord');
            $this->request('GET', '/api/pharmacy/counter/lookup?code=6191000000030&'.$q);
            self::assertSame('Amoxicilline 1 g', $this->json()['name']);
            self::assertTrue($this->json()['prescriptionRequired']);
            $this->request('GET', '/api/pharmacy/lots?state=expired&'.$q);
            self::assertSame(['ST2406'], array_column($this->json()['data'], 'lotNumber'), 'Lot de sirop périmé');
            $this->request('GET', '/api/pharmacy/medicines?lowStock=true&'.$q);
            self::assertContains('Amlodipine 5 mg', array_column($this->json()['data'], 'name'));
            $this->request('GET', '/api/pharmacy/replenishment/proposals?'.$q);
            $amlodipine = array_values(array_filter($this->json()['data'], static fn (array $r): bool => 'Amlodipine 5 mg' === $r['name']))[0] ?? null;
            self::assertNotNull($amlodipine, 'À recommander');
            self::assertEquals(20, $amlodipine['onOrder'], 'Commande au grossiste en cours, à réceptionner');
            $this->request('GET', '/api/pharmacy/dashboard?'.$q);
            self::assertGreaterThan(0, $this->json()['claimsOutstanding']);
            self::assertGreaterThanOrEqual(1, $this->json()['nearExpiryLots']);
            if ((int) date('z') >= 11) {
                $this->request('GET', '/api/pharmacy/claims?status=paid&'.$q);
                self::assertNotEmpty($this->json()['data'], 'Créances anciennes payées');
            }
        }

        if (self::hasModule('estate')) {
            // Immobilier : ce que le guide fait voir.
            $this->request('GET', '/api/estate/rent-calls?overdue=true&limit=100&'.$q);
            $late = [];
            foreach ($this->json()['data'] as $call) {
                $late[$call['tenantName']] = ($late[$call['tenantName']] ?? 0) + 1;
            }
            self::assertSame(2, $late['Diallo Moussa'] ?? 0, 'Deux loyers impayés');
            self::assertSame(1, $late['Ouattara Seydou'] ?? 0, 'Loyer réglé à moitié');
            self::assertSame(1, $late['Yéo Fatou'] ?? 0, 'Loyer de la villa en retard');
            self::assertCount(3, $late, 'Trois locataires en retard, pas d\'autre');
            $this->request('GET', '/api/estate/units?occupancy=vacant&'.$q);
            self::assertEqualsCanonicalizing(['B2', 'M2'], array_column($this->json()['data'], 'reference'));
            $this->request('GET', '/api/estate/leases?endingSoon=true&'.$q);
            self::assertSame(['Bamba Mariam'], array_column($this->json()['data'], 'tenantName'));
            $this->request('GET', '/api/estate/leases?status=draft&'.$q);
            self::assertSame(['Ets Soro Distribution'], array_column($this->json()['data'], 'tenantName'));
            $this->request('GET', '/api/estate/owner-statements?'.$q);
            self::assertEqualsCanonicalizing(['Kouamé Adjoua' => 'paid', 'SCI Les Cocotiers' => 'validated', 'Traoré Ibrahim' => 'draft'], array_column($this->json()['data'], 'status', 'ownerName'));
            $this->request('GET', '/api/estate/dashboard?'.$q);
            self::assertSame(10, (int) $this->json()['units']);
            self::assertSame(8, (int) $this->json()['occupied']);

            // Transaction : villa sous offre (offre de Koffi Jean-Marc), duplex en vente
            // avec une offre en attente, terrain vendu (honoraires 5 %), appartement en brouillon.
            $this->request('GET', '/api/estate/mandates?limit=50&'.$q);
            $mandates = array_column($this->json()['data'], null, 'title');
            self::assertSame('under_offer', $mandates['Villa 6 pièces avec piscine, Riviera Golf']['status']);
            self::assertEquals(178000000, $mandates['Villa 6 pièces avec piscine, Riviera Golf']['acceptedAmount']);
            self::assertSame(3, $mandates['Villa 6 pièces avec piscine, Riviera Golf']['visitsCount']);
            self::assertSame('active', $mandates['Duplex 4 pièces, Marcory Zone 4']['status']);
            self::assertEquals(88000000, $mandates['Duplex 4 pièces, Marcory Zone 4']['bestOffer']);
            self::assertSame('sold', $mandates['Terrain de 600 m² viabilisé, Bingerville']['status']);
            self::assertEquals(1425000, $mandates['Terrain de 600 m² viabilisé, Bingerville']['commissionAmount']);
            self::assertSame('Diabaté Clarisse', $mandates['Terrain de 600 m² viabilisé, Bingerville']['buyerName']);
            self::assertSame('draft', $mandates['Appartement 3 pièces, Angré 8e tranche']['status']);
            $this->request('GET', '/api/estate/buyers?matchMandate='.$mandates['Villa 6 pièces avec piscine, Riviera Golf']['id'].'&'.$q);
            self::assertEqualsCanonicalizing(['Koffi Jean-Marc', 'Kouadio Estelle'], array_column($this->json()['data'], 'name'));
            $this->request('GET', '/api/estate/visits?upcoming=true&'.$q);
            self::assertCount(3, $this->json()['data'], 'Visites à venir : aujourd\'hui, demain, dans 3 jours');

            // Syndic : provision réglée par 5 copropriétaires sur 8, pompe en retard pour Gnagne et Doumbia.
            $this->request('GET', '/api/estate/condominiums?'.$q);
            $condo = $this->json()['data'][0];
            self::assertSame('Résidence Les Flamboyants', $condo['name']);
            self::assertSame(1000, $condo['totalShares']);
            self::assertEquals(3000000, $condo['provisionAmount']);
            $this->request('GET', '/api/estate/fund-calls?overdue=true&'.$q);
            $late = $this->json()['data'];
            self::assertCount(1, $late);
            $this->request('GET', '/api/estate/fund-calls/'.$late[0]['id'].'?'.$q);
            $unpaid = array_column(array_filter($this->json()['sharesList'], static fn (array $s) => $s['balance'] > 0), 'ownerName');
            self::assertEqualsCanonicalizing(['Gnagne Éric', 'Doumbia Salif', 'Kouamé Adjoua'], $unpaid);
            $this->request('GET', '/api/estate/meetings?'.$q);
            self::assertEqualsCanonicalizing(['held', 'convened'], array_column($this->json()['data'], 'status'));

            // Promotion : Jardins d'Ébène 12 lots (1 vendu, 2 réservés, 1 témoin bloqué), Cissé en retard.
            $this->request('GET', '/api/estate/programs?'.$q);
            $programs = array_column($this->json()['data'], null, 'name');
            $ebene = $programs['Résidence Les Jardins d\'Ébène'];
            self::assertSame(12, $ebene['lotsCount']);
            self::assertSame(1, $ebene['soldCount']);
            self::assertSame(2, $ebene['reservedCount']);
            self::assertSame(8, $ebene['availableCount']);
            self::assertSame(6, $programs['Villas Akwaba']['availableCount']);
            $this->request('GET', '/api/estate/reservations?overdue=true&'.$q);
            self::assertSame(['Cissé Aminata'], array_column($this->json()['data'], 'buyerName'));
            $this->request('GET', '/api/estate/reservations?status=deed_signed&'.$q);
            self::assertSame(['Yao Serge'], array_column($this->json()['data'], 'buyerName'));
        }

        // Banque : relevé des règlements passés en banque, rapproché sauf les frais.
        $this->request('GET', '/api/accounting/bank-accounts/treasury?'.$q);
        $sgci = array_column($this->json()['data'], null, 'name')['Compte courant SGCI'];
        self::assertGreaterThan(0, $sgci['bookBalance']);
        $this->request('GET', "/api/accounting/bank-statements/{$sgci['statementId']}/reconciliation?".$q);
        $statement = $this->json()['statement'];
        self::assertEqualsWithDelta(0, $statement['difference'], 0.001);
        $open = array_column(array_filter($statement['lineList'], static fn (array $l) => 'unmatched' === $l['status']), 'label');
        self::assertContains('AGIOS TRIMESTRIELS', $open);
        self::assertContains('FRAIS DE TENUE DE COMPTE', $open);
        self::assertGreaterThan(3, $statement['linesCount'] - $statement['unmatchedCount'], 'Règlements rapprochés automatiquement');

        // Analytique : ventes d'équipements et prestations ventilées ; budget annuel comparé au réalisé.
        $year = date('Y');
        $this->request('GET', "/api/accounting/reports/analytic?from={$year}-01-01&to={$year}-12-31&".$q);
        $this->assertStatus(200);
        $byCode = [];
        foreach ($this->json()['sections'] as $section) {
            foreach ($section['rows'] as $row) {
                if ('line' === $row['kind']) {
                    $byCode[$row['cells']['code']] = $row['cells'];
                }
            }
        }
        self::assertEqualsWithDelta(5200000, $byCode['SERV']['income'] ?? 0, 0.01, 'Quatre factures de prestations');
        self::assertGreaterThan(0, $byCode['EQUIP']['income'] ?? 0, 'Ventes d\'équipements');
        $this->request('GET', '/api/accounting/reports/budgets?to='.date('Y-m-d').'&'.$q);
        $this->assertStatus(200);
        $budget = $this->json();
        $section = array_values(array_filter($budget['sections'], static fn (array $s) => str_starts_with($s['title'], 'Budget annuel '.$year)));
        self::assertNotEmpty($section);
        self::assertCount(5, end($section)['rows'], 'Quatre lignes et le total');
        self::assertStringContainsString('Budget : 4 lignes', $tester->getDisplay());

        // Facturation récurrente (guide de la comptabilité) : l'infogérance a émis ses deux factures mensuelles.
        self::assertStringContainsString('Facturation récurrente : 3 contrats, 2 factures émises', $tester->getDisplay());
        $this->request('GET', '/api/accounting/recurring-invoices?'.$q.'&search='.rawurlencode('Infogérance'));
        $contract = $this->json()['data'][0];
        self::assertSame('active', $contract['status']);
        self::assertSame(2, $contract['occurrences']);
        $this->request('GET', '/api/accounting/recurring-invoices?'.$q.'&status=draft');
        self::assertSame('Hébergement du site web', $this->json()['data'][0]['name']);

        // Discussion : canal des ventes, canal privé de la direction, conversation directe.
        self::assertStringContainsString('Discussion : 3 conversations, 9 messages', $tester->getDisplay());
        $this->request('GET', '/api/discuss/channels');
        $this->assertStatus(200);
        $byKind = [];
        foreach ($this->json() as $channel) {
            $byKind[$channel['kind']][] = $channel;
        }
        $ventes = array_values(array_filter($byKind['public'] ?? [], static fn (array $c) => str_starts_with($c['name'], 'ventes')));
        self::assertNotEmpty($ventes, 'Canal « ventes »');
        $ventes = end($ventes);
        self::assertSame(2, $ventes['unread'], 'Deux messages écrits après celui de l\'administrateur');
        self::assertSame(0, $ventes['mentions']);
        $this->request('GET', "/api/discuss/channels/{$ventes['id']}/messages");
        $comments = array_values(array_filter($this->json()['data'], static fn (array $m) => 'comment' === $m['kind']));
        self::assertCount(4, $comments);
        self::assertStringContainsString('@Ibrahim Traoré', $comments[1]['body'], 'Mention écrite avec le nom de la personne');
        self::assertSame('🎉', $comments[0]['reactions'][0]['emoji']);
        self::assertLessThan(strtotime($comments[3]['createdAt']), strtotime($comments[0]['createdAt']), 'Messages remis dans l\'ordre, aux heures passées');
        self::assertLessThan(time() - 3600, strtotime($comments[0]['createdAt']));
        $direction = array_values(array_filter($byKind['private'] ?? [], static fn (array $c) => str_starts_with($c['name'], 'direction')));
        self::assertNotEmpty($direction);
        self::assertSame(1, end($direction)['mentions'], 'Mentionné par la responsable RH');
        self::assertNotEmpty(array_filter($byKind['direct'] ?? [], static fn (array $c) => 'Ibrahim Traoré' === $c['name']));

        // Agenda : semaine de l'équipe, visite liée à la fiche du client, réponses.
        self::assertStringContainsString('Agenda : 8 événements', $tester->getDisplay());
        $monday = new \DateTimeImmutable('monday this week', new \DateTimeZone('Africa/Abidjan'));
        $this->request('GET', '/api/agenda/events?from='.urlencode($monday->format(\DATE_ATOM)).'&to='.urlencode($monday->modify('+7 days')->format(\DATE_ATOM)));
        $this->assertStatus(200);
        $week = $this->json()['data'];
        $byTitle = [];
        foreach ($week as $event) {
            $byTitle[$event['title']][] = $event;
        }
        // Par événement : la base de test peut garder une démonstration précédente.
        $occurrences = array_count_values(array_column($byTitle['Point du matin, service technique'] ?? [], 'id'));
        self::assertNotEmpty($occurrences);
        self::assertSame([5], array_values(array_unique($occurrences)), 'Du lundi au vendredi');
        $visit = $byTitle['Visite de la Banque Atlantique'][0];
        self::assertStringStartsWith('/crm/customers/', $visit['record']['route']);
        self::assertSame('accepted', $visit['myStatus']);
        self::assertSame('Ibrahim Traoré', $visit['organizer']['name']);
        self::assertSame('tentative', $byTitle['Entretiens : techniciens frigoristes'][0]['myStatus']);
        self::assertSame('private', $byTitle['Rendez-vous personnel'][0]['privacy']);

        if (self::hasModule('manufacturing')) {
            // Fabrication : bureaux montés à l'atelier, un ordre terminé, un bloqué par les piètements.
            self::assertStringContainsString('Fabrication : 1 nomenclature, 4 ordres', $tester->getDisplay());
            $this->request('GET', '/api/manufacturing/boms?limit=10&'.$q);
            $bom = $this->json()['data'][0];
            self::assertEqualsWithDelta(69250, $bom['unitCost'], 0.01, '38 000 + 22 000 + 1 500 + 2 500 × 1,1 + 5 000 d\'opérations');
            $this->request('GET', '/api/manufacturing/dashboard?'.$q);
            $dashboard = $this->json();
            self::assertSame(1.0, (float) $dashboard['late']);
            self::assertSame(1.0, (float) $dashboard['blocked']);
            self::assertSame(4.0, (float) $dashboard['producedMonth']);
        }

        if (self::hasModule('helpdesk')) {
            // Service client : tickets à tous les stades, anciens ouverts en retard.
            self::assertStringContainsString('Service client : 9 tickets', $tester->getDisplay());
            $this->request('GET', '/api/helpdesk/tickets?late=true&limit=50&'.$q);
            $this->assertStatus(200);
            $late = array_column($this->json()['data'], 'subject');
            self::assertContains('L\'imprimante réseau n\'imprime plus en recto verso', $late);
            self::assertContains('Facture de mars : montant de TVA contesté', $late, 'Réponse attendue sous 4 h, reçu il y a 7 h');
            self::assertNotContains('Ordinateur portable qui ne démarre plus', $late);
            $this->request('GET', '/api/helpdesk/dashboard?'.$q);
            self::assertSame(4.3, (float) $this->json()['satisfaction']);
        }

        if (self::hasModule('maintenance')) {
            // Maintenance : chariot à l'arrêt, trois interventions en retard, filtres de la climatisation dus.
            self::assertStringContainsString('Maintenance : 7 équipements, 8 interventions, 5 plans (1 entretien préparé)', $tester->getDisplay());
            $this->request('GET', '/api/maintenance/dashboard?'.$q);
            $dashboard = $this->json();
            self::assertSame(1.0, (float) $dashboard['stopped']);
            self::assertSame(3.0, (float) $dashboard['late']);
            self::assertSame(1.0, (float) $dashboard['due']);
            self::assertEqualsWithDelta(85.7, (float) $dashboard['availability'], 0.01, '6 équipements en service sur 7');
            $this->request('GET', '/api/maintenance/plans?limit=50&'.$q);
            $plans = [];
            foreach ($this->json()['data'] as $plan) {
                $plans[$plan['equipment']['label'].' / '.$plan['name']] = $plan;
            }
            self::assertSame(1400.0, (float) $plans['VEH-01 · Pick-up de livraison / Vidange et filtre à huile']['meterRemaining']);
            self::assertSame(10.0, (float) $plans['GE-01 · Groupe électrogène 60 kVA / Entretien des 250 heures']['meterRemaining']);
            self::assertTrue($plans['CLIM-01 · Climatiseur de la salle des serveurs / Nettoyage des filtres et contrôle du gaz']['due']);
            $this->request('GET', '/api/maintenance/requests?status=done&limit=50&'.$q);
            $done = array_column($this->json()['data'], 'totalCost', 'subject');
            self::assertEqualsWithDelta(18000, (float) $done['Courroie d\'alternateur qui siffle au démarrage'], 0.01, 'Courroie à 8 000 + 10 000 de main-d\'œuvre');
        }

        // Une seconde fois sous le même nom : refusé, rien n'est dupliqué.
        self::assertSame(1, $tester->execute(['--name' => $name, '--admin' => 'admin.tests@example.com']), $tester->getDisplay());
    }
}
