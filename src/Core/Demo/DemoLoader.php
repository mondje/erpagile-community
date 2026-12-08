<?php

declare(strict_types=1);

namespace App\Core\Demo;

use App\Entity\Company;
use App\Entity\User;
use App\Modules\Discuss\Application\Discussion;
use App\Modules\Retail\Application\ScaleBarcode;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\Profiler\Profiler;
use Symfony\Component\HttpKernel\TerminableInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Charge une société de démonstration complète, pour présenter ERP Agile ou
 * former les utilisateurs sans toucher aux données réelles.
 *
 * Le scénario (localization/{pays}/demo.php) est rejoué par l'API elle-même,
 * requête après requête, avec le compte d'un administrateur : chaque
 * document passe par les mêmes contrôles et les mêmes écritures qu'à
 * l'écran. Les dates sont relatives au jour du chargement, pour que les
 * tableaux de bord montrent les derniers mois.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class DemoLoader
{
    private string $token = '';

    private string $companyId = '';

    /** @var callable(string): void */
    private $log;

    public function __construct(
        private readonly HttpKernelInterface $kernel,
        private readonly EntityManagerInterface $em,
        private readonly JWTTokenManagerInterface $jwt,
        #[Autowire('%kernel.project_dir%')] private readonly string $projectDir,
        #[Autowire(service: 'services_resetter')] private readonly ResetInterface $resetter,
        #[Autowire(service: 'profiler')] private readonly ?Profiler $profiler = null,
    ) {
        $this->log = static fn (string $line) => null;
    }

    public static function scenarioPath(string $projectDir, string $country): string
    {
        return sprintf('%s/localization/%s/demo.php', rtrim($projectDir, '/'), strtolower($country));
    }

    /**
     * Premier nom libre dérivé de $base : « Démo — X » devient « Démo 2 — X »,
     * « Démo 3 — X »… ; un nom sans tiret reçoit « (2) », « (3) »….
     *
     * @param callable(string): bool $exists
     */
    public static function freeName(string $base, callable $exists): string
    {
        for ($n = 2; $n < 1000; ++$n) {
            $candidate = str_contains($base, ' — ')
                ? preg_replace('/^(.*?)(?: \d+)? — /u', '$1 '.$n.' — ', $base, 1)
                : $base.' ('.$n.')';
            if (!$exists($candidate)) {
                return $candidate;
            }
        }

        throw new \RuntimeException(sprintf('Aucun nom libre pour la société « %s ».', $base));
    }

    /**
     * @param callable(string): void|null $log
     *
     * @return array{company: string, counts: array<string, int>}
     */
    public function load(User $admin, string $country, ?callable $log = null, ?string $name = null, bool $withUsers = false, ?string $password = null): array
    {
        $path = self::scenarioPath($this->projectDir, $country);
        if (!is_file($path)) {
            throw new \RuntimeException(sprintf('Aucun scénario de démonstration pour le pays « %s » (%s).', $country, $path));
        }
        $scenario = require $path;
        if (null !== $name && '' !== trim($name)) {
            $scenario['company']['name'] = trim($name);
        }
        if (null !== $log) {
            $this->log = $log;
        }

        $exists = fn (string $candidate): bool => null !== $this->em->getRepository(Company::class)->findOneBy(['name' => $candidate]);
        if ($exists($scenario['company']['name'])) {
            if (null !== $name && '' !== trim($name)) {
                throw new \RuntimeException(sprintf('La société « %s » existe déjà : choisissez un autre nom.', $scenario['company']['name']));
            }
            // Nom par défaut déjà pris (démonstration déjà chargée ou interrompue) :
            // la suivante prend le premier nom libre, « Démo 2 — … », « Démo 3 — … ».
            $scenario['company']['name'] = self::freeName($scenario['company']['name'], $exists);
        }

        $this->token = $this->jwt->create($admin);
        $counts = [];
        $count = static function (string $key) use (&$counts): void {
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        };

        // ── Société ─────────────────────────────────────────────────────
        $company = $this->call('POST', '/api/companies/create', $scenario['company'], 201);
        $this->companyId = $company['id'];
        $this->authorize($admin, $company['id']);
        ($this->log)('Société : '.$scenario['company']['name']);

        // ── Référentiels ────────────────────────────────────────────────
        $products = [];
        foreach ($scenario['products'] as $key => $product) {
            $products[$key] = $this->call('POST', '/api/products/create', $product, 201)['id'];
            $count('products');
        }
        $suppliers = [];
        foreach ($scenario['suppliers'] as $key => $supplier) {
            $suppliers[$key] = $this->call('POST', '/api/purchase/suppliers/create', $supplier, 201)['id'];
            $count('suppliers');
        }
        $customers = [];
        $contacts = [];
        foreach ($scenario['customers'] as $key => $customer) {
            $contact = $customer['contact'];
            unset($customer['contact']);
            $customers[$key] = $this->call('POST', '/api/customers/create', $customer, 201)['id'];
            $contacts[$key] = $this->call('POST', '/api/contacts/create', $contact + ['customerId' => $customers[$key]], 201)['id'];
            $count('customers');
        }
        ($this->log)(sprintf('%d articles, %d fournisseurs, %d clients', count($products), count($suppliers), count($customers)));

        $journals = array_column($this->call('GET', '/api/accounting/journals')['data'], 'id', 'type');

        // ── Achats : commandes reçues en stock, factures fournisseurs ───
        foreach ($scenario['purchases'] as $purchase) {
            $order = $this->call('POST', '/api/purchase/orders/create', ['supplierId' => $suppliers[$purchase['supplier']], 'orderDate' => self::day($purchase['day'])], 201);
            foreach ($purchase['lines'] as [$product, $quantity, $price]) {
                $this->call('POST', "/api/purchase/orders/{$order['id']}/lines", ['productId' => $products[$product], 'description' => $scenario['products'][$product]['name'], 'quantity' => $quantity, 'unitPrice' => $price, 'taxRate' => $purchase['tax']], 201);
            }
            foreach (['send', 'confirm', 'receive'] as $step) {
                $this->call('POST', "/api/purchase/orders/{$order['id']}/{$step}");
            }
            $bill = $this->call('POST', '/api/accounting/invoices/create', ['type' => 'supplier_bill', 'supplierId' => $suppliers[$purchase['supplier']], 'invoiceDate' => self::day($purchase['day']), 'reference' => $order['reference']], 201);
            foreach ($purchase['lines'] as [$product, $quantity, $price]) {
                $this->call('POST', "/api/accounting/invoices/{$bill['id']}/lines", ['productId' => $products[$product], 'description' => $scenario['products'][$product]['name'], 'quantity' => $quantity, 'unitPrice' => $price, 'taxRate' => $purchase['tax']], 201);
            }
            $bill = $this->call('POST', "/api/accounting/invoices/{$bill['id']}/post");
            if (($purchase['paid'] ?? 0) > 0) {
                $this->pay($bill, $bill['total'] * $purchase['paid'], self::day($purchase['day'] + 10), $journals['bank']);
            }
            $count('purchases');
        }
        ($this->log)(count($scenario['purchases']).' commandes fournisseurs reçues et facturées');

        // ── CRM : opportunités ──────────────────────────────────────────
        foreach ($scenario['opportunities'] as $opportunity) {
            $customer = $opportunity['customer'];
            unset($opportunity['customer']);
            $this->call('POST', '/api/crm/opportunities/create', $opportunity + ['customerId' => $customers[$customer], 'contactId' => $contacts[$customer], 'status' => 'open', 'expectedClosingDate' => self::day(30)], 201);
            $count('opportunities');
        }

        // ── Analytique : axe et comptes, posés sur les lignes de facture ─
        $analytic = [];
        if (isset($scenario['analytic']) && $this->installed('accounting')) {
            $plan = $this->call('POST', '/api/accounting/analytic-plans/create', ['name' => $scenario['analytic']['plan']], 201)['id'];
            foreach ($scenario['analytic']['accounts'] as $key => [$code, $name]) {
                $analytic[$key] = $this->call('POST', '/api/accounting/analytic-accounts/create', ['planId' => $plan, 'code' => $code, 'name' => $name], 201)['id'];
            }
        }

        // ── Ventes : commande → expédition → facture → règlement ────────
        foreach ($scenario['sales'] as $sale) {
            $order = $this->call('POST', '/api/sales-orders/create', ['subject' => $sale['subject'], 'customerId' => $customers[$sale['customer']], 'contactId' => $contacts[$sale['customer']], 'orderDate' => self::day($sale['day']), 'taxRate' => $sale['tax']], 201);
            foreach ($sale['lines'] as [$product, $quantity, $price, $discount]) {
                $this->call('POST', "/api/sales-orders/{$order['id']}/items", ['productId' => null === $product ? null : $products[$product], 'description' => null === $product ? $sale['subject'] : $scenario['products'][$product]['name'], 'quantity' => $quantity, 'unitPrice' => $price, 'discount' => $discount], 201);
            }
            $this->call('POST', "/api/sales-orders/{$order['id']}/confirm");
            if (in_array($sale['until'], ['shipped', 'delivered', 'invoiced', 'paid', 'partial'], true)) {
                $this->call('POST', "/api/inventory/sales-orders/{$order['id']}/ship");
            }
            if (in_array($sale['until'], ['delivered', 'invoiced', 'paid', 'partial'], true)) {
                $this->call('POST', "/api/sales-orders/{$order['id']}/deliver");
            }
            if (in_array($sale['until'], ['invoiced', 'paid', 'partial'], true)) {
                $invoice = $this->call('POST', "/api/accounting/invoices/from-sales-order/{$order['id']}", [], 201);
                $this->call('PATCH', "/api/accounting/invoices/{$invoice['id']}", ['invoiceDate' => self::day($sale['day'] + 2)]);
                if (isset($analytic['sales'])) {
                    foreach ($this->call('GET', "/api/accounting/invoices/{$invoice['id']}")['lines'] ?? [] as $line) {
                        $this->call('PUT', "/api/accounting/invoices/lines/{$line['id']}", ['analyticAccountId' => $analytic['sales']]);
                    }
                }
                $invoice = $this->call('POST', "/api/accounting/invoices/{$invoice['id']}/post");
                if ('paid' === $sale['until']) {
                    $this->pay($invoice, $invoice['total'], self::day($sale['day'] + 15), $journals['bank']);
                } elseif ('partial' === $sale['until']) {
                    $this->pay($invoice, round($invoice['total'] / 2), self::day($sale['day'] + 15), $journals['bank']);
                }
            }
            $count('sales');
        }
        ($this->log)(count($scenario['sales']).' commandes clients (expédiées, facturées, encaissées)');

        // ── Factures de prestations des mois passés ─────────────────────
        foreach ($scenario['services'] as $service) {
            $invoice = $this->call('POST', '/api/accounting/invoices/create', ['type' => 'customer_invoice', 'customerId' => $customers[$service['customer']], 'invoiceDate' => self::day($service['day'])], 201);
            $this->call('POST', "/api/accounting/invoices/{$invoice['id']}/lines", ['description' => $service['label'], 'quantity' => 1, 'unitPrice' => $service['amount'], 'taxRate' => $service['tax'], 'analyticAccountId' => $analytic['services'] ?? null], 201);
            $invoice = $this->call('POST', "/api/accounting/invoices/{$invoice['id']}/post");
            if ($service['paid']) {
                $this->pay($invoice, $invoice['total'], self::day($service['day'] + 20), $journals['bank']);
            }
            $count('invoices');
        }

        // ── RH et paie ──────────────────────────────────────────────────
        $employees = [];
        // Payroll is a Premium module: the Community edition loads the HR part only.
        $payroll = $this->installed('payroll');
        $lastMonthEnd = (new \DateTimeImmutable('last day of last month'))->format('Y-m-d');
        $exits = 0;
        $departments = [];
        foreach ($scenario['departments'] ?? [] as $key => $label) {
            $departments[$key] = $this->call('POST', '/api/departments/create', ['name' => $label, 'managerId' => (string) $admin->getId()], 201)['id'];
        }
        foreach ($scenario['employees'] as $key => $employee) {
            $profile = $employee['payroll'];
            $exit = $employee['exit'] ?? null;
            if (isset($employee['department'])) {
                $employee['departmentId'] = $departments[$employee['department']];
            }
            if (isset($employee['manager'])) {
                $employee['managerId'] = $employees[$employee['manager']];
            }
            unset($employee['payroll'], $employee['exit'], $employee['department'], $employee['manager']);
            if (null !== $exit) {
                // Sortie à la fin du mois dernier : solde de tout compte sur son dernier bulletin.
                $employee['endDate'] = $lastMonthEnd;
                $profile += ['exitReason' => $exit['reason'], 'exitNoticeMonths' => $exit['noticeMonths'] ?? 0];
                ++$exits;
            }
            $employees[$key] = $this->call('POST', '/api/hr/employees/create', $employee, 201)['id'];
            if ($payroll) {
                $this->call('POST', '/api/payroll/profiles/create', ['employeeId' => $employees[$key]] + $profile, 201);
            }
            $count('employees');
        }
        $types = array_column($this->call('GET', '/api/hr/leave-types')['data'], 'id', 'code');
        foreach ($scenario['leaves'] as $leave) {
            [$start, $end] = self::leaveDates($leave);
            $created = $this->call('POST', '/api/hr/leaves/create', ['employeeId' => $employees[$leave['employee']], 'leaveTypeId' => $types[$leave['type']] ?? reset($types), 'startDate' => $start, 'endDate' => $end, 'reason' => $leave['reason']], 201);
            $this->call('POST', "/api/hr/leaves/{$created['id']}/submit");
            if ($leave['approved']) {
                $this->call('POST', "/api/hr/leaves/{$created['id']}/approve");
            }
            $count('leaves');
        }
        // Paie des N derniers mois, du plus ancien au plus récent : historique pour
        // l'allocation de congés et l'indemnité de licenciement.
        $months = $payroll ? max(1, (int) ($scenario['payrollMonths'] ?? 1)) : 0;
        $inputRules = $payroll ? array_column($this->call('GET', '/api/payroll/rules?input=true')['data'], 'id', 'code') : [];
        for ($i = $months; $i >= 1; --$i) {
            $month = (new \DateTimeImmutable("first day of -{$i} months"))->format('Y-m-d');
            $run = $this->call('POST', '/api/payroll/runs/create', ['periodStart' => $month], 201);
            $inputs = array_filter($scenario['payrollInputs'] ?? [], static fn (array $input) => -$i === (int) $input['month']);
            if ([] !== $inputs) {
                $slips = [];
                foreach ($this->call('GET', '/api/payroll/payslips?runId='.$run['id'])['data'] as $slip) {
                    $slips[(string) ($slip['employee']['id'] ?? '')] = $slip['id'];
                }
                foreach ($inputs as $input) {
                    $slip = $slips[$employees[$input['employee']]] ?? null;
                    if ($slip && isset($inputRules[$input['code']])) {
                        $this->call('POST', "/api/payroll/payslips/{$slip}/lines", ['ruleId' => $inputRules[$input['code']], 'label' => $input['label'], 'amount' => $input['amount']], 201);
                    }
                }
            }
            $this->call('POST', "/api/payroll/runs/{$run['id']}/validate");
        }
        ($this->log)($payroll
            ? sprintf('%d salariés, paie des %d derniers mois validée%s', count($employees), $months, $exits > 0 ? sprintf(', %d solde de tout compte', $exits) : '')
            : sprintf('%d salariés', count($employees)));
        if ($payroll && ($scenario['leaveProvision'] ?? false)) {
            $this->call('POST', '/api/payroll/reports/leave-provision/post', ['to' => $lastMonthEnd]);
            ($this->log)('Provision pour congés payés comptabilisée au '.(new \DateTimeImmutable($lastMonthEnd))->format('d/m/Y'));
        }

        // ── Projet ──────────────────────────────────────────────────────
        foreach ($scenario['projects'] as $project) {
            $created = $this->call('POST', '/api/project/projects/create', ['name' => $project['name'], 'customerId' => $customers[$project['customer']], 'budget' => $project['budget'], 'startDate' => self::day($project['day'])], 201);
            foreach ($project['tasks'] as [$title, $stage, $hours]) {
                $task = $this->call('POST', '/api/project/tasks/create', ['projectId' => $created['id'], 'title' => $title], 201);
                if ('todo' !== $stage) {
                    $this->call('PATCH', "/api/project/tasks/{$task['id']}", ['stage' => $stage]);
                }
                if ($hours > 0) {
                    $this->call('POST', '/api/project/timesheets/create', ['taskId' => $task['id'], 'hours' => $hours], 201);
                }
            }
            $count('projects');
        }

        // ── Hôtel (module sur abonnement, chargé s'il est installé) ─────
        if (isset($scenario['hotel']) && $this->installed('hotel')) {
            $this->loadHotel($scenario['hotel'], $count);
        }

        // ── Restaurant (avec la caisse commune) ─────────────────────────
        if (isset($scenario['restaurant']) && $this->installed('restaurant')) {
            $this->loadRestaurant($scenario['restaurant'], $count);
        }

        // ── Point de vente (supérette, avec la caisse commune et le stock) ─
        if (isset($scenario['retail']) && $this->installed('retail')) {
            $this->loadRetail($scenario['retail'], $count);
        }

        // ── Billetterie et loisirs (avec la caisse commune et l'hôtel) ──
        if (isset($scenario['ticketing']) && $this->installed('ticketing')) {
            $this->loadTicketing($scenario['ticketing'], $count);
        }

        // ── Pharmacie (avec la caisse commune et le stock) ──────────────
        if (isset($scenario['pharmacy']) && $this->installed('pharmacy')) {
            $this->loadPharmacy($scenario['pharmacy'], $count);
        }

        // ── Gestion locative (module Immobilier) ────────────────────────
        if (isset($scenario['estate']) && $this->installed('estate')) {
            $this->loadEstate($scenario['estate']);
        }

        // ── Banque : relevé de tous les mouvements passés en banque ─────
        if (isset($scenario['bank'])) {
            $this->loadBank($scenario['bank'], $journals['bank']);
        }
        if (isset($scenario['budget']) && $this->installed('accounting')) {
            $this->loadBudget($scenario['budget'], $analytic);
        }
        if (isset($scenario['recurring']) && $this->installed('accounting')) {
            $this->loadRecurring($scenario['recurring'], $customers);
        }

        // ── Fabrication : nomenclature et ordres à tous les stades ─────
        if (isset($scenario['manufacturing']) && $this->installed('manufacturing')) {
            $this->loadManufacturing($scenario['manufacturing'], $products);
        }

        // ── Service client : tickets à tous les stades ──────────────────
        if (isset($scenario['helpdesk']) && $this->installed('helpdesk')) {
            $this->loadHelpdesk($scenario['helpdesk'], $customers, $products);
        }

        // ── Maintenance et parc : équipements, interventions, plans ─────
        if (isset($scenario['maintenance']) && $this->installed('maintenance')) {
            $this->loadMaintenance($scenario['maintenance']);
        }

        // ── Comptes de démonstration (droits fins) ─────────────────────
        $accounts = [];
        $people = [];
        if ($withUsers) {
            foreach ($scenario['users'] ?? [] as $account) {
                // Mot de passe commun et public pour l'instance de démonstration, sinon tiré au hasard.
                $accountPassword = $password ?? 'Demo-'.bin2hex(random_bytes(4)).'-'.random_int(10, 99).'!';
                // Une seconde démonstration ne réutilise pas l'adresse de la première.
                if ($this->em->getRepository(User::class)->findOneBy(['email' => $account['email']])) {
                    $account['email'] = str_replace('@', '.'.bin2hex(random_bytes(2)).'@', $account['email']);
                }
                $user = $this->call('POST', '/api/users/create', [
                    'firstName' => $account['firstName'], 'lastName' => $account['lastName'], 'email' => $account['email'],
                    'username' => strstr($account['email'], '@', true).'.'.bin2hex(random_bytes(2)), 'password' => $accountPassword,
                    'userType' => 'user', 'isActive' => true,
                ], 201);
                // Seuls les modules installés : un profil large reste valable sur une installation partielle.
                $modules = array_filter($account['modules'], fn (string $level, string $code): bool => $this->installed($code), \ARRAY_FILTER_USE_BOTH);
                $permissions = array_intersect_key($account['permissions'] ?? [], $modules);
                $this->call('PUT', "/api/users/{$user['id']}/access", ['modules' => $modules, 'permissions' => $permissions]);
                $accounts[] = ['email' => $account['email'], 'password' => $accountPassword, 'role' => $account['jobTitle'] ?? '', 'name' => trim($account['firstName'].' '.$account['lastName']), 'id' => $user['id']];
                $people[$account['key'] ?? $account['email']] = $user['id'];
            }
        }

        // ── Discussion : avec les comptes de démonstration seulement ─────
        if ($withUsers && isset($scenario['discuss']) && $this->installed('discuss')) {
            $this->loadDiscuss($scenario['discuss'], ['admin' => (string) $admin->getId()] + ($people ?? []), $admin);
        }

        // ── Agenda : réunions de la semaine, avec les comptes de démonstration ─
        if ($withUsers && isset($scenario['agenda']) && $this->installed('agenda')) {
            $this->loadAgenda($scenario['agenda'], ['admin' => (string) $admin->getId()] + ($people ?? []), $admin, $customers ?? []);
        }

        return ['company' => $scenario['company']['name'], 'counts' => $counts, 'users' => $accounts];
    }

    /**
     * Fabrication : composants reçus dans l'entrepôt par défaut, postes de
     * charge, nomenclature, puis ordres menés à leur étape (le premier terminé
     * fait entrer les produits finis en stock).
     *
     * @param array<string, mixed>  $manufacturing
     * @param array<string, string> $products      clé de l'article => identifiant
     */
    private function loadManufacturing(array $manufacturing, array $products): void
    {
        $warehouses = $this->call('GET', '/api/inventory/warehouses?limit=100')['data'];
        $warehouse = (array_values(array_filter($warehouses, static fn (array $w): bool => (bool) ($w['isDefault'] ?? false)))[0] ?? $warehouses[0] ?? null)['id'] ?? null;
        $components = [];
        foreach ($manufacturing['components'] as $key => $component) {
            $id = $this->call('POST', '/api/products/create', ['name' => $component['name'], 'sku' => $component['sku'], 'price' => $component['price'], 'cost' => $component['cost']], 201)['id'];
            $components[$key] = $id;
            $move = $this->call('POST', '/api/inventory/moves/create', ['type' => 'receipt', 'productId' => $id, 'warehouseId' => $warehouse, 'quantity' => $component['stock'], 'unitCost' => $component['cost'], 'moveDate' => (new \DateTimeImmutable('-10 days'))->format('Y-m-d'), 'origin' => 'Stock initial'], 201);
            $this->call('POST', "/api/inventory/moves/{$move['id']}/validate");
        }
        $workcenters = [];
        foreach ($manufacturing['workcenters'] as $key => $workcenter) {
            $workcenters[$key] = $this->call('POST', '/api/manufacturing/workcenters/create', $workcenter + ['active' => true], 201)['id'];
        }
        $spec = $manufacturing['bom'];
        $product = $products[$spec['product']];
        $bom = $this->call('POST', '/api/manufacturing/boms/create', ['productId' => $product, 'variant' => $spec['variant'], 'outputQuantity' => 1, 'active' => true], 201)['id'];
        foreach ($spec['lines'] as [$component, $quantity, $scrap]) {
            $this->call('POST', "/api/manufacturing/boms/{$bom}/lines", ['productId' => $components[$component], 'quantity' => $quantity, 'scrapRate' => $scrap], 201);
        }
        foreach ($spec['operations'] as [$label, $workcenter, $minutes]) {
            $this->call('POST', "/api/manufacturing/boms/{$bom}/operations", ['label' => $label, 'workcenterId' => $workcenters[$workcenter], 'minutes' => $minutes], 201);
        }

        $open = [];
        foreach ($manufacturing['orders'] as [$quantity, $step, $deadline, $produced, $scrap]) {
            $order = $this->call('POST', '/api/manufacturing/orders/create', [
                'productId' => $product, 'bomId' => $bom, 'quantity' => $quantity, 'sourceWarehouseId' => $warehouse, 'destinationWarehouseId' => $warehouse,
                'plannedDate' => (new \DateTimeImmutable(sprintf('%+d days', min(0, $deadline) - 2)))->format('Y-m-d'),
                'deadline' => (new \DateTimeImmutable(sprintf('%+d days', $deadline)))->format('Y-m-d'),
                'origin' => 'Réassort',
            ], 201)['id'];
            $url = "/api/manufacturing/orders/{$order}";
            if ('draft' !== $step) {
                $this->call('POST', "{$url}/confirm");
            }
            if (in_array($step, ['in_progress', 'done'], true)) {
                $this->call('POST', "{$url}/start");
            }
            if ('done' === $step) {
                $this->call('POST', "{$url}/finish", ['producedQuantity' => $produced, 'scrapQuantity' => $scrap]);
            } elseif ('draft' !== $step) {
                $open[] = $url;
            }
        }
        // Disponibilités relues après la production terminée.
        foreach ($open as $url) {
            $this->call('POST', "{$url}/check");
        }
        ($this->log)(sprintf('Fabrication : 1 nomenclature, %d ordres', count($manufacturing['orders'])));
    }

    /**
     * Maintenance et parc : équipements et relevés de compteur (datés), pièces
     * en stock, interventions à toutes les étapes (les terminées sortent leurs
     * pièces, puis reculent à leur date), plans préventifs repris de leur
     * dernier entretien, puis interventions préventives dues préparées.
     *
     * @param array<string, mixed> $maintenance
     */
    private function loadMaintenance(array $maintenance): void
    {
        $me = (string) ($this->call('GET', '/api/me/permissions')['user']['id'] ?? '');
        $warehouses = $this->call('GET', '/api/inventory/warehouses?limit=100')['data'];
        $warehouse = (array_values(array_filter($warehouses, static fn (array $w): bool => (bool) ($w['isDefault'] ?? false)))[0] ?? $warehouses[0] ?? null)['id'] ?? null;
        $parts = [];
        foreach ($maintenance['parts'] as $key => $part) {
            $parts[$key] = $id = $this->call('POST', '/api/products/create', ['name' => $part['name'], 'sku' => $part['sku'], 'price' => $part['price'], 'cost' => $part['cost']], 201)['id'];
            $move = $this->call('POST', '/api/inventory/moves/create', ['type' => 'receipt', 'productId' => $id, 'warehouseId' => $warehouse, 'quantity' => $part['stock'], 'unitCost' => $part['cost'], 'moveDate' => (new \DateTimeImmutable('-30 days'))->format('Y-m-d'), 'origin' => 'Stock initial'], 201);
            $this->call('POST', "/api/inventory/moves/{$move['id']}/validate");
        }
        $categories = array_column($this->call('GET', '/api/maintenance/categories?limit=100')['data'], 'id', 'name');
        $day = static fn (int $days): string => (new \DateTimeImmutable(sprintf('%+d days', $days)))->format('Y-m-d');

        $equipment = [];
        foreach ($maintenance['equipment'] as $key => $spec) {
            $equipment[$key] = $id = $this->call('POST', '/api/maintenance/equipment/create', array_filter([
                'code' => $spec['code'], 'name' => $spec['name'], 'categoryId' => $categories[$spec['category']] ?? null,
                'manufacturer' => $spec['manufacturer'], 'model' => $spec['model'], 'serialNumber' => $spec['serial'], 'location' => $spec['location'],
                'meterUnit' => $spec['meterUnit'], 'purchaseDate' => $day(-$spec['purchase'][0]), 'purchaseValue' => $spec['purchase'][1],
                'warrantyUntil' => null === $spec['warranty'] ? null : $day($spec['warranty']), 'technicianId' => $spec['technician'] ? $me : null,
            ], static fn ($v) => null !== $v && '' !== $v), 201)['id'];
            foreach ($spec['readings'] as [$ago, $value]) {
                $this->call('POST', "/api/maintenance/equipment/{$id}/meter", ['value' => $value, 'readAt' => $day(-$ago)]);
            }
        }

        $connection = $this->em->getConnection();
        foreach ($maintenance['requests'] as [$target, $subject, $type, $priority, $step, $stops, $ago, $lines, $labor, $external, $hours, $report, $downtime]) {
            $request = $this->call('POST', '/api/maintenance/requests/create', [
                'equipmentId' => $equipment[$target], 'subject' => $subject, 'type' => $type, 'priority' => $priority,
                'stopsEquipment' => $stops, 'scheduledDate' => $day(-$ago), 'warehouseId' => $warehouse,
            ], 201);
            $url = "/api/maintenance/requests/{$request['id']}";
            foreach ($lines as [$part, $quantity]) {
                $this->call('POST', "{$url}/lines", ['productId' => $parts[$part], 'quantity' => $quantity], 201);
            }
            if (in_array($step, ['in_progress', 'waiting', 'done'], true)) {
                $this->call('POST', "{$url}/start");
            }
            if ('waiting' === $step) {
                $this->call('POST', "{$url}/wait");
            }
            if ('done' === $step) {
                $this->call('POST', "{$url}/finish", ['report' => $report, 'durationHours' => $hours, 'laborCost' => $labor, 'externalCost' => $external]);
            }
            // Dates remises à la déclaration ; une intervention terminée l'a été le lendemain.
            if ($ago > 0) {
                $connection->executeStatement(
                    'UPDATE mnt_requests SET created_at = created_at - make_interval(days => :d),
                        started_at = CASE WHEN started_at IS NULL THEN NULL ELSE started_at - make_interval(days => :d) + make_interval(hours => 2) END,
                        done_at = CASE WHEN done_at IS NULL THEN NULL ELSE done_at - make_interval(days => :d) + make_interval(hours => :h) END,
                        downtime_hours = :down WHERE id = :id',
                    ['d' => $ago, 'h' => max(3, (int) $downtime), 'down' => $downtime, 'id' => $request['id']],
                );
                $connection->executeStatement('UPDATE inv_stock_moves SET move_date = move_date - make_interval(days => :d) WHERE origin = :number AND company_id = :company', ['d' => $ago, 'number' => $request['number'], 'company' => $this->companyId]);
            }
            if ($downtime > 0) {
                $connection->executeStatement('UPDATE mnt_equipment SET downtime_hours = downtime_hours + :down WHERE id = :id', ['down' => $downtime, 'id' => $equipment[$target]]);
            }
        }

        foreach ($maintenance['plans'] as [$target, $name, $days, $meter, $lastDays, $lastMeter, $stops, $hours]) {
            $this->call('POST', '/api/maintenance/plans/create', array_filter([
                'equipmentId' => $equipment[$target], 'name' => $name, 'intervalDays' => $days, 'intervalMeter' => $meter,
                'lastDoneDate' => $day(-$lastDays), 'lastDoneMeter' => $lastMeter, 'stopsEquipment' => $stops, 'estimatedHours' => $hours, 'active' => true,
            ], static fn ($v) => null !== $v), 201);
        }
        $prepared = $this->call('POST', '/api/maintenance/plans/generate', ['horizon' => 7])['created'] ?? 0;

        ($this->log)(sprintf('Maintenance : %d équipements, %d interventions, %d plans (%d entretien préparé)', count($equipment), count($maintenance['requests']) + $prepared, count($maintenance['plans']), $prepared));
    }

    /**
     * Service client : tickets créés par l'API, menus à leur étape, puis
     * remis à leur âge (heures écoulées) : un ancien ticket ouvert est en retard.
     *
     * @param array<string, mixed>  $helpdesk
     * @param array<string, string> $customers clé du client => identifiant
     * @param array<string, string> $products  clé de l'article => identifiant
     */
    private function loadHelpdesk(array $helpdesk, array $customers, array $products): void
    {
        $count = 0;
        foreach ($helpdesk['tickets'] as [$subject, $customer, $product, $type, $priority, $channel, $step, $hours, $resolution, $rating]) {
            $ticket = $this->call('POST', '/api/helpdesk/tickets/create', array_filter([
                'subject' => $subject, 'customerId' => $customers[$customer] ?? null, 'productId' => null === $product ? null : ($products[$product] ?? null),
                'type' => $type, 'priority' => $priority, 'channel' => $channel,
            ], static fn ($v) => null !== $v), 201);
            $url = "/api/helpdesk/tickets/{$ticket['id']}";
            if ('new' !== $step) {
                $this->call('POST', "{$url}/take");
            }
            if ('waiting' === $step) {
                $this->call('POST', "{$url}/wait");
            }
            if (in_array($step, ['resolved', 'closed'], true)) {
                $this->call('POST', "{$url}/resolve", ['resolution' => $resolution]);
                if (null !== $rating) {
                    $this->call('POST', "{$url}/rate", ['rating' => $rating]);
                }
                if ('closed' === $step) {
                    $this->call('POST', "{$url}/close");
                }
            }
            // Âge du ticket : toutes ses dates reculent ensemble ; la prise en
            // charge et la résolution gardent un écart plausible.
            $this->em->getConnection()->executeStatement(
                'UPDATE hd_tickets SET created_at = created_at - make_interval(hours => :h), due_response_at = due_response_at - make_interval(hours => :h),
                    due_resolution_at = due_resolution_at - make_interval(hours => :h),
                    first_response_at = first_response_at - make_interval(hours => GREATEST(:h - 1, 0)),
                    resolved_at = resolved_at - make_interval(hours => GREATEST(:h / 2, 0)), closed_at = closed_at - make_interval(hours => GREATEST(:h / 3, 0))
                 WHERE id = :id',
                ['h' => (int) $hours, 'id' => $ticket['id']],
            );
            ++$count;
        }
        ($this->log)(sprintf('Service client : %d tickets', $count));
    }

    /**
     * Agenda : événements de la semaine en cours (et de la suivante) créés par
     * leur organisateur avec son propre jeton, puis réponses des invités.
     *
     * @param array<string, mixed>  $agenda
     * @param array<string, string> $people    clé du compte => identifiant
     * @param array<string, string> $customers clé du client => identifiant
     */
    private function loadAgenda(array $agenda, array $people, User $admin, array $customers): void
    {
        $tokens = [];
        $as = function (string $key) use (&$tokens, $people, $admin): void {
            if (!isset($tokens[$key])) {
                $user = 'admin' === $key ? $admin : $this->em->getRepository(User::class)->find($people[$key]);
                $tokens[$key] = $this->jwt->create($user);
            }
            $this->token = $tokens[$key];
        };
        $zone = new \DateTimeZone($agenda['timezone'] ?? 'UTC');
        $monday = new \DateTimeImmutable('monday this week', $zone);
        $adminToken = $this->token;
        $ids = [];
        try {
            foreach ($agenda['events'] as $key => [$title, $organizer, $day, $start, $end, $attendees, $options]) {
                if (!isset($people[$organizer])) {
                    continue;
                }
                $as($organizer);
                $date = $monday->modify("+{$day} days");
                $payload = ['title' => $title, 'timezone' => $zone->getName(), 'attendeeIds' => array_values(array_map(static fn (string $k) => $people[$k], array_filter($attendees, static fn (string $k) => isset($people[$k]))))];
                if (null === $start) {
                    $payload += ['allDay' => true, 'start' => $date->format('Y-m-d'), 'end' => $date->modify('+'.((int) $end - 1).' days')->format('Y-m-d')];
                } else {
                    $payload += ['start' => (new \DateTimeImmutable($date->format('Y-m-d').' '.$start, $zone))->format(\DATE_ATOM), 'end' => (new \DateTimeImmutable($date->format('Y-m-d').' '.$end, $zone))->format(\DATE_ATOM)];
                }
                foreach (['location', 'description', 'videoUrl', 'privacy'] as $field) {
                    if (isset($options[$field])) {
                        $payload[$field] = $options[$field];
                    }
                }
                if (isset($options['recurrence'])) {
                    $payload['recurrence'] = $options['recurrence'];
                    if (isset($options['until'])) {
                        $payload['recurrenceUntil'] = $monday->modify('+'.$options['until'].' days')->format('Y-m-d');
                    }
                }
                if (isset($options['customer'], $customers[$options['customer']])) {
                    $payload['record'] = ['module' => 'crm', 'resource' => 'customers', 'id' => $customers[$options['customer']]];
                }
                $ids[$key] = $this->call('POST', '/api/agenda/events', $payload, 201)['id'];
            }
            foreach ($agenda['responses'] ?? [] as [$event, $person, $status]) {
                if (isset($ids[$event], $people[$person])) {
                    $as($person);
                    $this->call('POST', "/api/agenda/events/{$ids[$event]}/respond", ['status' => $status]);
                }
            }
            ($this->log)(sprintf('Agenda : %d événements', count($ids)));
        } finally {
            $this->token = $adminToken;
        }
    }

    /**
     * Budget de l'année en cours : une ligne par rôle de compte du
     * référentiel de la société (le numéro vient du pack pays).
     *
     * @param array<string, mixed>  $budget
     * @param array<string, string> $analytic clé => identifiant du compte analytique
     */
    private function loadBudget(array $budget, array $analytic): void
    {
        $company = $this->em->getRepository(Company::class)->find($this->companyId);
        if (null === $company) {
            return;
        }
        $year = date('Y');
        $created = $this->call('POST', '/api/accounting/budgets/create', [
            'name' => $budget['name'].' '.$year, 'dateFrom' => "{$year}-01-01", 'dateTo' => "{$year}-12-31",
            'analyticAccountId' => null === $budget['analytic'] ? null : ($analytic[$budget['analytic']] ?? null),
        ], 201);
        $lines = 0;
        foreach ($budget['lines'] as $role => $amount) {
            $account = $this->em->getRepository(\App\Modules\Accounting\Domain\Entity\Account::class)->findOneBy(['company' => $company, 'code' => \App\Core\Localization\Localization::account($company, $role)]);
            if (null !== $account) {
                $this->call('POST', "/api/accounting/budgets/{$created['id']}/lines", ['accountId' => (string) $account->getId(), 'amount' => $amount], 201);
                ++$lines;
            }
        }
        ($this->log)(sprintf('Budget : %d lignes', $lines));
    }

    /**
     * Facturation récurrente : contrats créés, lignes, activés (sauf
     * brouillon) ; les échéances déjà arrivées sont facturées tout de suite,
     * comme le ferait la tâche automatique du matin.
     *
     * @param list<array<string, mixed>> $contracts
     * @param array<string, string>      $customers
     */
    private function loadRecurring(array $contracts, array $customers): void
    {
        $issued = 0;
        foreach ($contracts as $contract) {
            $created = $this->call('POST', '/api/accounting/recurring-invoices/create', [
                'name' => $contract['name'], 'customerId' => $customers[$contract['customer']], 'frequency' => $contract['frequency'],
                'startDate' => self::day($contract['day']), 'dueDays' => $contract['dueDays'] ?? 30, 'notes' => $contract['notes'] ?? null,
            ], 201);
            foreach ($contract['lines'] as [$description, $quantity, $price, $tax]) {
                $this->call('POST', "/api/accounting/recurring-invoices/{$created['id']}/lines", ['description' => $description, 'quantity' => $quantity, 'unitPrice' => $price, 'taxRate' => $tax], 201);
            }
            if (!($contract['draft'] ?? false)) {
                $this->call('POST', "/api/accounting/recurring-invoices/{$created['id']}/activate", [], 200);
                if ($contract['day'] <= 0) {
                    $issued += count($this->call('POST', "/api/accounting/recurring-invoices/{$created['id']}/generate", [], 201)['invoices']);
                }
            }
        }
        ($this->log)(sprintf('Facturation récurrente : %d contrats, %d factures émises', count($contracts), $issued));
    }

    /**
     * Banque : compte courant relié au journal de banque, relevé arrêté
     * quelques jours plus tôt, dont les mouvements sont ceux des règlements
     * passés en banque (libellés de la banque, date du lendemain) plus les
     * frais du scénario ; le rapprochement automatique fait le reste, les frais
     * restent à enregistrer depuis le relevé (parcours du guide).
     *
     * @param array<string, mixed> $bank
     */
    private function loadBank(array $bank, string $journal): void
    {
        $account = $this->call('POST', '/api/accounting/bank-accounts/create', [
            'name' => $bank['name'], 'bankName' => $bank['bankName'], 'accountNumber' => $bank['accountNumber'], 'journalId' => $journal,
        ], 201);
        $ledger = $this->em->getRepository(\App\Modules\Accounting\Domain\Entity\Journal::class)->find($journal)?->getDefaultAccount();
        $statementDate = self::day($bank['statementDay']);
        $lines = $this->em->createQueryBuilder()->select('l', 'e')->from(\App\Modules\Accounting\Domain\Entity\JournalEntryLine::class, 'l')->join('l.entry', 'e')
            ->where('l.account = :account AND e.company = :company AND e.status = :posted AND e.entryDate <= :until')
            ->setParameter('account', $ledger)->setParameter('company', $this->companyId)->setParameter('posted', \App\Modules\Accounting\Domain\Enum\EntryStatus::POSTED)
            ->setParameter('until', $statementDate)->orderBy('e.entryDate')->getQuery()->getResult();

        $statement = $this->call('POST', '/api/accounting/bank-statements/create', ['bankAccountId' => $account['id'], 'statementDate' => $statementDate, 'openingBalance' => 0], 201);
        $total = 0.0;
        foreach ($lines as $line) {
            $amount = round($line->getDebit() - $line->getCredit(), 2);
            $label = mb_strtoupper(($amount > 0 ? $bank['labels']['in'] : $bank['labels']['out']).' '.($line->getPartner() ?: $line->getEntry()->getLabel()));
            $date = \DateTimeImmutable::createFromInterface($line->getEntry()->getEntryDate())->modify('+1 day')->format('Y-m-d');
            $this->call('POST', "/api/accounting/bank-statements/{$statement['id']}/lines", ['lineDate' => min($date, $statementDate), 'label' => $label, 'amount' => $amount], 201);
            $total += $amount;
        }
        foreach ($bank['fees'] as [$day, $label, $amount]) {
            $this->call('POST', "/api/accounting/bank-statements/{$statement['id']}/lines", ['lineDate' => self::day($day), 'label' => $label, 'amount' => $amount], 201);
            $total += $amount;
        }
        $this->call('PUT', "/api/accounting/bank-statements/{$statement['id']}", ['closingBalance' => round($total, 2)]);
        $matched = $this->call('POST', "/api/accounting/bank-statements/{$statement['id']}/auto-match")['matched'];
        ($this->log)(sprintf('Banque : relevé de %d mouvements, %d rapprochés automatiquement', count($lines) + count($bank['fees']), $matched));
    }

    /**
     * Discussion : canaux (un public, un privé), conversation directe, messages
     * écrits par chacun avec ses propres droits (jeton de la personne),
     * mentions et réactions, remis aux heures passées. Un nom de canal déjà
     * pris (seconde démonstration) reçoit un numéro.
     *
     * @param array<string, mixed>  $discuss
     * @param array<string, string> $people  clé du compte => identifiant
     */
    private function loadDiscuss(array $discuss, array $people, User $admin): void
    {
        $tokens = [];
        $as = function (string $key) use (&$tokens, $people, $admin): void {
            if (!isset($tokens[$key])) {
                $user = 'admin' === $key ? $admin : $this->em->getRepository(User::class)->find($people[$key]);
                $tokens[$key] = $this->jwt->create($user);
            }
            $this->token = $tokens[$key];
        };
        $company = $this->companyId;
        $this->companyId = '';
        $adminToken = $this->token;
        try {
            $channels = [];
            foreach ($discuss['channels'] as $key => $spec) {
                $as($spec['owner']);
                $members = array_values(array_map(static fn (string $k) => $people[$k], array_filter($spec['members'], static fn (string $k) => isset($people[$k]))));
                for ($n = 1; !isset($channels[$key]) && $n < 50; ++$n) {
                    try {
                        $channels[$key] = $this->call('POST', '/api/discuss/channels', ['name' => 1 === $n ? $spec['name'] : $spec['name'].'-'.$n, 'description' => $spec['description'], 'kind' => $spec['kind'], 'memberIds' => $members], 201)['id'];
                    } catch (\RuntimeException $e) {
                        if (!str_contains($e->getMessage(), 'HTTP 422')) {
                            throw $e;
                        }
                    }
                }
            }
            $posted = [];
            foreach ($discuss['messages'] as [$where, $author, $minutes, $body, $mentions, $reaction]) {
                if (!isset($people[$author])) {
                    continue;
                }
                $as($author);
                if (str_starts_with($where, 'dm:')) {
                    $other = substr($where, 3);
                    $peer = 'admin' === $author ? $people[$other] : $people['admin'];
                    $channels[$where] ??= $this->call('POST', '/api/discuss/direct', ['userIds' => [$peer]])['id'];
                }
                $body = preg_replace_callback('/@\{(\w+)\}/', function (array $m) use ($people, $admin): string {
                    $user = 'admin' === $m[1] ? $admin : $this->em->getRepository(User::class)->find($people[$m[1]] ?? '');

                    return '@'.($user ? Discussion::name($user) : $m[1]);
                }, $body);
                $message = $this->call('POST', "/api/discuss/channels/{$channels[$where]}/messages", [
                    'body' => $body, 'mentions' => array_values(array_map(static fn (string $k) => $people[$k], array_filter($mentions, static fn (string $k) => isset($people[$k])))),
                ], 201);
                if (null !== $reaction && isset($people[$reaction[1]])) {
                    $as($reaction[1]);
                    $this->call('POST', "/api/discuss/messages/{$message['id']}/reactions", ['emoji' => $reaction[0]]);
                }
                $posted[] = [$message['id'], $channels[$where], $minutes];
            }
            // Remise aux heures passées (l'ordre d'écriture est déjà le bon).
            $connection = $this->em->getConnection();
            foreach ($posted as [$id, $channel, $minutes]) {
                $at = (new \DateTimeImmutable())->modify("-{$minutes} minutes")->format('Y-m-d H:i:s');
                $connection->executeStatement('UPDATE dsc_messages SET created_at = :at WHERE id = :id', ['at' => $at, 'id' => $id]);
                $connection->executeStatement('UPDATE dsc_channels SET last_message_at = (SELECT MAX(created_at) FROM dsc_messages WHERE channel_id = :c) WHERE id = :c', ['c' => $channel]);
            }
            $connection->executeStatement("UPDATE dsc_messages SET created_at = created_at - INTERVAL '200 minutes' WHERE kind = 'system' AND channel_id IN (?)", [array_values(array_unique(array_column($posted, 1)))], [\Doctrine\DBAL\ArrayParameterType::STRING]);
            ($this->log)(sprintf('Discussion : %d conversations, %d messages', count($channels), count($posted)));
        } finally {
            $this->token = $adminToken;
            $this->companyId = $company;
        }
    }

    /**
     * Espace loisirs : réglages, attractions, formules et tarifs ; jours de
     * ventes passés (billets lus au contrôle, sessions de caisse fermées et
     * comptabilisées sauf la veille), remis à leur date et à leurs heures ;
     * puis la journée en cours (ventes, entrées, refus, billets portés sur une
     * chambre, séance de spa) et les réservations de groupe.
     *
     * @param array<string, mixed> $ticketing
     */
    private function loadTicketing(array $ticketing, callable $count): void
    {
        $settings = $this->call('GET', '/api/ticketing/settings')['data'][0];
        $this->call('PUT', "/api/ticketing/settings/{$settings['id']}", $ticketing['settings']);
        $register = $settings['cashRegister']['id'];
        $this->call('PUT', "/api/pos/registers/{$register}", ['defaultFloat' => $ticketing['float'] ?? 0, 'location' => $ticketing['settings']['venueName'] ?? null, 'receiptHeader' => $ticketing['settings']['venueName'] ?? null]);

        $attractions = [];
        $position = 0;
        foreach ($ticketing['attractions'] as $key => $attraction) {
            $attractions[$key] = $this->call('POST', '/api/ticketing/attractions/create', $attraction + ['position' => $position++], 201)['id'];
            $count('attractions');
        }
        // Formule : identifiant et tarifs par nom.
        $offers = [];
        $position = 0;
        foreach ($ticketing['offers'] as $key => [$name, $kind, $covered, $rates, $options]) {
            $id = $this->call('POST', '/api/ticketing/offers/create', ['name' => $name, 'kind' => $kind, 'position' => $position++,
                'attractionIds' => array_map(static fn (string $a): string => $attractions[$a], $covered)] + $options, 201)['id'];
            foreach ($rates as $i => [$rate, $price, $weekend]) {
                $this->call('POST', "/api/ticketing/offers/{$id}/lines", ['name' => $rate, 'price' => $price, 'weekendPrice' => $weekend, 'position' => $i], 201);
            }
            $offers[$key] = ['id' => $id, 'rates' => array_column($this->call('GET', "/api/ticketing/offers/{$id}")['rates'], 'id', 'name')];
            $count('ticket_offers');
        }

        // Vente rejouée au guichet : billets, règlement (espèces arrondies au billet), entrées au contrôle.
        $pay = function (string $order, array $methods): array {
            $due = (float) $this->call('GET', "/api/ticketing/orders/{$order}")['balance'];
            $payments = [];
            foreach ($methods as $i => $method) {
                $last = $i === count($methods) - 1;
                $amount = $last ? $due - array_sum(array_column($payments, 'amount')) : floor($due / 2 / 100) * 100;
                $payments[] = ['method' => $method, 'amount' => 'cash' === $method && $last ? ceil($amount / 1000) * 1000 : $amount];
            }

            return $this->call('POST', "/api/ticketing/orders/{$order}/pay", ['payments' => $payments], 201)['tickets'];
        };
        // Entrées : chaque billet d'une ligne passe aux attractions prévues.
        $enter = function (array $tickets, array $items) use ($attractions): array {
            $scans = [];
            $index = 0;
            foreach ($items as [, , $quantity, $visits]) {
                for ($n = 0; $n < $quantity; ++$n) {
                    $ticket = $tickets[$index++] ?? null;
                    foreach (null === $ticket ? [] : $visits as $visit) {
                        $scans[] = $this->call('POST', '/api/ticketing/gate/scan', ['code' => $ticket['code'], 'attractionId' => $attractions[$visit]])['scannedAt'] ?? null;
                    }
                }
            }

            return $scans;
        };
        $sell = function (array $items, ?string $customer = null) use ($offers): string {
            $order = $this->call('POST', '/api/ticketing/orders/create', array_filter(['customerName' => $customer]), 201)['id'];
            foreach ($items as [$offer, $rate, $quantity]) {
                $this->call('POST', "/api/ticketing/orders/{$order}/items", ['offerId' => $offers[$offer]['id'], 'rateId' => $offers[$offer]['rates'][$rate], 'quantity' => $quantity], 201);
            }

            return $order;
        };

        // Journées passées, de la plus ancienne à la veille.
        $days = min((int) ($ticketing['historyDays'] ?? 0), (int) date('z'));
        $baskets = $ticketing['baskets'];
        $db = $this->em->getConnection();
        for ($day = $days; $day >= 1; --$day) {
            $session = $this->call('POST', '/api/pos/sessions/create', ['registerId' => $register], 201);
            $orders = [];
            // Plus de monde le week-end : 4 à 7 ventes.
            $day0 = (new \DateTimeImmutable('today'))->modify("-{$day} days");
            $served = ((int) $day0->format('N') >= 6 ? 6 : 4) + $day % 2;
            for ($n = 0; $n < $served; ++$n) {
                [$items, $methods] = $baskets[($day + $n) % count($baskets)];
                $order = $sell($items);
                $enter($pay($order, $methods), $items);
                $orders[] = $order;
                $count('ticket_orders');
            }
            $live = $this->call('GET', "/api/pos/sessions/{$session['id']}");
            $this->call('POST', "/api/pos/sessions/{$session['id']}/close", ['countedCash' => $live['expectedCashNow']]);

            // Remise à la date et aux heures d'ouverture : ventes de 9 h à 17 h, entrées dans la foulée.
            $shift = sprintf('%d days', $day);
            $db->executeStatement('UPDATE pos_sessions SET opened_at = :open, closed_at = :close WHERE id = :id', ['open' => $day0->setTime(8, 30)->format('Y-m-d H:i:s'), 'close' => $day0->setTime(20, 15)->format('Y-m-d H:i:s'), 'id' => $session['id']]);
            foreach ($orders as $n => $order) {
                [$hour, $minute] = [[9, 20], [10, 5], [11, 40], [13, 10], [14, 35], [15, 50], [16, 45]][$n % 7];
                $at = $day0->setTime($hour, ($minute + 3 * $day) % 60);
                $db->executeStatement('UPDATE tkt_orders SET visit_date = :d, opened_at = :o, paid_at = :p WHERE id = :id', ['d' => $at->format('Y-m-d'), 'o' => $at->format('Y-m-d H:i:s'), 'p' => $at->modify('+2 minutes')->format('Y-m-d H:i:s'), 'id' => $order]);
                $db->executeStatement("UPDATE pos_payments SET paid_at = :p WHERE source = 'ticketing' AND source_id = :id", ['p' => $at->modify('+2 minutes')->format('Y-m-d H:i:s'), 'id' => $order]);
                $db->executeStatement("UPDATE tkt_tickets SET valid_from = valid_from - INTERVAL '{$shift}', valid_until = valid_until - INTERVAL '{$shift}', last_used_at = :u WHERE ticket_order_id = :id", ['u' => $at->modify('+40 minutes')->format('Y-m-d H:i:s'), 'id' => $order]);
                // Entrées : de 10 minutes après la vente, de quart d'heure en quart d'heure.
                $db->executeStatement("UPDATE tkt_scans s SET scanned_at = CAST(:at AS TIMESTAMP) + (r.rn * INTERVAL '15 minutes') FROM (SELECT s2.id, ROW_NUMBER() OVER (ORDER BY s2.scanned_at) AS rn FROM tkt_scans s2 JOIN tkt_tickets t ON t.id = s2.ticket_id WHERE t.ticket_order_id = :id) r WHERE r.id = s.id",
                    ['at' => $at->modify('-5 minutes')->format('Y-m-d H:i:s'), 'id' => $order]);
            }
            $this->em->clear();
            if ($day > 1) {
                $this->call('POST', "/api/pos/sessions/{$session['id']}/post");
            }
            $count('cash_sessions');
        }

        // Journée en cours : caisse ouverte, ventes à tous les stades.
        $this->call('POST', '/api/pos/sessions/create', ['registerId' => $register], 201);
        $guests = [];
        foreach ($this->call('GET', '/api/ticketing/orders/room-guests')['data'] ?? [] as $guest) {
            $guests[$guest['label']] = $guest['id'];
        }
        $issued = [];
        foreach ($ticketing['today'] as $sale) {
            $items = $sale['items'];
            if ($sale['slot'] ?? false) {
                // Séance de spa : premier créneau encore libre aujourd'hui (aucune si le spa est fermé ou la journée finie).
                [$offer, $rate, $quantity] = $items[0];
                $slots = $this->call('GET', "/api/ticketing/attractions/{$attractions['spa']}/slots")['slots'] ?? [];
                $free = array_values(array_filter($slots, static fn (array $s): bool => !$s['past'] && (null === $s['left'] || $s['left'] >= $quantity)))[0] ?? null;
                if (null === $free) {
                    continue;
                }
                $order = $this->call('POST', '/api/ticketing/orders/create', array_filter(['customerName' => $sale['customer'] ?? null]), 201)['id'];
                $this->call('POST', "/api/ticketing/orders/{$order}/items", ['offerId' => $offers[$offer]['id'], 'rateId' => $offers[$offer]['rates'][$rate], 'quantity' => $quantity, 'slotStart' => $free['start']], 201);
            } else {
                $order = $sell($items, $sale['customer'] ?? null);
            }
            $tickets = [];
            if (isset($sale['pay'])) {
                $tickets = $pay($order, $sale['pay']);
            } elseif (isset($sale['room'])) {
                $reservation = null;
                foreach ($guests as $label => $guestId) {
                    if (str_contains($label, $sale['room'])) {
                        $reservation = $guestId;
                    }
                }
                if (null === $reservation) {
                    $this->call('POST', "/api/ticketing/orders/{$order}/cancel", ['reason' => 'Client parti']);
                    continue;
                }
                $tickets = $this->call('POST', "/api/ticketing/orders/{$order}/charge-to-room", ['reservationId' => $reservation], 201)['tickets'];
            }
            if ([] !== $tickets) {
                $enter($tickets, $items);
                $issued[] = $tickets;
            }
            $count('ticket_orders');
        }
        // Refus au contrôle : un billet d'entrée relu, un pass repassé aussitôt (anti-retour), un code inconnu.
        if (($ticketing['refusals'] ?? false) && isset($issued[1][0], $issued[0][0])) {
            $this->call('POST', '/api/ticketing/gate/scan', ['code' => $issued[1][0]['code'], 'attractionId' => $attractions['piscine']]);
            $this->call('POST', '/api/ticketing/gate/scan', ['code' => $issued[0][0]['code'], 'attractionId' => $attractions['toboggan']]);
            $this->call('POST', '/api/ticketing/gate/scan', ['code' => 'XK7P-4MQ2-ZT', 'attractionId' => $attractions['toboggan']]);
        }
        // Entrées du jour étalées depuis l'ouverture jusqu'à maintenant.
        $now = new \DateTimeImmutable();
        $opening = $now->setTime(9, 0);
        if ($now > $opening) {
            $db->executeStatement("UPDATE tkt_scans s SET scanned_at = CAST(:from AS TIMESTAMP) + (r.rn * (CAST(:span AS INTEGER) / r.total) * INTERVAL '1 second') FROM (SELECT id, ROW_NUMBER() OVER (ORDER BY scanned_at) AS rn, COUNT(*) OVER () AS total FROM tkt_scans WHERE company_id = :company AND scanned_at >= :today) r WHERE r.id = s.id",
                ['from' => $opening->format('Y-m-d H:i:s'), 'span' => $now->getTimestamp() - $opening->getTimestamp() - 60, 'company' => $this->companyId, 'today' => $now->format('Y-m-d')]);
        }

        // Réservations de groupe.
        foreach ($ticketing['groups'] as $group) {
            $booking = $this->call('POST', '/api/ticketing/bookings/create', array_filter([
                'organisation' => $group['organisation'], 'contactName' => $group['contactName'] ?? null, 'phone' => $group['phone'] ?? null, 'email' => $group['email'] ?? null,
                'visitDate' => self::day($group['day']), 'arrivalTime' => $group['time'], 'participants' => $group['participants'],
                'rateId' => $offers[$group['offer']]['rates'][$group['rate']], 'notes' => $group['notes'] ?? null,
            ], static fn ($v) => null !== $v), 201);
            if (($group['confirm'] ?? false) || isset($group['arrive'])) {
                $this->call('POST', "/api/ticketing/bookings/{$booking['id']}/confirm");
            }
            if (isset($group['deposit'])) {
                [$method, $amount] = $group['deposit'];
                $this->call('POST', "/api/ticketing/bookings/{$booking['id']}/deposit", ['method' => $method] + ('required' === $amount ? [] : ['amount' => $amount]), 201);
            }
            if (isset($group['arrive'])) {
                $order = $this->call('POST', "/api/ticketing/bookings/{$booking['id']}/arrive", ['present' => $group['arrive']])['id'];
                $tickets = $pay($order, $group['pay'] ?? ['cash']);
                $enter($tickets, [[$group['offer'], $group['rate'], count($tickets), $ticketing['offers'][$group['offer']][2]]]);
            }
            $count('group_bookings');
        }
        ($this->log)(sprintf('Loisirs : %d attractions, %d formules, %d jours de ventes, %d groupes', count($attractions), count($offers), $days, count($ticketing['groups'])));
    }

    /**
     * Gestion locative : propriétaires, biens, lots, locataires ; chaque bail
     * est mis en vigueur à sa date (les loyers sont appelés depuis l'entrée),
     * puis ses loyers échus sont réglés selon le profil du locataire (à
     * l'heure, en retard, en partie) ; une sortie avec restitution du dépôt ;
     * dépenses, relevés de gérance du mois dernier.
     *
     * @param array<string, mixed> $estate
     */
    private function loadEstate(array $estate): void
    {
        $settings = $this->call('GET', '/api/estate/settings')['data'][0]['id'];
        $this->call('PUT', "/api/estate/settings/{$settings}", $estate['settings']);
        $today = new \DateTimeImmutable('today');
        $firstOfMonth = $today->modify('first day of this month');
        $monthDay = static fn (array $at): \DateTimeImmutable => $firstOfMonth->modify(sprintf('%+d months', -$at[0]))->modify(sprintf('+%d days', $at[1] - 1));

        $owners = [];
        foreach ($estate['owners'] as $key => $owner) {
            $owners[$key] = $this->call('POST', '/api/estate/owners/create', $owner, 201)['id'];
        }
        $properties = [];
        foreach ($estate['properties'] as $key => $property) {
            $properties[$key] = $this->call('POST', '/api/estate/properties/create', ['ownerId' => $owners[$property['owner']]] + array_diff_key($property, ['owner' => true]), 201)['id'];
        }
        $units = [];
        foreach ($estate['units'] as [$property, $reference, $kind, $floor, $area, $rooms, $rent, $charges]) {
            $units[$property.'/'.$reference] = ['rent' => $rent + $charges] + $this->call('POST', '/api/estate/units/create', array_filter([
                'propertyId' => $properties[$property], 'reference' => $reference, 'kind' => $kind, 'floor' => $floor ?: null,
                'area' => $area, 'rooms' => $rooms ?: null, 'rent' => $rent, 'charges' => $charges,
            ], static fn ($v) => null !== $v), 201);
        }
        $tenants = [];
        foreach ($estate['tenants'] as $key => $tenant) {
            $tenants[$key] = $this->call('POST', '/api/estate/tenants/create', $tenant, 201)['id'];
        }

        $paid = 0;
        foreach ($estate['leases'] as $spec) {
            $unit = $units[$spec['unit']];
            $months = 'quarterly' === ($spec['frequency'] ?? 'monthly') ? 3 : 1;
            $deposit = $unit['rent'] * ($spec['depositMonths'] ?? 0);
            $draft = (bool) ($spec['draft'] ?? false);
            $lease = $this->call('POST', '/api/estate/leases/create', array_filter([
                'unitId' => $unit['id'], 'tenantId' => $tenants[$spec['tenant']],
                'startDate' => $monthDay($spec['start'])->format('Y-m-d'),
                'endDate' => isset($spec['endInDays']) ? self::day((int) $spec['endInDays']) : null,
                'signedOn' => $monthDay($spec['start'])->modify('-7 days')->format('Y-m-d'),
                'kind' => $spec['kind'] ?? 'residential', 'frequency' => $spec['frequency'] ?? 'monthly',
                'depositAmount' => $deposit, 'depositPaid' => $draft ? 0 : $deposit,
            ], static fn ($v) => null !== $v), 201);
            if ($draft) {
                continue;
            }
            $this->call('POST', "/api/estate/leases/{$lease['id']}/activate");
            if (isset($spec['exit'])) {
                $this->call('POST', "/api/estate/leases/{$lease['id']}/terminate", ['terminationDate' => $monthDay($spec['exit'])->format('Y-m-d'), 'terminationReason' => $spec['exitReason'] ?? null]);
            }

            // Loyers échus, du plus ancien au plus récent, réglés selon le profil du locataire.
            $calls = array_values(array_filter(
                $this->call('GET', "/api/estate/rent-calls?leaseId={$lease['id']}&limit=100&sort=periodStart&direction=asc")['data'],
                static fn (array $c): bool => 'cancelled' !== $c['status'] && substr((string) $c['dueDate'], 0, 10) <= $today->format('Y-m-d'),
            ));
            $last = count($calls) - 1;
            foreach ($calls as $i => $call) {
                $amount = (float) $call['balance'];
                $amount = match ($spec['pay']) {
                    'late' => $i >= $last - 1 ? 0.0 : $amount,
                    'late1' => $i === $last ? 0.0 : $amount,
                    'partial' => $i === $last ? round($amount / 2, -3) : $amount,
                    default => $amount,
                };
                if ($amount <= 0) {
                    continue;
                }
                $date = min((new \DateTimeImmutable(substr((string) $call['dueDate'], 0, 10)))->modify(sprintf('+%d days', $i % 4)), $today);
                $this->call('POST', "/api/estate/rent-calls/{$call['id']}/payments", [
                    'amount' => $amount, 'method' => $spec['method'] ?? 'cash', 'paymentDate' => $date->format('Y-m-d'),
                    'reference' => 'cash' === ($spec['method'] ?? 'cash') ? null : strtoupper(substr((string) ($spec['method'] ?? ''), 0, 2)).'-'.$date->format('ymd').'-'.($i + 1),
                ], 201);
                ++$paid;
            }
            if (isset($spec['exit']) && $deposit > 0) {
                $this->call('POST', "/api/estate/leases/{$lease['id']}/return-deposit", ['amount' => $deposit - (float) ($spec['retained'] ?? 0)]);
            }
        }

        foreach ($estate['expenses'] as [$property, $unit, $daysAgo, $category, $label, $supplier, $amount, $chargeable]) {
            $this->call('POST', '/api/estate/expenses/create', array_filter([
                'propertyId' => $properties[$property], 'unitId' => null === $unit ? null : $units[$property.'/'.$unit]['id'],
                'expenseDate' => self::day(-$daysAgo), 'category' => $category, 'label' => $label, 'supplier' => $supplier,
                'amount' => $amount, 'chargeable' => $chargeable,
            ], static fn ($v) => null !== $v), 201);
        }

        // Relevés de gérance du mois dernier.
        $from = $firstOfMonth->modify('-1 month');
        foreach ($estate['statements'] as [$owner, $state]) {
            $statement = $this->call('POST', '/api/estate/owner-statements/create', ['ownerId' => $owners[$owner], 'periodStart' => $from->format('Y-m-d'), 'periodEnd' => $from->modify('last day of this month')->format('Y-m-d')], 201);
            if ('draft' === $state) {
                continue;
            }
            $this->call('POST', "/api/estate/owner-statements/{$statement['id']}/validate");
            if ('paid' === $state) {
                $this->call('POST', "/api/estate/owner-statements/{$statement['id']}/pay", ['paidOn' => min($firstOfMonth->modify('+4 days'), $today)->format('Y-m-d'), 'paymentReference' => 'VIR-'.$from->format('Ym').'-'.strtoupper($owner)]);
            }
        }

        ($this->log)(sprintf('Immobilier : %d biens, %d lots, %d baux, %d loyers réglés', count($properties), count($units), count($estate['leases']), $paid));

        if (isset($estate['sales'])) {
            $this->loadEstateSales($estate['sales'], $owners);
        }
        if (isset($estate['syndic'])) {
            $this->loadEstateSyndic($estate['syndic'], $owners);
        }
        if (isset($estate['promotion'])) {
            $this->loadEstatePromotion($estate['promotion']);
        }
    }

    /**
     * Transaction : vendeurs et biens confiés, acquéreurs, mandats mis en vente,
     * visites (faites avec compte rendu, ou à venir), offres (acceptée, refusée,
     * en attente) et vente conclue, rejouées par l'API dans l'ordre de l'agence.
     *
     * @param array<string, mixed>  $sales
     * @param array<string, string> $owners
     */
    private function loadEstateSales(array $sales, array $owners): void
    {
        foreach ($sales['owners'] as $key => $owner) {
            $owners[$key] = $this->call('POST', '/api/estate/owners/create', $owner, 201)['id'];
        }
        $properties = [];
        foreach ($sales['properties'] as $key => $property) {
            $properties[$key] = $this->call('POST', '/api/estate/properties/create', ['ownerId' => $owners[$property['owner']]] + array_diff_key($property, ['owner' => true]), 201)['id'];
        }
        $buyers = [];
        foreach ($sales['buyers'] as $key => $buyer) {
            $buyers[$key] = $this->call('POST', '/api/estate/buyers/create', $buyer, 201)['id'];
        }
        $mandates = [];
        $steps = [];
        foreach ($sales['mandates'] as $key => [$property, $title, $kind, $price, $rate, $area, $rooms, $since, $description, $step]) {
            $mandates[$key] = $this->call('POST', '/api/estate/mandates/create', array_filter([
                'propertyId' => $properties[$property], 'title' => $title, 'kind' => $kind, 'askingPrice' => $price, 'commissionRate' => $rate,
                'area' => $area, 'rooms' => $rooms ?: null, 'startDate' => self::day(-$since), 'endDate' => self::day(90 - $since), 'description' => $description,
            ], static fn ($v) => null !== $v), 201)['id'];
            $steps[$key] = $step;
            if ('draft' !== $step) {
                $this->call('POST', "/api/estate/mandates/{$mandates[$key]}/activate");
            }
        }
        foreach ($sales['visits'] as [$mandate, $buyer, $days, $time, $state, $interest, $feedback]) {
            $visit = $this->call('POST', '/api/estate/visits/create', [
                'mandateId' => $mandates[$mandate], 'buyerId' => $buyers[$buyer], 'scheduledAt' => self::day($days).'T'.$time, 'durationMinutes' => 45, 'agentName' => 'Ange Kouassi',
            ], 201);
            if ('done' === $state) {
                $this->call('POST', "/api/estate/visits/{$visit['id']}/done", ['interest' => $interest, 'feedback' => $feedback]);
            }
        }
        foreach ($sales['offers'] as [$mandate, $buyer, $amount, $daysAgo, $outcome]) {
            $offer = $this->call('POST', '/api/estate/offers/create', [
                'mandateId' => $mandates[$mandate], 'buyerId' => $buyers[$buyer], 'amount' => $amount,
                'offerDate' => self::day(-$daysAgo), 'validUntil' => self::day(15 - $daysAgo),
                'conditions' => 'loan' === ($sales['buyers'][$buyer]['financing'] ?? null) ? 'Sous réserve de l\'obtention du prêt bancaire.' : null,
            ], 201);
            match ($outcome) {
                'accepted' => $this->call('POST', "/api/estate/offers/{$offer['id']}/accept"),
                'rejected' => $this->call('POST', "/api/estate/offers/{$offer['id']}/reject", ['decisionNote' => 'Montant trop éloigné du prix demandé.']),
                default => null,
            };
        }
        foreach ($sales['sold'] as [$mandate, $daysAgo, $notary]) {
            $this->call('POST', "/api/estate/mandates/{$mandates[$mandate]}/sell", ['saleDate' => self::day(-$daysAgo), 'notary' => $notary]);
        }

        ($this->log)(sprintf('Transaction : %d mandats, %d acquéreurs, %d visites, %d offres', count($mandates), count($buyers), count($sales['visits']), count($sales['offers'])));
    }

    /**
     * Syndic : la copropriété, ses copropriétaires et leurs lots, la provision
     * du trimestre (réglée par une partie des copropriétaires), les travaux
     * votés (échus, en partie impayés), l'assemblée tenue et la prochaine,
     * convoquée.
     *
     * @param array<string, mixed>  $syndic
     * @param array<string, string> $owners
     */
    private function loadEstateSyndic(array $syndic, array $owners): void
    {
        $condo = $this->call('POST', '/api/estate/condominiums/create', $syndic['condominium'], 201)['id'];
        foreach ($syndic['coOwners'] as $key => $owner) {
            $owners[$key] = $this->call('POST', '/api/estate/owners/create', $owner, 201)['id'];
        }
        foreach ($syndic['lots'] as [$reference, $kind, $floor, $area, $shares, $owner]) {
            $this->call('POST', '/api/estate/co-owner-lots/create', ['condominiumId' => $condo, 'reference' => $reference, 'kind' => $kind, 'floor' => $floor, 'area' => $area, 'shares' => $shares, 'ownerId' => $owners[$owner]], 201);
        }

        $agDate = null;
        foreach ($syndic['meetings'] as $spec) {
            $meeting = $this->call('POST', '/api/estate/meetings/create', [
                'condominiumId' => $condo, 'kind' => $spec['kind'], 'meetingDate' => self::day($spec['days']).'T'.$spec['time'], 'location' => $spec['location'], 'agenda' => $spec['agenda'],
            ], 201);
            $this->call('POST', "/api/estate/meetings/{$meeting['id']}/convene");
            if ('held' === $spec['state']) {
                $this->call('POST', "/api/estate/meetings/{$meeting['id']}/hold", ['attendanceShares' => $spec['attendance'], 'minutes' => $spec['minutes']]);
                $agDate = (new \DateTimeImmutable(self::day($spec['days'])))->format('d/m/Y');
            }
        }

        // Provision du trimestre en cours : répartie, puis réglée par une partie des copropriétaires.
        $byOwner = array_flip(array_map('strval', $owners));
        $pay = function (string $callId, array $payers, int $daysAgo) use ($byOwner): int {
            $n = 0;
            foreach ($this->call('GET', "/api/estate/fund-calls/{$callId}")['sharesList'] as $share) {
                if (in_array($byOwner[(string) ($share['owner']['id'] ?? '')] ?? null, $payers, true)) {
                    $this->call('PUT', "/api/estate/fund-calls/shares/{$share['id']}", ['paidOn' => self::day(-max(0, $daysAgo - $n % 3)), 'method' => 0 === $n % 2 ? 'bank_transfer' : 'mobile_money']);
                    ++$n;
                }
            }

            return $n;
        };
        $provision = $this->call('POST', "/api/estate/condominiums/{$condo}/call-budget", ['date' => self::day(0)], 201);
        $paid = $pay($provision['id'], $syndic['provisionPaid'], 2);

        // Travaux votés : appel échu, une partie des copropriétaires n'a pas encore payé.
        [$label, $amount, $due, $payers] = $syndic['works'];
        $works = $this->call('POST', '/api/estate/fund-calls/create', [
            'condominiumId' => $condo, 'kind' => 'works', 'label' => str_replace('{agDate}', (string) $agDate, $label), 'amount' => $amount, 'dueDate' => self::day($due),
        ], 201);
        $this->call('POST', "/api/estate/fund-calls/{$works['id']}/issue");
        $paid += $pay($works['id'], $payers, -$due + 5);

        ($this->log)(sprintf('Syndic : %d lots, 2 appels de fonds, %d parts réglées, %d assemblées', count($syndic['lots']), $paid, count($syndic['meetings'])));
    }

    /**
     * Promotion : programmes et lots, acquéreurs, réservations à tous les
     * stades (brouillon, réservée avec échéances appelées et réglées ou en
     * retard, acte signé, désistement qui remet le lot en vente).
     *
     * @param array<string, mixed> $promotion
     */
    private function loadEstatePromotion(array $promotion): void
    {
        $programs = [];
        foreach ($promotion['programs'] as $key => $program) {
            $programs[$key] = $this->call('POST', '/api/estate/programs/create', [
                'launchDate' => self::day($program['launch']), 'deliveryDate' => self::day($program['delivery']),
            ] + array_diff_key($program, ['launch' => true, 'delivery' => true]), 201)['id'];
        }
        $lots = [];
        foreach ($promotion['lots'] as [$program, $reference, $kind, $building, $floor, $area, $rooms, $price]) {
            $lots[$program.'/'.$reference] = $this->call('POST', '/api/estate/program-lots/create', array_filter([
                'programId' => $programs[$program], 'reference' => $reference, 'kind' => $kind, 'building' => $building ?: null, 'floor' => $floor ?: null,
                'area' => $area, 'rooms' => $rooms, 'price' => $price,
            ], static fn ($v) => null !== $v), 201)['id'];
        }
        foreach ($promotion['blocked'] as $lot) {
            $this->call('POST', "/api/estate/program-lots/{$lots[$lot]}/block");
        }
        $buyers = [];
        foreach ($promotion['buyers'] as $key => $buyer) {
            $buyers[$key] = $this->call('POST', '/api/estate/buyers/create', $buyer, 201)['id'];
        }

        foreach ($promotion['reservations'] as [$lot, $buyer, $discount, $since, $calls, $paidCount, $deed, $state]) {
            $res = $this->call('POST', '/api/estate/reservations/create', ['lotId' => $lots[$lot], 'buyerId' => $buyers[$buyer], 'reservationDate' => self::day(-$since), 'discount' => $discount], 201);
            if ('draft' === $state) {
                continue;
            }
            $this->call('POST', "/api/estate/reservations/{$res['id']}/reserve");
            foreach (array_slice($calls, 1) as $daysAgo) {
                $this->call('POST', "/api/estate/reservations/{$res['id']}/call", ['date' => self::day(-$daysAgo)]);
            }
            $installments = $this->call('GET', "/api/estate/reservations/{$res['id']}")['installmentsList'];
            foreach (array_slice($installments, 0, $paidCount) as $k => $installment) {
                $this->call('PUT', "/api/estate/reservations/installments/{$installment['id']}", ['paidOn' => self::day(-$calls[$k] + 10), 'method' => 'bank_transfer', 'reference' => 'VIR-'.($k + 1)]);
            }
            if (null !== $deed) {
                $this->call('POST', "/api/estate/reservations/{$res['id']}/deed", ['deedDate' => self::day(-$deed), 'notary' => 'Me Kacou Rosine']);
            }
            if ('cancelled' === $state) {
                $this->call('POST', "/api/estate/reservations/{$res['id']}/cancel", ['cancelReason' => 'Désistement : prêt refusé par la banque.']);
            }
        }

        ($this->log)(sprintf('Promotion : %d programmes, %d lots, %d réservations', count($programs), count($lots), count($promotion['reservations'])));
    }

    /** Le module est-il installé sur cette instance ? */
    private function installed(string $code): bool
    {
        $module = $this->em->getRepository(\App\Entity\Module::class)->findOneBy(['code' => $code]);

        return null !== $module && $module->isInstalled() && $module->isEnabled();
    }

    /**
     * Hôtel : réglages, types, chambres, saison, clients, puis les séjours
     * rejoués comme à la réception (arrivée, folio, règlements, départ).
     *
     * @param array<string, mixed> $hotel
     */
    private function loadHotel(array $hotel, callable $count): void
    {
        $settings = $this->call('GET', '/api/hotel/settings')['data'][0]['id'];
        $this->call('PUT', "/api/hotel/settings/{$settings}", $hotel['settings']);

        $types = [];
        foreach ($hotel['roomTypes'] as $key => $type) {
            $types[$key] = $this->call('POST', '/api/hotel/room-types/create', $type, 201)['id'];
        }
        $rooms = [];
        foreach ($hotel['rooms'] as [$number, $floor, $type]) {
            $rooms[$number] = $this->call('POST', '/api/hotel/rooms/create', ['number' => $number, 'floor' => $floor, 'roomTypeId' => $types[$type]], 201)['id'];
            $count('rooms');
        }
        foreach ($hotel['seasons'] ?? [] as $season) {
            $this->call('POST', '/api/hotel/rates/create', ['name' => $season['name'], 'roomTypeId' => $types[$season['type']], 'startDate' => self::day($season['from']), 'endDate' => self::day($season['to']), 'rate' => $season['rate']], 201);
        }
        $guests = [];
        foreach ($hotel['guests'] as $key => $guest) {
            $guests[$key] = $this->call('POST', '/api/hotel/guests/create', $guest, 201)['id'];
        }

        foreach ($hotel['stays'] as $stay) {
            $created = $this->call('POST', '/api/hotel/reservations/create', array_filter([
                'guestId' => $guests[$stay['guest']], 'roomTypeId' => $types[$stay['type']], 'roomId' => isset($stay['room']) ? $rooms[$stay['room']] : null,
                'arrivalDate' => self::day($stay['from']), // Un départ aujourd'hui s'enregistre après l'arrivée : le séjour est d'abord prévu jusqu'à demain.
                'departureDate' => self::day(($stay['in'] ?? false) && $stay['to'] <= 0 ? 1 : max($stay['to'], $stay['from'] + 1)),
                'adults' => $stay['adults'] ?? 1, 'children' => $stay['children'] ?? 0, 'source' => $stay['source'] ?? 'direct',
                'billTo' => $stay['billTo'] ?? null, 'specialRequests' => $stay['specialRequests'] ?? null, 'status' => ($stay['tentative'] ?? false) ? 'tentative' : null,
            ], static fn ($v) => null !== $v), 201);
            $id = $created['id'];
            if ($stay['in'] ?? false) {
                $this->call('POST', "/api/hotel/reservations/{$id}/check-in");
                // Départ du jour : le séjour se termine aujourd'hui, après la nuit d'hier.
                if ($stay['to'] <= 0) {
                    $this->call('PUT', "/api/hotel/reservations/{$id}", ['departureDate' => self::day(0)], 200);
                }
            }
            foreach ($stay['charges'] ?? [] as [$category, $description, $quantity, $price]) {
                $this->call('POST', "/api/hotel/reservations/{$id}/lines", ['category' => $category, 'description' => $description, 'quantity' => $quantity, 'unitPrice' => $price], 201);
            }
            foreach ($stay['payments'] ?? [] as [$method, $amount]) {
                if ('full' === $amount) {
                    $amount = $this->call('GET', "/api/hotel/reservations/{$id}")['balance'];
                }
                $this->call('POST', "/api/hotel/reservations/{$id}/payments", ['amount' => $amount, 'method' => $method], 201);
            }
            if ($stay['out'] ?? false) {
                $this->call('POST', "/api/hotel/reservations/{$id}/check-out");
            }
            $count('stays');
        }

        // État de l'étage : chambre à nettoyer, chambre en maintenance.
        foreach ($hotel['rooms'] as $room) {
            if (isset($room[3])) {
                $this->call('POST', "/api/hotel/rooms/{$rooms[$room[0]]}/".('out_of_order' === $room[3] ? 'out-of-order' : 'dirty'));
            }
        }
        ($this->log)(sprintf('Hôtel : %d chambres, %d séjours', count($rooms), count($hotel['stays'])));
    }

    /**
     * Restaurant : réglages, caisses, salles et tables, carte ; puis des jours
     * de service passés (une session de caisse par jour, fermée et
     * comptabilisée, sauf celle d'hier laissée à comptabiliser), remis à leur
     * date ; enfin le service du jour et les réservations de tables.
     *
     * @param array<string, mixed> $restaurant
     */
    private function loadRestaurant(array $restaurant, callable $count): void
    {
        $settings = $this->call('GET', '/api/restaurant/settings')['data'][0];
        $this->call('PUT', "/api/restaurant/settings/{$settings['id']}", $restaurant['settings']);
        $register = $settings['cashRegister']['id'];
        $this->call('PUT', "/api/pos/registers/{$register}", ['defaultFloat' => $restaurant['restaurantFloat'] ?? 0, 'location' => $restaurant['settings']['restaurantName'] ?? null]);
        foreach ($restaurant['registers'] ?? [] as $extra) {
            $this->call('POST', '/api/pos/registers/create', $extra, 201);
        }

        $tables = [];
        $position = 0;
        foreach ($restaurant['areas'] as $area) {
            $areaId = $this->call('POST', '/api/restaurant/areas/create', ['name' => $area['name'], 'color' => $area['color'], 'position' => $position++], 201)['id'];
            foreach ($area['tables'] as $i => [$name, $seats, $shape]) {
                $tables[$name] = $this->call('POST', '/api/restaurant/tables/create', ['name' => $name, 'areaId' => $areaId, 'seats' => $seats, 'shape' => $shape, 'position' => $i], 201)['id'];
                $count('tables');
            }
        }
        $categories = [];
        $position = 0;
        foreach ($restaurant['categories'] as $key => $category) {
            $categories[$key] = $this->call('POST', '/api/restaurant/categories/create', $category + ['position' => $position++], 201)['id'];
        }
        $items = [];
        foreach ($restaurant['items'] as $key => $item) {
            [$category, $name, $price, $description, $allergens] = $item;
            $items[$key] = $this->call('POST', '/api/restaurant/items/create', array_filter([
                'categoryId' => $categories[$category], 'name' => $name, 'price' => $price, 'description' => $description,
                'allergens' => $allergens, 'featured' => $item[5] ?? false, 'position' => count($items),
            ], static fn ($v) => null !== $v), 201)['id'];
            $count('menu_items');
        }

        // Jours de service passés, du plus ancien au plus récent.
        // Jours de l'année en cours seulement : l'exercice précédent n'existe pas toujours.
        $days = min((int) ($restaurant['historyDays'] ?? 0), (int) date('z'));
        $templates = $restaurant['service'];
        $db = $this->em->getConnection();
        for ($day = $days; $day >= 1; --$day) {
            $session = $this->call('POST', '/api/pos/sessions/create', ['registerId' => $register], 201);
            // Service plus ou moins chargé selon le jour : 3 à 6 commandes.
            $orders = [];
            $served = 3 + ($day * 7) % 4;
            for ($n = 0; $n < $served; ++$n) {
                [$table, $covers, $lines, $payments] = $templates[($day + $n) % count($templates)];
                $orders[] = $this->restaurantOrder($table ? $tables[$table] : null, $covers, $lines, $items, [], true, $payments, $register);
            }
            $live = $this->call('GET', "/api/pos/sessions/{$session['id']}");
            // Un jour sur cinq, la caisse est courte de quelques pièces.
            $counted = $live['expectedCashNow'] - (0 === $day % 5 ? 500 : 0);
            $this->call('POST', "/api/pos/sessions/{$session['id']}/close", ['countedCash' => $counted]);

            // Remise à la date et à l'heure du service : midi puis soir, la
            // session couvre la journée, chaque encaissement suit sa commande.
            $day0 = (new \DateTimeImmutable('today'))->modify("-{$day} days");
            $db->executeStatement('UPDATE pos_sessions SET opened_at = :open, closed_at = :close WHERE id = :id', ['open' => $day0->setTime(10, 30)->format('Y-m-d H:i:s'), 'close' => $day0->setTime(23, 15)->format('Y-m-d H:i:s'), 'id' => $session['id']]);
            foreach ($orders as $n => $order) {
                [$hour, $minute] = [[12, 15], [12, 50], [13, 20], [19, 40], [20, 15], [21, 5]][$n % 6];
                $opened = $day0->setTime($hour, ($minute + 7 * $day) % 60);
                $closed = $opened->modify('+55 minutes');
                $db->executeStatement('UPDATE rst_orders SET opened_at = :o, closed_at = :c WHERE id = :id', ['o' => $opened->format('Y-m-d H:i:s'), 'c' => $closed->format('Y-m-d H:i:s'), 'id' => $order]);
                $db->executeStatement('UPDATE rst_order_lines SET sent_at = :s, ready_at = :r, served_at = :v WHERE restaurant_order_id = :id', ['s' => $opened->modify('+5 minutes')->format('Y-m-d H:i:s'), 'r' => $opened->modify('+22 minutes')->format('Y-m-d H:i:s'), 'v' => $opened->modify('+25 minutes')->format('Y-m-d H:i:s'), 'id' => $order]);
                $db->executeStatement("UPDATE pos_payments SET paid_at = :p WHERE source = 'restaurant' AND source_id = :id", ['p' => $closed->format('Y-m-d H:i:s'), 'id' => $order]);
            }
            $this->em->clear();
            if ($day > 1) {
                $this->call('POST', "/api/pos/sessions/{$session['id']}/post");
            }
            $count('cash_sessions');
        }

        // Service du jour : caisse ouverte, commandes à tous les stades.
        $this->call('POST', '/api/pos/sessions/create', ['registerId' => $register], 201);
        $guests = [];
        foreach ($this->call('GET', '/api/restaurant/orders/room-guests')['data'] ?? [] as $guest) {
            $guests[$guest['label']] = $guest['id'];
        }
        foreach ($restaurant['today'] as $order) {
            $lines = $order['items'];
            $id = $this->restaurantOrder(null !== $order['table'] ? $tables[$order['table']] : null, $order['covers'] ?? 1, $lines, $items, $order['notes'] ?? [], $order['send'] ?? false, $order['pay'] ?? [], $register, $order['customer'] ?? null);
            if (isset($order['ready']) || ($order['served'] ?? false)) {
                $detail = $this->call('GET', "/api/restaurant/orders/{$id}");
                foreach ($detail['lines'] as $line) {
                    $key = array_search($line['menuItem']['id'] ?? null, $items, true);
                    if (($order['served'] ?? false) || in_array($key, $order['ready'] ?? [], true)) {
                        $this->call('POST', "/api/restaurant/kitchen/{$line['id']}/ready");
                        if ($order['served'] ?? false) {
                            $this->call('POST', "/api/restaurant/kitchen/{$line['id']}/served");
                        }
                    }
                }
            }
            if ($order['bill'] ?? false) {
                $this->call('POST', "/api/restaurant/orders/{$id}/bill");
            }
            if (isset($order['room'])) {
                $reservation = null;
                foreach ($guests as $label => $guestId) {
                    if (str_contains($label, $order['room'])) {
                        $reservation = $guestId;
                    }
                }
                if (null !== $reservation) {
                    $this->call('POST', "/api/restaurant/orders/{$id}/charge-to-room", ['reservationId' => $reservation]);
                }
            }
            $count('orders');
        }

        foreach ($restaurant['bookings'] as $booking) {
            $at = (new \DateTimeImmutable(self::day($booking['day']).' '.$booking['time']))->format('Y-m-d\TH:i:s');
            $this->call('POST', '/api/restaurant/bookings/create', array_filter([
                'customerName' => $booking['customerName'], 'phone' => $booking['phone'] ?? null, 'bookingAt' => $at, 'partySize' => $booking['partySize'],
                'tableId' => isset($booking['table']) ? $tables[$booking['table']] : null, 'occasion' => $booking['occasion'] ?? null,
                'notes' => $booking['notes'] ?? null, 'status' => $booking['status'] ?? null,
            ], static fn ($v) => null !== $v), 201);
        }
        ($this->log)(sprintf('Restaurant : %d tables, %d plats, %d jours de service, %d commandes en cours de journée', count($tables), count($items), $days, count($restaurant['today'])));
    }

    /**
     * Une commande rejouée comme à la prise de commande : ouverture, plats,
     * envoi en cuisine, règlements (le dernier solde l'addition).
     */
    /**
     * Supérette de démonstration : catégories et articles à code-barres, packs,
     * articles pesés, stock initial, jours de ventes passés (sessions de caisse
     * fermées et comptabilisées, sauf la veille), tickets du jour, un retour.
     * Les articles sont lus comme à la caisse : code-barres, pack, étiquette de balance.
     */
    private function loadRetail(array $retail, callable $count): void
    {
        $settings = $this->call('GET', '/api/retail/settings')['data'][0];
        $this->call('PUT', "/api/retail/settings/{$settings['id']}", $retail['settings']);
        $register = $settings['cashRegister']['id'];
        $this->call('PUT', "/api/pos/registers/{$register}", ['defaultFloat' => $retail['float'] ?? 0, 'location' => $retail['settings']['storeName'] ?? null, 'receiptHeader' => $retail['settings']['storeName'] ?? null]);

        $categories = [];
        foreach ($retail['categories'] as $key => $name) {
            $categories[$key] = $this->call('POST', '/api/products/categories/create', ['name' => $name], 201)['id'];
        }
        $warehouses = $this->call('GET', '/api/inventory/warehouses?limit=100')['data'];
        $warehouse = (array_values(array_filter($warehouses, static fn (array $w): bool => (bool) ($w['isDefault'] ?? false)))[0] ?? $warehouses[0] ?? null)['id'] ?? null;

        // Article : identifiant, code à lire (EAN avec sa clé) et PLU.
        $products = [];
        foreach ($retail['products'] as $key => [$category, $name, $sku, $ean, $price, $stock, $options]) {
            $barcode = null !== $ean ? $ean.ScaleBarcode::checkDigit($ean) : null;
            $id = $this->call('POST', '/api/products/create', array_filter([
                'name' => $name, 'sku' => $sku, 'barcode' => $barcode, 'price' => $price, 'categoryId' => $categories[$category],
            ], static fn ($v) => null !== $v) + $options, 201)['id'];
            $products[$key] = ['id' => $id, 'barcode' => $barcode, 'plu' => $options['plu'] ?? null];
            if (null !== $warehouse && $stock > 0) {
                $move = $this->call('POST', '/api/inventory/moves/create', ['type' => 'receipt', 'productId' => $id, 'warehouseId' => $warehouse, 'quantity' => $stock, 'moveDate' => self::day(-20)], 201);
                $this->call('POST', "/api/inventory/moves/{$move['id']}/validate");
            }
            $count('retail_products');
        }
        $packs = [];
        foreach ($retail['packs'] as [$product, $label, $ean, $quantity, $price]) {
            $packs[$product] = $ean.ScaleBarcode::checkDigit($ean);
            $this->call('POST', '/api/retail/barcodes/create', ['code' => $packs[$product], 'productId' => $products[$product]['id'], 'label' => $label, 'quantity' => $quantity, 'price' => $price], 201);
        }
        $scale = $retail['settings'];

        // Ajoute les articles d'un ticket comme à la caisse.
        $fill = function (string $sale, array $items) use ($products, $packs, $scale): void {
            foreach ($items as [$key, $quantity]) {
                if (str_starts_with($key, '#')) {
                    $this->call('POST', "/api/retail/sales/{$sale}/scan", ['code' => $packs[substr($key, 1)], 'quantity' => $quantity], 201);
                    continue;
                }
                $product = $products[$key];
                if (null !== $product['plu']) {
                    $label = ScaleBarcode::build($scale['scalePrefix'], $product['plu'], (int) $scale['scalePluDigits'], (float) $quantity, (int) $scale['scaleDecimals']);
                    $this->call('POST', "/api/retail/sales/{$sale}/scan", ['code' => $label], 201);
                } elseif (null !== $product['barcode']) {
                    $this->call('POST', "/api/retail/sales/{$sale}/scan", ['code' => $product['barcode'], 'quantity' => $quantity], 201);
                } else {
                    $this->call('POST', "/api/retail/sales/{$sale}/items", ['productId' => $product['id'], 'quantity' => $quantity], 201);
                }
            }
        };
        // Règle un ticket : moitié en premier mode (arrondie à la centaine), le reste ensuite ; espèces arrondies au billet.
        $pay = function (array $sale, array $methods, ?string $customer = null): void {
            $total = (float) $sale['total'];
            $payments = [];
            foreach ($methods as $i => $method) {
                $last = $i === count($methods) - 1;
                $amount = $last ? $total - array_sum(array_column($payments, 'amount')) : floor($total / 2 / 100) * 100;
                $payments[] = ['method' => $method, 'amount' => 'cash' === $method && $last ? ceil($amount / 1000) * 1000 : $amount];
            }
            if (null !== $customer) {
                $this->call('PUT', "/api/retail/sales/{$sale['id']}", ['customerName' => $customer]);
            }
            $this->call('POST', "/api/retail/sales/{$sale['id']}/pay", ['payments' => $payments], 201);
        };

        $days = min((int) ($retail['historyDays'] ?? 0), (int) date('z'));
        $baskets = $retail['baskets'];
        $db = $this->em->getConnection();
        $byDay = [];
        for ($day = $days; $day >= 1; --$day) {
            $session = $this->call('POST', '/api/pos/sessions/create', ['registerId' => $register], 201);
            $sales = [];
            $served = 4 + ($day * 5) % 4;
            for ($n = 0; $n < $served; ++$n) {
                [$items, $methods] = $baskets[($day + $n) % count($baskets)];
                $sale = $this->call('POST', '/api/retail/sales/create', [], 201);
                $fill($sale['id'], $items);
                $pay($this->call('GET', "/api/retail/sales/{$sale['id']}"), $methods);
                $sales[] = $sale;
                $count('retail_sales');
            }
            $live = $this->call('GET', "/api/pos/sessions/{$session['id']}");
            $this->call('POST', "/api/pos/sessions/{$session['id']}/close", ['countedCash' => $live['expectedCashNow']]);

            // Remise à la date et aux heures d'ouverture de la boutique.
            $day0 = (new \DateTimeImmutable('today'))->modify("-{$day} days");
            $db->executeStatement('UPDATE pos_sessions SET opened_at = :open, closed_at = :close WHERE id = :id', ['open' => $day0->setTime(7, 30)->format('Y-m-d H:i:s'), 'close' => $day0->setTime(21, 10)->format('Y-m-d H:i:s'), 'id' => $session['id']]);
            foreach ($sales as $n => $sale) {
                [$hour, $minute] = [[8, 10], [9, 35], [11, 50], [12, 40], [16, 20], [18, 5], [19, 30]][$n % 7];
                $at = $day0->setTime($hour, ($minute + 3 * $day) % 60);
                $db->executeStatement('UPDATE rtl_sales SET opened_at = :o, paid_at = :p WHERE id = :id', ['o' => $at->format('Y-m-d H:i:s'), 'p' => $at->modify('+3 minutes')->format('Y-m-d H:i:s'), 'id' => $sale['id']]);
                $db->executeStatement("UPDATE pos_payments SET paid_at = :p WHERE source = 'retail' AND source_id = :id", ['p' => $at->modify('+3 minutes')->format('Y-m-d H:i:s'), 'id' => $sale['id']]);
                $db->executeStatement('UPDATE inv_stock_moves SET move_date = :d, done_at = :p WHERE origin = :n', ['d' => $at->format('Y-m-d'), 'p' => $at->modify('+3 minutes')->format('Y-m-d H:i:s'), 'n' => $sale['number']]);
                $byDay[$day][] = $sale['id'];
            }
            $this->em->clear();
            if ($day > 1) {
                $this->call('POST', "/api/pos/sessions/{$session['id']}/post");
            }
            $count('cash_sessions');
        }

        // Journée en cours : caisse ouverte, tickets à tous les stades.
        $this->call('POST', '/api/pos/sessions/create', ['registerId' => $register], 201);
        if (isset($retail['return'])) {
            $return = $retail['return'];
            foreach ($byDay[$return['day']] ?? [] as $saleId) {
                $sale = $this->call('GET', "/api/retail/sales/{$saleId}");
                $line = array_values(array_filter($sale['lines'], static fn (array $l): bool => ($l['product']['id'] ?? null) === $products[$return['product']]['id']))[0] ?? null;
                if (null !== $line) {
                    $this->call('POST', "/api/retail/sales/{$saleId}/return", ['lines' => [['lineId' => $line['id'], 'quantity' => $return['quantity']]], 'reason' => $return['reason'], 'restock' => false], 201);
                    break;
                }
            }
        }
        foreach ($retail['today'] as $ticket) {
            $sale = $this->call('POST', '/api/retail/sales/create', [], 201);
            $fill($sale['id'], $ticket['items']);
            if (isset($ticket['pay'])) {
                $pay($this->call('GET', "/api/retail/sales/{$sale['id']}"), $ticket['pay'], $ticket['customer'] ?? null);
            } elseif (isset($ticket['hold'])) {
                $this->call('POST', "/api/retail/sales/{$sale['id']}/hold", ['label' => $ticket['hold']]);
            }
            $count('retail_sales');
        }
        ($this->log)(sprintf('Point de vente : %d articles, %d jours de ventes, %d tickets du jour', count($products), $days, count($retail['today'])));
    }

    /**
     * Officine : réglages et caisse, médicaments (articles du CRM) et leurs
     * lots, tiers payants et patients ; jours de délivrances passés (sessions
     * fermées et comptabilisées sauf la veille), remis à leur date et à leurs
     * heures, créances transmises puis payées ; enfin la journée en cours et
     * les ordonnances à délivrer.
     *
     * @param array<string, mixed> $pharmacy
     */
    private function loadPharmacy(array $pharmacy, callable $count): void
    {
        $settings = $this->call('GET', '/api/pharmacy/settings')['data'][0];
        $this->call('PUT', "/api/pharmacy/settings/{$settings['id']}", $pharmacy['settings']);
        $register = $settings['cashRegister']['id'];
        $name = $pharmacy['settings']['pharmacyName'] ?? null;
        $this->call('PUT', "/api/pos/registers/{$register}", ['defaultFloat' => $pharmacy['float'] ?? 0, 'location' => $name, 'receiptHeader' => $name]);
        $db = $this->em->getConnection();

        $medicines = [];
        foreach ($pharmacy['medicines'] as $key => $row) {
            [$label, $dci, $form, $strength, $packaging, $schedule, $laboratory, $price, $ean, $reimbursable, $minStock, $lots] = $row;
            $medicine = $this->call('POST', '/api/pharmacy/medicines/create', array_filter([
                'productName' => $label, 'dci' => $dci, 'form' => $form, 'strength' => $strength, 'packaging' => $packaging, 'schedule' => $schedule,
                'laboratory' => $laboratory, 'price' => $price, 'barcode' => null !== $ean ? $ean.ScaleBarcode::checkDigit($ean) : null,
                'reimbursable' => $reimbursable, 'minStock' => $minStock, 'storage' => $row[12] ?? null,
            ], static fn ($v) => null !== $v), 201);
            $medicines[$key] = $medicine['id'];
            foreach ($lots as [$number, $expiry, $quantity, $cost]) {
                $this->call('POST', '/api/pharmacy/lots/create', [
                    'medicineId' => $medicine['id'], 'lotNumber' => $number, 'expiryDate' => self::day((int) $expiry), 'quantity' => $quantity,
                    'unitCost' => $cost, 'receivedAt' => self::day(-30), 'supplier' => 'Grossiste répartiteur', 'reference' => 'BL-'.$number,
                ], 201);
                $db->executeStatement('UPDATE inv_stock_moves SET move_date = :d WHERE origin = :o', ['d' => self::day(-30), 'o' => 'Lot '.$number]);
            }
            $count('pharmacy_medicines');
        }
        $insurers = [];
        foreach ($pharmacy['insurers'] as $key => [$insurer, $code, $rate, $term, $phone]) {
            $insurers[$key] = $this->call('POST', '/api/pharmacy/insurers/create', ['name' => $insurer, 'code' => $code, 'coverageRate' => $rate, 'paymentTermDays' => $term, 'phone' => $phone, 'active' => true], 201)['id'];
        }
        $patients = [];
        foreach ($pharmacy['patients'] as $key => [$patient, $phone, $insurer, $policy, $allergies]) {
            $patients[$key] = $this->call('POST', '/api/pharmacy/patients/create', array_filter([
                'name' => $patient, 'phone' => $phone, 'insurerId' => null !== $insurer ? $insurers[$insurer] : null, 'policyNumber' => $policy, 'allergies' => $allergies,
            ], static fn ($v) => null !== $v), 201)['id'];
        }
        $facilities = $pharmacy['prescribers'] ?? [];

        // Ordonnance d'un patient, datée, avec ses médicaments.
        $prescribe = function (string $patient, string $prescriber, string $date, array $lines) use ($patients, $medicines, $facilities): array {
            $rx = $this->call('POST', '/api/pharmacy/prescriptions/create', ['patientId' => $patients[$patient], 'prescriber' => $prescriber, 'facility' => $facilities[$prescriber] ?? null, 'prescribedAt' => $date], 201);
            foreach ($lines as $line) {
                [$medicine, $quantity] = $line;
                $this->call('POST', "/api/pharmacy/prescriptions/{$rx['id']}/lines", array_filter([
                    'medicineId' => $medicines[$medicine], 'label' => $this->call('GET', "/api/pharmacy/medicines/{$medicines[$medicine]}")['name'], 'quantity' => $quantity, 'dosage' => $line[2] ?? null,
                ], static fn ($v) => null !== $v), 201);
            }

            return $rx;
        };
        // Délivrance comme au comptoir : patient, ordonnance, codes lus, part du patient réglée.
        $dispense = function (array $items, ?array $methods, ?string $patient, ?string $prescriber, string $date) use ($patients, $medicines, $prescribe): array {
            $sale = $this->call('POST', '/api/pharmacy/sales/create', [], 201);
            if (null !== $patient) {
                $this->call('POST', "/api/pharmacy/sales/{$sale['id']}", ['patientId' => $patients[$patient]]);
            }
            if (null !== $prescriber && null !== $patient) {
                $rx = $prescribe($patient, $prescriber, $date, $items);
                $this->call('POST', "/api/pharmacy/sales/{$sale['id']}", ['prescriptionId' => $rx['id']]);
            }
            foreach ($items as [$medicine, $quantity]) {
                $this->call('POST', "/api/pharmacy/sales/{$sale['id']}/items", ['medicineId' => $medicines[$medicine], 'quantity' => $quantity], 201);
            }
            if (null === $methods) {
                return $sale;
            }
            $due = (float) $this->call('GET', "/api/pharmacy/sales/{$sale['id']}")['patientShare'];
            $payments = [];
            foreach ($methods as $i => $method) {
                $last = $i === count($methods) - 1;
                $amount = $last ? $due - array_sum(array_column($payments, 'amount')) : floor($due / 2 / 100) * 100;
                $payments[] = ['method' => $method, 'amount' => 'cash' === $method && $last ? ceil($amount / 1000) * 1000 : $amount];
            }

            return $this->call('POST', "/api/pharmacy/sales/{$sale['id']}/pay", ['payments' => $payments], 201)['sale'] + ['claim' => null];
        };

        $days = min((int) ($pharmacy['historyDays'] ?? 0), (int) date('z'));
        $baskets = $pharmacy['baskets'];
        $claims = $pharmacy['claims'] ?? ['submitAfter' => PHP_INT_MAX, 'payAfter' => PHP_INT_MAX];
        for ($day = $days; $day >= 1; --$day) {
            $day0 = (new \DateTimeImmutable('today'))->modify("-{$day} days");
            $session = $this->call('POST', '/api/pos/sessions/create', ['registerId' => $register], 201);
            $sales = [];
            $served = 3 + ($day * 3) % 4;
            for ($n = 0; $n < $served; ++$n) {
                [$items, $methods, $patient, $prescriber] = $baskets[($day + $n) % count($baskets)];
                $sales[] = $dispense($items, $methods, $patient, $prescriber, $day0->format('Y-m-d'));
                $count('pharmacy_sales');
            }
            $live = $this->call('GET', "/api/pos/sessions/{$session['id']}");
            $this->call('POST', "/api/pos/sessions/{$session['id']}/close", ['countedCash' => $live['expectedCashNow']]);
            $db->executeStatement('UPDATE pos_sessions SET opened_at = :open, closed_at = :close WHERE id = :id', ['open' => $day0->setTime(8, 0)->format('Y-m-d H:i:s'), 'close' => $day0->setTime(22, 5)->format('Y-m-d H:i:s'), 'id' => $session['id']]);
            foreach ($sales as $n => $sale) {
                [$hour, $minute] = [[8, 25], [10, 5], [11, 40], [14, 15], [17, 30], [19, 10]][$n % 6];
                $at = $day0->setTime($hour, ($minute + 7 * $day) % 60);
                $paid = $at->modify('+4 minutes')->format('Y-m-d H:i:s');
                $db->executeStatement('UPDATE pha_sales SET opened_at = :o, paid_at = :p WHERE id = :id', ['o' => $at->format('Y-m-d H:i:s'), 'p' => $paid, 'id' => $sale['id']]);
                $db->executeStatement("UPDATE pos_payments SET paid_at = :p WHERE source = 'pharmacy' AND source_id = :id", ['p' => $paid, 'id' => $sale['id']]);
                $db->executeStatement('UPDATE inv_stock_moves SET move_date = :d, done_at = :p WHERE origin = :n', ['d' => $at->format('Y-m-d'), 'p' => $paid, 'n' => $sale['number']]);
                $db->executeStatement('UPDATE pha_claims SET claim_date = :d WHERE sale_id = :id', ['d' => $at->format('Y-m-d'), 'id' => $sale['id']]);
            }
            $this->em->clear();
            if ($day > 1) {
                $this->call('POST', "/api/pos/sessions/{$session['id']}/post");
            }
            $count('cash_sessions');
        }

        // Créances : les plus anciennes transmises à l'assureur, puis payées.
        foreach ($this->call('GET', '/api/pharmacy/claims?status=pending')['data'] as $claim) {
            $age = (int) (new \DateTimeImmutable($claim['claimDate']))->diff(new \DateTimeImmutable('today'))->days;
            if ($age < $claims['submitAfter']) {
                continue;
            }
            $sent = (new \DateTimeImmutable('today'))->modify(sprintf('-%d days', max(1, $age - $claims['submitAfter'])));
            $this->call('POST', "/api/pharmacy/claims/{$claim['id']}/submit", ['reference' => 'BRD-'.$sent->format('md')]);
            $db->executeStatement('UPDATE pha_claims SET submitted_at = :d WHERE id = :id', ['d' => $sent->format('Y-m-d H:i:s'), 'id' => $claim['id']]);
            if ($age >= $claims['payAfter']) {
                $this->call('POST', "/api/pharmacy/claims/{$claim['id']}/pay", ['amount' => $claim['amount']]);
            }
            $count('pharmacy_claims');
        }

        // Journée en cours : caisse ouverte, délivrances, ordonnances à délivrer.
        $this->call('POST', '/api/pos/sessions/create', ['registerId' => $register], 201);
        foreach ($pharmacy['today'] as $ticket) {
            $dispense($ticket['items'], ($ticket['open'] ?? false) ? null : ($ticket['pay'] ?? ['cash']), $ticket['patient'] ?? null, $ticket['prescriber'] ?? null, self::day(0));
            $count('pharmacy_sales');
        }
        foreach ($pharmacy['prescriptions'] ?? [] as $rx) {
            $prescribe($rx['patient'], $rx['prescriber'], self::day((int) $rx['day']), $rx['lines']);
        }
        // Commande au grossiste, confirmée, à réceptionner lot par lot (module Achats installé).
        if (isset($pharmacy['supplier'], $pharmacy['purchaseOrder']) && $this->installed('purchase')) {
            $supplier = $this->call('POST', '/api/purchase/suppliers/create', $pharmacy['supplier'], 201)['id'];
            $order = $this->call('POST', '/api/pharmacy/replenishment/orders', ['supplierId' => $supplier, 'lines' => array_map(
                static fn (array $row): array => ['medicineId' => $medicines[$row[0]], 'quantity' => $row[1], 'unitPrice' => $row[2]], $pharmacy['purchaseOrder'])], 201);
            $this->call('POST', "/api/purchase/orders/{$order['id']}/send");
            $this->call('POST', "/api/purchase/orders/{$order['id']}/confirm");
        }
        ($this->log)(sprintf('Pharmacie : %d médicaments, %d jours de délivrances, %d délivrances du jour', count($medicines), $days, count($pharmacy['today'])));
    }

    private function restaurantOrder(?string $table, int $covers, array $lines, array $items, array $notes, bool $send, array $payments, string $register, ?string $customer = null): string
    {
        $order = $this->call('POST', '/api/restaurant/orders/create', array_filter([
            'type' => null === $table ? 'takeaway' : 'dine_in', 'tableId' => $table, 'covers' => $covers, 'customerName' => $customer,
        ], static fn ($v) => null !== $v), 201);
        foreach ($lines as [$item, $quantity]) {
            $this->call('POST', "/api/restaurant/orders/{$order['id']}/items", array_filter(['menuItemId' => $items[$item], 'quantity' => $quantity, 'notes' => $notes[$item] ?? null], static fn ($v) => null !== $v), 201);
        }
        if ($send || [] !== $payments) {
            $this->call('POST', "/api/restaurant/orders/{$order['id']}/send");
        }
        foreach ($payments as $i => $method) {
            $last = $i === count($payments) - 1;
            $balance = $this->call('GET', "/api/restaurant/orders/{$order['id']}")['balance'];
            // Addition partagée : la première part paie la moitié, arrondie à la centaine.
            $amount = $last ? $balance : floor($balance / 2 / 100) * 100;
            $tendered = 'cash' === $method && $last ? ceil($amount / 5000) * 5000 : null;
            $this->call('POST', "/api/restaurant/orders/{$order['id']}/pay", array_filter(['method' => $method, 'amount' => $amount, 'tendered' => $tendered, 'registerId' => $register], static fn ($v) => null !== $v), 201);
        }

        return $order['id'];
    }

    /**
     * Dates d'un congé du scénario : `day` (décalage en jours) ou `month`
     * (décalage en mois) et `on` (jour du mois, format relatif de PHP).
     *
     * @return array{0: string, 1: string}
     */
    private static function leaveDates(array $leave): array
    {
        $start = isset($leave['month'])
            ? (new \DateTimeImmutable(sprintf('first day of %+d months', (int) $leave['month'])))->modify((string) ($leave['on'] ?? 'first day of this month'))
            : new \DateTimeImmutable(self::day((int) $leave['day']));

        return [$start->format('Y-m-d'), $start->modify(sprintf('+%d days', max(1, (int) $leave['length']) - 1))->format('Y-m-d')];
    }

    /** Date relative au jour du chargement (jours, négatifs dans le passé). */
    private static function day(int $offset): string
    {
        return (new \DateTimeImmutable('today'))->modify(sprintf('%+d days', $offset))->format('Y-m-d');
    }

    private function pay(array $invoice, float $amount, string $date, string $journal): void
    {
        // Pas de règlement daté dans le futur.
        $date = min($date, (new \DateTimeImmutable('today'))->format('Y-m-d'));
        $this->call('POST', '/api/accounting/payments/create', ['invoiceId' => $invoice['id'], 'journalId' => $journal, 'paymentDate' => $date, 'method' => 'bank_transfer', 'amount' => $amount], 201);
    }

    /** L'administrateur accède à la société de démonstration (sélecteur de société). */
    private function authorize(User $admin, string $companyId): void
    {
        $company = $this->em->getRepository(Company::class)->find($companyId);
        $admin = $this->em->getRepository(User::class)->find($admin->getId());
        if ($company && $admin && !$admin->isAuthorizedForCompany($company)) {
            $admin->addAuthorizedCompany($company);
            $this->em->flush();
        }
    }

    /**
     * Requête interne, authentifiée, dans la société de démonstration.
     *
     * @return array<string, mixed>
     */
    private function call(string $method, string $uri, array $payload = [], int $expected = 200): array
    {
        if ('' !== $this->companyId) {
            if ('GET' === $method) {
                $uri .= (str_contains($uri, '?') ? '&' : '?').'companyId='.$this->companyId.'&limit=100';
            } else {
                $payload += ['companyId' => $this->companyId];
            }
        }

        $request = Request::create($uri, $method, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->token,
        ] + ('' === $this->companyId ? [] : ['HTTP_X_COMPANY_ID' => $this->companyId]), content: 'GET' === $method ? null : json_encode($payload, JSON_THROW_ON_ERROR));

        // Le profileur (dev) n'a rien à garder de ces requêtes internes ; la
        // remise à zéro des services le réactive, d'où l'appel à chaque fois.
        $this->profiler?->disable();
        $response = $this->kernel->handle($request, HttpKernelInterface::MAIN_REQUEST, false);
        $status = $response->getStatusCode();
        if ($status !== $expected && !(200 === $expected && 201 === $status)) {
            throw new \RuntimeException(sprintf('%s %s : HTTP %d (%d attendu) — %s', $method, $uri, $status, $expected, mb_substr((string) $response->getContent(), 0, 600)));
        }
        $data = json_decode((string) $response->getContent(), true) ?: [];

        // Comme PHP-FPM entre deux requêtes : fin de requête, puis remise à
        // zéro des services (profileur, journal des requêtes Doctrine,
        // authentificateurs tracés, gestionnaire d'entités…). Sans cela, en
        // environnement de développement, les données de débogage
        // s'accumulent et épuisent la mémoire au fil des centaines d'appels.
        if ($this->kernel instanceof TerminableInterface) {
            $this->kernel->terminate($request, $response);
        }
        $this->em->clear();
        $this->resetter->reset();

        return $data;
    }
}
