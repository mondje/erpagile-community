<?php

declare(strict_types=1);

namespace App\Tests\Functional\Accounting;

use App\Tests\Functional\ApiTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Banque : compte bancaire relié au journal, relevé importé (CSV), lignes
 * déjà importées ignorées, rapprochement automatique, propositions,
 * rapprochement de plusieurs écritures, écriture des frais depuis le relevé,
 * clôture, trésorerie.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class BankReconciliationTest extends ApiTestCase
{
    private string $uid;

    /** Compte de banque propre au test : les écritures d'autres tests ne s'y mêlent pas. */
    private string $ledger = '';

    /** @var array<string, string> code du compte => identifiant */
    private array $accounts = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->uid = bin2hex(random_bytes(3));
        $this->request('GET', '/api/accounting/accounts?limit=1000');
        foreach ($this->json()['data'] as $account) {
            $this->accounts[(string) $account['code']] = $account['id'];
        }
    }

    private function account(string $prefix): string
    {
        foreach ($this->accounts as $code => $id) {
            if (str_starts_with((string) $code, $prefix)) {
                return $id;
            }
        }
        self::fail("Aucun compte {$prefix}");
    }

    /** Journal de banque dédié au test, avec son propre compte par défaut. */
    private function bankJournal(): string
    {
        $this->ledger = $this->post('/api/accounting/accounts/create', ['code' => '521'.random_int(100000, 999999), 'name' => 'Banque '.$this->uid, 'type' => 'asset'], 201)['id'];
        $journal = $this->post('/api/accounting/journals/create', ['code' => 'B'.strtoupper(substr($this->uid, 0, 4)), 'name' => 'Banque '.$this->uid, 'type' => 'bank', 'defaultAccountId' => $this->ledger], 201);

        return $journal['id'];
    }

    /** Écriture validée au journal de la banque : montant positif = encaissement. */
    private function bankEntry(string $journal, string $date, string $label, float $amount, string $counterpart): string
    {
        $entry = $this->post('/api/accounting/entries/create', ['journalId' => $journal, 'entryDate' => $date, 'label' => $label], 201);
        $this->post("/api/accounting/entries/{$entry['id']}/lines", ['accountId' => $this->ledger, 'label' => $label, 'debit' => max($amount, 0), 'credit' => max(-$amount, 0)], 201);
        $this->post("/api/accounting/entries/{$entry['id']}/lines", ['accountId' => $counterpart, 'label' => $label, 'debit' => max(-$amount, 0), 'credit' => max($amount, 0)], 201);
        $this->post("/api/accounting/entries/{$entry['id']}/post", []);

        return $entry['id'];
    }

    /** @return array<string, mixed> */
    private function post(string $uri, array $payload, int $status = 200): array
    {
        $this->request('POST', $uri, $payload);
        $this->assertStatus($status, $uri);

        return $this->json();
    }

    private function upload(string $statement, string $content, string $name = 'releve.csv'): array
    {
        $path = tempnam(sys_get_temp_dir(), 'rb');
        file_put_contents($path, $content);
        $this->client->request('POST', "/api/accounting/bank-statements/{$statement}/import", files: ['file' => new UploadedFile($path, $name, 'text/csv', null, true)], server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->tokenFor($this->admin), 'HTTP_ACCEPT_LANGUAGE' => 'fr']);
        $this->assertStatus(200, 'import');

        return $this->json();
    }

    public function testReleveImporteRapprocheEtCloture(): void
    {
        $journal = $this->bankJournal();
        $customers = $this->account('411');
        $suppliers = $this->account('401');
        $this->bankEntry($journal, '2026-03-02', "Règlement client ABC {$this->uid}", 150000, $customers);
        $this->bankEntry($journal, '2026-04-10', "Règlement client tardif {$this->uid}", 150000, $customers);
        $this->bankEntry($journal, '2026-03-03', "Paiement fournisseur CHQ 1234 {$this->uid}", -80000, $suppliers);
        // Une remise de deux règlements, encaissée en une seule ligne par la banque.
        $this->bankEntry($journal, '2026-03-05', "Règlement Kouassi {$this->uid}", 40000, $customers);
        $this->bankEntry($journal, '2026-03-05', "Règlement Traoré {$this->uid}", 35000.5, $customers);

        $bank = $this->post('/api/accounting/bank-accounts/create', ['name' => "SGCI {$this->uid}", 'bankName' => 'Société Générale', 'journalId' => $journal], 201);
        self::assertSame('XOF', $bank['currency'], 'Devise de la société');
        // Un journal d'achats n'est pas un journal de trésorerie.
        $this->request('GET', '/api/accounting/journals?type=purchase&limit=1');
        $purchase = $this->json()['data'][0]['id'];
        $this->request('POST', '/api/accounting/bank-accounts/create', ['name' => 'Mauvais', 'journalId' => $purchase]);
        $this->assertStatus(400);
        self::assertArrayHasKey('journalId', $this->json()['violations']);

        $statement = $this->post('/api/accounting/bank-statements/create', ['bankAccountId' => $bank['id'], 'statementDate' => '2026-03-31', 'openingBalance' => 0], 201);
        self::assertStringStartsWith('RB-', (string) $statement['reference']);

        // Relevé tel que la banque l'exporte : lignes d'en-tête, puis les colonnes.
        $csv = "Société Générale Côte d'Ivoire;;;;\nCompte;CI008 01111;;;\n\nDate opération;Libellé;Référence;Débit;Crédit\n"
            ."03/03/2026;VIR RECU CLIENT ABC;;;150 000\n"
            ."04/03/2026;CHQ 1234;1234;80 000;\n"
            ."06/03/2026;REMISE DE CHEQUES;;;75 000,50\n"
            ."31/03/2026;FRAIS DE TENUE DE COMPTE;;5 000;\n"
            .";Solde au 31/03/2026;;;140 000,50\n";
        $result = $this->upload($statement['id'], mb_convert_encoding($csv, 'Windows-1252', 'UTF-8'));
        self::assertSame([4, 0, 2], [$result['added'], $result['skipped'], $result['matched']], $result['message']);
        $this->assertSame(140000.5, $result['statement']['movements']);
        self::assertSame(140000.5, $result['statement']['closingBalance'], 'Solde de fin déduit des mouvements');
        self::assertSame('2026-03-03', substr((string) $result['statement']['periodStart'], 0, 10));

        // Le même fichier, une seconde fois : rien n'est doublé.
        $again = $this->upload($statement['id'], mb_convert_encoding($csv, 'Windows-1252', 'UTF-8'));
        self::assertSame([0, 4], [$again['added'], $again['skipped']]);

        $this->request('GET', "/api/accounting/bank-statements/{$statement['id']}/reconciliation");
        $lines = array_column($this->json()['statement']['lineList'], null, 'label');
        self::assertSame('matched', $lines['VIR RECU CLIENT ABC']['status']);
        self::assertSame(150000.0, (float) $lines['VIR RECU CLIENT ABC']['matches'][0]['amount']);
        self::assertSame('matched', $lines['CHQ 1234']['status']);
        self::assertSame('unmatched', $lines['REMISE DE CHEQUES']['status']);

        // La remise : deux règlements cochés ensemble.
        $remise = $lines['REMISE DE CHEQUES']['id'];
        $this->request('GET', "/api/accounting/bank-statements/lines/{$remise}/candidates");
        $candidates = array_column($this->json()['data'], null, 'label');
        $kouassi = $candidates["Règlement Kouassi {$this->uid}"]['id'];
        $traore = $candidates["Règlement Traoré {$this->uid}"]['id'];
        $this->request('POST', "/api/accounting/bank-statements/lines/{$remise}/match", ['entryLineIds' => [$kouassi]]);
        $this->assertStatus(422, 'Total différent du mouvement');
        $this->post("/api/accounting/bank-statements/lines/{$remise}/match", ['entryLineIds' => [$kouassi, $traore]]);

        // Une écriture déjà rapprochée ne sert pas deux fois.
        $fees = $lines['FRAIS DE TENUE DE COMPTE']['id'];
        $this->request('POST', "/api/accounting/bank-statements/lines/{$fees}/match", ['entryLineIds' => [$kouassi]]);
        $this->assertStatus(422);

        // Clôture refusée tant que les frais ne sont pas traités.
        $this->request('POST', "/api/accounting/bank-statements/{$statement['id']}/close");
        $this->assertStatus(422);

        // Les frais n'existent pas en comptabilité : écriture créée et rapprochée depuis le relevé.
        $this->request('GET', "/api/accounting/bank-statements/lines/{$fees}/candidates");
        self::assertSame([], array_values(array_filter($this->json()['data'], static fn (array $c) => $c['exact'])));
        $done = $this->post("/api/accounting/bank-statements/lines/{$fees}/create-entry", ['accountId' => $this->account('631'), 'label' => 'Frais de tenue de compte mars']);
        self::assertSame('matched', $done['line']['status']);
        self::assertSame(-5000.0, (float) $done['line']['matches'][0]['amount']);

        $closed = $this->post("/api/accounting/bank-statements/{$statement['id']}/close", []);
        self::assertSame('closed', $closed['status']);
        $this->request('POST', "/api/accounting/bank-statements/lines/{$fees}/unmatch");
        $this->assertStatus(422, 'Relevé clôturé');

        // Trésorerie : solde comptable = 150 000 + 150 000 − 80 000 + 75 000,50 − 5 000.
        $this->request('GET', '/api/accounting/bank-accounts/treasury');
        $row = array_column($this->json()['data'], null, 'id')[$bank['id']];
        self::assertSame(290000.5, (float) $row['bookBalance']);
        self::assertSame(140000.5, (float) $row['statementBalance']);
        self::assertSame(140000.5, (float) $row['bookAtStatement'], 'Au 31 mars, comptabilité et banque concordent');
        self::assertSame(1, $row['unreconciledEntries'], 'Le règlement d\'avril reste à rapprocher');

        // Relevé suivant : solde de départ repris du précédent.
        $next = $this->post('/api/accounting/bank-statements/create', ['bankAccountId' => $bank['id'], 'statementDate' => '2026-04-30'], 201);
        self::assertSame(140000.5, (float) $next['openingBalance']);
    }

    public function testFichierOfxEtColonnesInconnues(): void
    {
        $journal = $this->bankJournal();
        $bank = $this->post('/api/accounting/bank-accounts/create', ['name' => "Wave {$this->uid}", 'journalId' => $journal], 201);
        $statement = $this->post('/api/accounting/bank-statements/create', ['bankAccountId' => $bank['id'], 'statementDate' => '2026-05-31'], 201);

        $ofx = "OFXHEADER:100\nDATA:OFXSGML\n\n<OFX><BANKMSGSRSV1><STMTTRNRS><STMTRS><CURDEF>XOF<BANKTRANLIST>"
            ."<STMTTRN><TRNTYPE>CREDIT<DTPOSTED>20260502<TRNAMT>25000.00<FITID>W-001<NAME>Paiement Wave Awa\n"
            ."<STMTTRN><TRNTYPE>DEBIT<DTPOSTED>20260503120000<TRNAMT>-1250<FITID>W-002<NAME>Frais<MEMO>Frais de retrait\n"
            .'</BANKTRANLIST><LEDGERBAL><BALAMT>23750<DTASOF>20260531</LEDGERBAL></STMTRS></STMTTRNRS></BANKMSGSRSV1></OFX>';
        $result = $this->upload($statement['id'], $ofx, 'wave.ofx');
        self::assertSame(2, $result['added']);
        self::assertSame(23750.0, (float) $result['statement']['closingBalance'], 'Solde de fin lu dans le fichier');
        self::assertSame(['Paiement Wave Awa', 'Frais — Frais de retrait'], array_column($result['statement']['lineList'], 'label'));

        $path = tempnam(sys_get_temp_dir(), 'rb');
        file_put_contents($path, "Nom;Ville\nAwa;Abidjan\n");
        $this->client->request('POST', "/api/accounting/bank-statements/{$statement['id']}/import", files: ['file' => new UploadedFile($path, 'clients.csv', 'text/csv', null, true)], server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->tokenFor($this->admin)]);
        $this->assertStatus(422);
    }
}
