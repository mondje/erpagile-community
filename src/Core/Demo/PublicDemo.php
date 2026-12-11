<?php

declare(strict_types=1);

namespace App\Core\Demo;

use App\Core\Backup\BackupService;
use App\Entity\User;
use App\Security\PasswordPolicy;
use App\Shared\Enum\UserType;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Instance de démonstration publique (DEMO_MODE=1) : profils affichés sur
 * l'écran de connexion avec un mot de passe commun et public (DEMO_PASSWORD),
 * remise à zéro chaque nuit.
 *
 * La remise à zéro restaure l'installation de base (sauvegarde prise une fois
 * par l'exploitant : administrateur, modules, licence) puis recharge la société
 * de démonstration, datée du jour : les écrans « du jour » restent vivants.
 * Toutes les données saisies par les visiteurs disparaissent : cette mise en
 * service n'a de sens que pour une vitrine.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class PublicDemo
{
    private const SETTING = 'demo_accounts';
    public const BASE_ARCHIVE = 'base.tar.gz';

    public function __construct(
        private readonly Connection $db,
        private readonly EntityManagerInterface $em,
        private readonly BackupService $backups,
        private readonly DemoLoader $loader,
        #[Autowire('%kernel.project_dir%')] private readonly string $projectDir,
        #[Autowire('%env(bool:default::DEMO_MODE)%')] private readonly ?bool $enabled = null,
        #[Autowire('%env(default::DEMO_PASSWORD)%')] private readonly ?string $password = null,
        #[Autowire('%env(default::DEMO_RESET_AT)%')] private readonly ?string $resetAt = null,
        private readonly ?PasswordPolicy $passwords = null,
    ) {
    }

    public function enabled(): bool
    {
        return true === $this->enabled;
    }

    /** Mot de passe commun des profils : au moins 8 caractères, sinon la démonstration reste fermée. */
    public function password(): ?string
    {
        $password = trim((string) $this->password);

        return mb_strlen($password) >= 8 ? $password : null;
    }

    public function resetAt(): string
    {
        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $this->resetAt) ? (string) $this->resetAt : '03:00';
    }

    public function directory(): string
    {
        return $this->projectDir.'/var/demo';
    }

    public function baseArchive(): string
    {
        return $this->directory().'/'.self::BASE_ARCHIVE;
    }

    /**
     * Ce que l'écran de connexion montre : profils et mot de passe commun.
     *
     * @return array{password: string, resetAt: string, accounts: list<array{email: string, name: string, role: string}>}|null
     */
    public function publicInfo(): ?array
    {
        if (!$this->enabled() || null === $this->password()) {
            return null;
        }
        $raw = $this->db->fetchOne('SELECT setting_value FROM instance_settings WHERE setting_key = ?', [self::SETTING]);
        $accounts = \is_string($raw) ? json_decode($raw, true) : null;

        return [
            'password' => (string) $this->password(),
            'resetAt' => $this->resetAt(),
            'accounts' => \is_array($accounts) ? array_values(array_filter($accounts, 'is_array')) : [],
        ];
    }

    /** Compte de démonstration (profil public) : ses réglages personnels sont figés. */
    public function isDemoAccount(User $user): bool
    {
        return $this->enabled() && !$user->isAdmin();
    }

    /** Sauvegarde de l'installation de base, à faire une fois l'instance préparée. */
    public function saveBase(): string
    {
        $this->assertReady();
        (new Filesystem())->mkdir($this->directory(), 0o750);
        $archive = $this->backups->create($this->directory());
        (new Filesystem())->rename($archive, $this->baseArchive(), true);

        return $this->baseArchive();
    }

    /**
     * Remise à zéro : base restaurée, société de démonstration rechargée, profils
     * publiés pour l'écran de connexion.
     *
     * @param callable(string): void|null $log
     *
     * @return array{company: string, accounts: int}
     */
    public function reset(string $country = 'ci', ?callable $log = null): array
    {
        $this->assertReady();
        if (!is_file($this->baseArchive())) {
            throw new \RuntimeException('Installation de base absente : lancez d\'abord erpagile:demo:reset --save-base.');
        }
        $log ??= static fn (string $line) => null;
        $log('Restauration de l\'installation de base');
        $this->backups->restore($this->baseArchive());
        $this->em->clear();

        $admin = $this->em->getRepository(User::class)->findOneBy(['userType' => UserType::ADMIN, 'isActive' => true], ['createdAt' => 'ASC']);
        if (!$admin instanceof User) {
            throw new \RuntimeException('L\'installation de base n\'a pas d\'administrateur actif.');
        }
        $result = $this->loader->load($admin, $country, $log, null, true, $this->password());

        $accounts = array_map(static fn (array $a): array => ['email' => $a['email'], 'name' => $a['name'] ?? $a['email'], 'role' => $a['role']], $result['users']);
        // Direction en tête : c'est le profil qui voit tout.
        usort($accounts, static fn (array $a, array $b): int => (str_starts_with($b['email'], 'direction@') <=> str_starts_with($a['email'], 'direction@')));
        $this->db->executeStatement(
            'INSERT INTO instance_settings (setting_key, setting_value, updated_at) VALUES (?, ?, NOW()) ON CONFLICT (setting_key) DO UPDATE SET setting_value = EXCLUDED.setting_value, updated_at = NOW()',
            [self::SETTING, json_encode($accounts, \JSON_UNESCAPED_UNICODE)],
        );

        return ['company' => $result['company'], 'accounts' => \count($accounts)];
    }

    private function assertReady(): void
    {
        if (!$this->enabled()) {
            throw new \RuntimeException('DEMO_MODE n\'est pas activé : cette commande efface toutes les données.');
        }
        if (null === $this->password()) {
            throw new \RuntimeException('DEMO_PASSWORD manque (8 caractères au moins).');
        }
        // Checked before anything is erased: the profiles are created with this
        // password, and the user rules refuse a weak one halfway through the reset.
        if (null !== $this->passwords && [] !== $violations = $this->passwords->violations($this->password())) {
            throw new \RuntimeException(\sprintf('DEMO_PASSWORD refusé (%s) : choisissez un mot de passe plus robuste, par exemple trois mots et un chiffre (Lagune-Demo-2026).', implode(' ', $violations)));
        }
    }
}
