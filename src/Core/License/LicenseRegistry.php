<?php

declare(strict_types=1);

namespace App\Core\License;

use App\Core\Module\Package\MarketplaceConfig;
use App\Entity\Module;
use App\Entity\ModuleLicense;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Licences des modules payants (abonnement annuel par instance).
 *
 * Offre déclarée par le manifeste (`pricing.type`) :
 * - free         : gratuit, jamais de licence ;
 * - subscription : tout le module demande une licence (Premium) ;
 * - freemium     : seules les applications marquées `premium` la demandent ;
 *                  sans licence, leurs écritures (chemins `api`) sont refusées,
 *                  le reste du module reste gratuit.
 *
 * Un module peut offrir un essai gratuit (`pricing.trialDays`). Official
 * image (keys pinned, MarketplaceConfig::$pinned): the trial is started and
 * remembered by the Marketplace, which signs it as a licence entry marked
 * `trial` (LicenseSync asks for it as soon as the module is installed);
 * nothing kept on this server can restart it. Elsewhere (development,
 * self-built server), the trial is local: it starts the first time the state
 * is read while the module is installed, once per installation, counted on
 * the trusted clock (InstanceIdentity::today).
 *
 * Short-lived licences (`validUntil` of the token): past that date, the
 * module turns read-only (`renewalRequired`) until a fresh token is fetched.
 *
 * États d'un module sur abonnement :
 * - trial    : essai gratuit en cours, sans licence (tout fonctionne) ;
 * - active   : licence valide ;
 * - expiring : valide, échéance dans 30 jours ou moins ;
 * - grace    : échéance passée, délai de grâce en cours (tout fonctionne encore) ;
 * - expired  : délai de grâce passé : lecture seule ;
 * - missing  : aucune licence, essai terminé ou absent : lecture seule
 *              (`trialEndsAt` indique alors la fin de l'essai, s'il y en a eu un).
 *
 * En lecture seule, les données restent consultables et exportables ; rien ne
 * s'y écrit (LicenseGuard), administrateurs compris.
 *
 * Licence d'acquisition (logiciel acheté) : une seule ligne `ModuleLicense` de
 * code `*` ouvre TOUS les modules payants, présents et à venir, de cette
 * installation. Échéance : date convenue (paiement échelonné : chaque
 * versement apporte une clé à l'échéance repoussée) ou aucune (`perpetual`,
 * enregistrée au 9999-12-31). Passé l'échéance et la grâce, chaque module
 * retombe sur son abonnement ou son essai : l'acquisition s'éteint seule.
 * Un module reçoit l'état le plus favorable des deux (`kind` = subscription
 * ou ownership).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class LicenseRegistry
{
    public const EXPIRING_DAYS = 30;
    private const TRIAL_KEY = 'trial_started:';
    private const WRITABLE = ['free', 'trial', 'active', 'expiring', 'grace'];
    public const FREE = 'free';
    public const SUBSCRIPTION = 'subscription';
    public const FREEMIUM = 'freemium';

    /** Licence of the core and of free modules (see NOTICE). */
    public const CORE_LICENSE = 'LGPL-3.0-or-later';

    /** SPDX identifier of the licence that goes with each edition. */
    public const LICENSES = [
        self::FREE => self::CORE_LICENSE,
        self::FREEMIUM => 'LicenseRef-ERPAgile-Freemium',
        self::SUBSCRIPTION => 'LicenseRef-ERPAgile-Commercial',
    ];
    /** Code de la ligne de licence d'acquisition. */
    public const OWNERSHIP = '*';
    /** Échéance enregistrée d'une acquisition sans échéance. */
    public const PERPETUAL = '9999-12-31';

    /** @var array<string, array<mixed>>|null manifestes par code */
    private ?array $manifests = null;
    /** @var array<string, array<string, mixed>> */
    private array $cache = [];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly InstanceIdentity $instance,
        private readonly MarketplaceConfig $config,
        #[Autowire('%app.modules_path%')] private readonly string $modulesPath,
    ) {
    }

    public function requiresLicense(string $code): bool
    {
        return self::FREE !== $this->edition($code);
    }

    /** Offre du module : free, subscription ou freemium (type inconnu ou absent : gratuit). */
    public function edition(string $code): string
    {
        $type = $this->manifests()[$code]['pricing']['type'] ?? null;

        return in_array($type, [self::SUBSCRIPTION, self::FREEMIUM], true) ? $type : self::FREE;
    }

    /** Licence of a module, read from its edition (the manifest's 'license' key must agree). */
    public function license(string $code): string
    {
        return self::LICENSES[$this->edition($code)];
    }

    /**
     * Applications payantes d'un module freemium (code, libellé, route, chemins d'API).
     *
     * @return list<array{code: string, label: string, route: ?string, api: list<string>}>
     */
    public function premiumApps(string $code): array
    {
        if (self::FREEMIUM !== $this->edition($code)) {
            return [];
        }
        $out = [];
        foreach ((array) ($this->manifests()[$code]['apps'] ?? []) as $app) {
            if (!is_array($app) || true !== ($app['premium'] ?? false)) {
                continue;
            }
            $out[] = [
                'code' => (string) ($app['code'] ?? ''),
                'label' => (string) ($app['label'] ?? ''),
                'route' => isset($app['route']) ? (string) $app['route'] : null,
                'api' => array_values(array_filter(array_map('strval', (array) ($app['api'] ?? [])), static fn (string $p) => str_starts_with($p, '/api/'))),
            ];
        }

        return $out;
    }

    /**
     * Écriture refusée faute de licence ? Module Premium : tout le module ;
     * freemium : seulement une application premium (préfixe d'API).
     *
     * @return array{code: string, label: string, route: ?string, api: list<string>}|true|null
     *                                                                                         null si l'écriture est permise, true (tout le module) ou l'application bloquée
     */
    public function blockedWrite(string $code, string $path): array|true|null
    {
        if (!$this->requiresLicense($code) || $this->status($code)['writable']) {
            return null;
        }
        if (self::SUBSCRIPTION === $this->edition($code)) {
            return true;
        }
        foreach ($this->premiumApps($code) as $app) {
            foreach ($app['api'] as $prefix) {
                if ($path === $prefix || str_starts_with($path, rtrim($prefix, '/').'/')) {
                    return $app;
                }
            }
        }

        return null;
    }

    /** @return list<string> codes des modules présents qui demandent une licence */
    public function subscriptionModules(): array
    {
        $codes = array_keys(array_filter($this->manifests(), fn (array $manifest, string $code) => $this->requiresLicense($code), ARRAY_FILTER_USE_BOTH));
        sort($codes);

        return $codes;
    }

    /** Durée de l'essai gratuit du module, en jours (0 : pas d'essai). */
    public function trialDays(string $code): int
    {
        return max(0, (int) ($this->manifests()[$code]['pricing']['trialDays'] ?? 0));
    }

    public function isWritable(string $code): bool
    {
        return in_array($this->status($code)['state'], self::WRITABLE, true);
    }

    /**
     * `edition` : offre du module ; `premiumApps` : applications payantes d'un
     * module freemium (code, libellé, route), les seules limitées sans licence.
     *
     * @return array{module: string, state: string, writable: bool, expiresAt: ?string, graceUntil: ?string, daysLeft: ?int, licenseId: ?string, customer: ?string, trialDays: int, trialEndsAt: ?string, edition: string, premiumApps: list<array{code: string, label: string, route: ?string}>}
     */
    public function status(string $code, ?\DateTimeImmutable $clock = null): array
    {
        if (null === $clock && isset($this->cache[$code])) {
            return $this->cache[$code];
        }

        $out = ['module' => $code, 'state' => 'free', 'writable' => true, 'expiresAt' => null, 'graceUntil' => null, 'daysLeft' => null, 'licenseId' => null, 'customer' => null, 'trialDays' => 0, 'trialEndsAt' => null, 'kind' => null, 'perpetual' => false,
            'renewalRequired' => false, 'trialPending' => false,
            'edition' => $this->edition($code),
            'premiumApps' => array_map(static fn (array $a) => ['code' => $a['code'], 'label' => $a['label'], 'route' => $a['route']], $this->premiumApps($code)),
        ];
        if ($this->requiresLicense($code)) {
            $out['trialDays'] = $this->trialDays($code);
            $license = $this->em->getRepository(ModuleLicense::class)->findOneBy(['moduleCode' => $code]);
            if (null === $license && $this->config->pinned) {
                // The Marketplace starts the trial (LicenseSync): until its licence arrives, nothing opens.
                $out['state'] = 'missing';
                $out['trialPending'] = $out['trialDays'] > 0 && $this->isInstalled($code);
            } elseif (null === $license) {
                $out['state'] = 'missing';
                if ($out['trialDays'] > 0) {
                    $today = $this->instance->today($clock);
                    $started = $this->trialStart($code, $today);
                    if (null === $started) {
                        // Pas encore installé : l'essai entier reste à venir.
                        $out['state'] = 'trial';
                        $out['daysLeft'] = $out['trialDays'];
                    } else {
                        $ends = $started->modify('+'.$out['trialDays'].' days');
                        $out['trialEndsAt'] = $ends->format('Y-m-d');
                        $out['daysLeft'] = (int) $today->diff($ends)->format('%r%a');
                        if ($today < $ends) {
                            $out['state'] = 'trial';
                        }
                    }
                }
            } elseif ($license->isTrial()) {
                // Trial granted by the Marketplace: open until its end, no grace.
                $today = $this->instance->today($clock);
                $ends = $license->getExpiresAt();
                $out['trialEndsAt'] = $ends->format('Y-m-d');
                $out['daysLeft'] = (int) $today->diff($ends)->format('%r%a');
                $out['state'] = $today < $ends ? 'trial' : 'missing';
                $this->checkValidity($out, $license, $today);
            } else {
                $today = $this->instance->today($clock);
                $expires = $license->getExpiresAt();
                $graceUntil = $expires->modify('+'.$license->getGraceDays().' days');
                $out['expiresAt'] = $expires->format('Y-m-d');
                $out['graceUntil'] = $graceUntil->format('Y-m-d');
                $out['licenseId'] = $license->getLicenseId();
                $out['customer'] = $license->getCustomer();
                $out['daysLeft'] = (int) $today->diff($expires)->format('%r%a');
                $out['state'] = match (true) {
                    $today <= $expires && $out['daysLeft'] <= self::EXPIRING_DAYS => 'expiring',
                    $today <= $expires => 'active',
                    $today <= $graceUntil => 'grace',
                    default => 'expired',
                };
                $this->checkValidity($out, $license, $today);
            }
            if (null !== $out['licenseId']) {
                $out['kind'] = 'subscription';
            }
            $ownership = $this->ownership($clock);
            if (null !== $ownership && $ownership['writable'] && self::rank($ownership) > self::rank($out)) {
                $out = array_merge($out, [
                    'state' => $ownership['state'], 'expiresAt' => $ownership['expiresAt'], 'graceUntil' => $ownership['graceUntil'],
                    'daysLeft' => $ownership['daysLeft'], 'licenseId' => $ownership['licenseId'], 'customer' => $ownership['customer'],
                    'kind' => 'ownership', 'perpetual' => $ownership['perpetual'],
                ]);
            }
            $out['writable'] = in_array($out['state'], self::WRITABLE, true);
        }

        if (null === $clock) {
            $this->cache[$code] = $out;
        }

        return $out;
    }

    /**
     * Licence d'acquisition en place (null : aucune).
     *
     * @return array{state: string, writable: bool, perpetual: bool, expiresAt: ?string, graceUntil: ?string, daysLeft: ?int, licenseId: string, customer: ?string, issuedAt: string, renewalRequired: bool}|null
     */
    public function ownership(?\DateTimeImmutable $clock = null): ?array
    {
        if (null === $clock && array_key_exists(self::OWNERSHIP, $this->cache)) {
            return $this->cache[self::OWNERSHIP];
        }
        $license = $this->em->getRepository(ModuleLicense::class)->findOneBy(['moduleCode' => self::OWNERSHIP]);
        $out = null;
        if (null !== $license) {
            $perpetual = self::PERPETUAL === $license->getExpiresAt()->format('Y-m-d');
            $out = ['state' => 'active', 'writable' => true, 'perpetual' => $perpetual, 'expiresAt' => null, 'graceUntil' => null, 'daysLeft' => null,
                'licenseId' => $license->getLicenseId(), 'customer' => $license->getCustomer(), 'issuedAt' => $license->getIssuedAt()->format('Y-m-d')];
            if (!$perpetual) {
                $today = $this->instance->today($clock);
                $expires = $license->getExpiresAt();
                $graceUntil = $expires->modify('+'.$license->getGraceDays().' days');
                $out['expiresAt'] = $expires->format('Y-m-d');
                $out['graceUntil'] = $graceUntil->format('Y-m-d');
                $out['daysLeft'] = (int) $today->diff($expires)->format('%r%a');
                $out['state'] = match (true) {
                    $today <= $expires && $out['daysLeft'] <= self::EXPIRING_DAYS => 'expiring',
                    $today <= $expires => 'active',
                    $today <= $graceUntil => 'grace',
                    default => 'expired',
                };
                $out['writable'] = in_array($out['state'], self::WRITABLE, true);
            }
            $out['renewalRequired'] = false;
            $this->checkValidity($out, $license, $this->instance->today($clock));
            $out['writable'] = in_array($out['state'], self::WRITABLE, true);
        }
        if (null === $clock) {
            $this->cache[self::OWNERSHIP] = $out;
        }

        return $out;
    }

    /** A short-lived token past its validity no longer opens anything until renewed online. */
    private function checkValidity(array &$out, ModuleLicense $license, \DateTimeImmutable $today): void
    {
        $validUntil = $license->getValidUntil();
        if (null !== $validUntil && $today > $validUntil && in_array($out['state'], self::WRITABLE, true)) {
            $out['state'] = 'expired';
            $out['renewalRequired'] = true;
        }
    }

    /** Trials come from the Marketplace (official image), not from this server. */
    public function trialsFromMarketplace(): bool
    {
        return $this->config->pinned;
    }

    /**
     * Installed paid modules offering a trial, without any licence yet (not even
     * a trial): those the Marketplace is asked to start.
     *
     * @return list<string>
     */
    public function pendingTrials(): array
    {
        $repo = $this->em->getRepository(ModuleLicense::class);

        return array_values(array_filter($this->subscriptionModules(), fn (string $code) => $this->trialDays($code) > 0
            && $this->isInstalled($code) && null === $repo->findOneBy(['moduleCode' => $code])));
    }

    private function isInstalled(string $code): bool
    {
        return $this->em->getRepository(Module::class)->findOneBy(['code' => $code])?->isInstalled() ?? false;
    }

    /** Ordre de préférence entre deux états d'un module (le plus favorable l'emporte). */
    private static function rank(array $status): int
    {
        $base = match ($status['state']) {
            'active' => 4, 'expiring' => 3, 'trial' => 2, 'grace' => 1, default => 0,
        };
        if ($status['perpetual'] ?? false) {
            return 10;
        }

        // Deux licences valides : la plus lointaine.
        return $base * 100000 + max(0, min(99999, (int) ($status['daysLeft'] ?? 0)));
    }

    /**
     * Active un jeton de licence : vérifié (signature, instance), puis chaque
     * module est enregistré, sauf si une licence plus longue est déjà en place.
     *
     * @return list<string> modules dont la licence a été mise à jour
     */
    public function activate(string $token): array
    {
        $payload = LicenseToken::verify($token, $this->config->licenseKeys);
        if ($payload['instance'] !== strtolower($this->instance->id())) {
            throw new LicenseException('license.other_instance');
        }

        $repo = $this->em->getRepository(ModuleLicense::class);
        $applied = [];
        $same = 0;
        $entries = $payload['modules'];
        if (null !== $payload['ownership']) {
            $entries[self::OWNERSHIP] = $payload['ownership']['until'] ?? new \DateTimeImmutable(self::PERPETUAL);
        }
        foreach ($entries as $code => $expires) {
            $trial = in_array($code, $payload['trials'], true);
            $license = $repo->findOneBy(['moduleCode' => $code]);
            if (null !== $license && !self::replaces($license, $expires, $trial, $payload['validUntil'])) {
                $same += $license->getExpiresAt() == $expires ? 1 : 0;
                continue;
            }
            $license ??= new ModuleLicense($code);
            $license->apply($payload['id'], $payload['customer'], $payload['issuedAt'], $expires, $payload['graceDays'], trim($token), $trial, $payload['validUntil']);
            $this->em->persist($license);
            $applied[] = $code;
        }
        if ([] === $applied) {
            throw new LicenseException($same === count($entries) ? 'license.already_active' : 'license.older');
        }
        $this->em->flush();
        $this->cache = [];

        return $applied;
    }

    /**
     * Does a new entry replace the one in place? A later expiry always does; a
     * trial never replaces a real licence; at equal expiry, a real licence
     * replaces a trial, and a fresher token renews a short-lived one.
     */
    private static function replaces(ModuleLicense $current, \DateTimeImmutable $expires, bool $trial, ?\DateTimeImmutable $validUntil): bool
    {
        if ($trial && !$current->isTrial()) {
            return false;
        }
        if ($expires != $current->getExpiresAt()) {
            return $expires > $current->getExpiresAt();
        }
        if ($current->isTrial() && !$trial) {
            return true;
        }
        $old = $current->getValidUntil();

        return null !== $old && (null === $validUntil || $validUntil > $old);
    }

    /**
     * Début de l'essai du module : enregistré une fois, au premier passage où
     * le module est installé ; null tant qu'il ne l'est pas.
     */
    private function trialStart(string $code, \DateTimeImmutable $today): ?\DateTimeImmutable
    {
        $key = self::TRIAL_KEY.$code;
        $db = $this->em->getConnection();
        $value = $db->fetchOne('SELECT setting_value FROM instance_settings WHERE setting_key = ?', [$key]);
        if (false === $value) {
            $installed = $this->em->getRepository(Module::class)->findOneBy(['code' => $code])?->isInstalled() ?? false;
            if (!$installed) {
                return null;
            }
            // Deux requêtes simultanées : la première écriture gagne.
            $db->executeStatement('INSERT INTO instance_settings (setting_key, setting_value, updated_at) VALUES (?, ?, NOW()) ON CONFLICT (setting_key) DO NOTHING', [$key, $today->format('Y-m-d')]);
            $value = $db->fetchOne('SELECT setting_value FROM instance_settings WHERE setting_key = ?', [$key]);
        }

        return \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $value) ?: $today;
    }

    /** @return array<string, array<mixed>> */
    private function manifests(): array
    {
        if (null !== $this->manifests) {
            return $this->manifests;
        }
        $out = [];
        foreach (glob(rtrim($this->modulesPath, '/').'/*/module.php') ?: [] as $file) {
            $manifest = (static fn (string $f): mixed => include $f)($file);
            // Module en chantier ('available' => false) : ni installable, ni vendu.
            if (is_array($manifest) && isset($manifest['code']) && false !== ($manifest['available'] ?? true)) {
                $out[(string) $manifest['code']] = $manifest;
            }
        }

        return $this->manifests = $out;
    }
}
