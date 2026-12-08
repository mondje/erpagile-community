<?php

declare(strict_types=1);

namespace App\Security\TwoFactor;

use App\Entity\User;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;

/**
 * Double authentification (TOTP) des comptes ERP.
 *
 * - Mise en place en deux temps : un secret proposé (10 min, en cache), puis
 *   confirmé par un premier code ; 10 codes de secours montrés une seule fois
 *   (seules leurs empreintes sont gardées).
 * - Connexion : après le mot de passe, un défi (5 min, 5 essais) attend le code
 *   de l'application ou un code de secours (consommé). Un même code ne sert
 *   qu'une fois ; 10 échecs en 15 min bloquent le compte pour ce quart d'heure.
 * - Réglage d'instance : double authentification exigée des administrateurs.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class TwoFactor
{
    public const ISSUER = 'ERP Agile';
    private const RECOVERY_COUNT = 10;
    private const RECOVERY_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    private const SETUP_TTL = 600;
    private const CHALLENGE_TTL = 300;
    private const CHALLENGE_ATTEMPTS = 5;
    private const FAILURES_PER_WINDOW = 10;
    private const WINDOW = 900;
    private const REQUIRE_ADMINS = 'security_require_2fa_admins';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly SecretBox $box,
        private readonly CacheItemPoolInterface $cache,
        private readonly Connection $db,
    ) {
    }

    /** @return array{secret: string, uri: string} */
    public function beginSetup(User $user): array
    {
        $secret = Totp::generateSecret();
        $item = $this->cache->getItem($this->key('setup', $user))->set($secret)->expiresAfter(self::SETUP_TTL);
        $this->cache->save($item);

        return ['secret' => $secret, 'uri' => Totp::uri(self::ISSUER, $user->getEmail(), $secret)];
    }

    /**
     * Premier code de l'application : la double authentification est active.
     *
     * @return list<string>|null codes de secours (montrés une fois), null si le code ne correspond pas
     */
    public function confirmSetup(User $user, string $code, ?int $time = null): ?array
    {
        $item = $this->cache->getItem($this->key('setup', $user));
        $secret = $item->isHit() ? (string) $item->get() : '';
        if ('' === $secret || null === ($step = Totp::match($secret, $code, $time ?? time()))) {
            return null;
        }
        $this->cache->deleteItem($this->key('setup', $user));
        $this->remember($user, $step);
        [$codes, $hashes] = $this->recoveryCodes();
        $user->enableTwoFactor($this->box->seal($secret), $hashes);
        $this->em->flush();

        return $codes;
    }

    public function disable(User $user): void
    {
        $user->disableTwoFactor();
        $this->em->flush();
    }

    /** @return list<string> nouveaux codes de secours (les anciens ne valent plus) */
    public function regenerateRecovery(User $user): array
    {
        [$codes, $hashes] = $this->recoveryCodes();
        $user->setRecoveryCodeHashes($hashes);
        $this->em->flush();

        return $codes;
    }

    /** Code de l'application (jamais deux fois le même) ou code de secours (consommé). */
    public function verify(User $user, string $code, ?int $time = null): bool
    {
        if (!$user->isTwoFactorEnabled() || $this->locked($user)) {
            return false;
        }
        $secret = $this->box->open((string) $user->getTotpSecret());
        $step = null === $secret ? null : Totp::match($secret, $code, $time ?? time());
        $last = $this->cache->getItem($this->key('last', $user));
        if (null !== $step && (!$last->isHit() || $step > (int) $last->get())) {
            $this->remember($user, $step);

            return true;
        }
        $hash = self::recoveryHash($code);
        $hashes = $user->getRecoveryCodeHashes();
        foreach ($hashes as $i => $known) {
            if (hash_equals($known, $hash)) {
                unset($hashes[$i]);
                $user->setRecoveryCodeHashes(array_values($hashes));
                $this->em->flush();

                return true;
            }
        }
        $this->fail($user);

        return false;
    }

    public function locked(User $user): bool
    {
        $item = $this->cache->getItem($this->key('fail', $user));

        return $item->isHit() && (int) $item->get() >= self::FAILURES_PER_WINDOW;
    }

    /** Défi de connexion, après le mot de passe. */
    public function createChallenge(User $user): string
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $item = $this->cache->getItem('totp_challenge_'.hash('sha256', $token))->set(['user' => (string) $user->getId(), 'attempts' => 0])->expiresAfter(self::CHALLENGE_TTL);
        $this->cache->save($item);

        return $token;
    }

    /**
     * @return User|string l'utilisateur si le code est bon, sinon la raison (expired | invalid | locked)
     */
    public function resolveChallenge(string $token, string $code): User|string
    {
        $item = $this->cache->getItem('totp_challenge_'.hash('sha256', $token));
        $data = $item->isHit() ? $item->get() : null;
        $user = is_array($data) ? $this->em->find(User::class, $data['user']) : null;
        if (!$user instanceof User || !$user->isActive() || $data['attempts'] >= self::CHALLENGE_ATTEMPTS) {
            return 'expired';
        }
        if ($this->locked($user)) {
            return 'locked';
        }
        if (!$this->verify($user, $code)) {
            ++$data['attempts'];
            $this->cache->save($item->set($data));

            return $this->locked($user) ? 'locked' : 'invalid';
        }
        $this->cache->deleteItem('totp_challenge_'.hash('sha256', $token));
        $this->cache->deleteItem($this->key('fail', $user));

        return $user;
    }

    public function requiredForAdmins(): bool
    {
        return '1' === $this->db->fetchOne('SELECT setting_value FROM instance_settings WHERE setting_key = ?', [self::REQUIRE_ADMINS]);
    }

    public function setRequiredForAdmins(bool $required): void
    {
        $this->db->executeStatement(
            'INSERT INTO instance_settings (setting_key, setting_value, updated_at) VALUES (?, ?, NOW()) ON CONFLICT (setting_key) DO UPDATE SET setting_value = EXCLUDED.setting_value, updated_at = NOW()',
            [self::REQUIRE_ADMINS, $required ? '1' : '0'],
        );
    }

    /** Administrateur sans double authentification alors qu'elle est exigée : il doit la mettre en place. */
    public function mustSetup(User $user): bool
    {
        return $user->isAdmin() && !$user->isTwoFactorEnabled() && $this->requiredForAdmins();
    }

    public static function recoveryHash(string $code): string
    {
        return hash('sha256', strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code)));
    }

    /** @return array{0: list<string>, 1: list<string>} */
    private function recoveryCodes(): array
    {
        $codes = [];
        for ($i = 0; $i < self::RECOVERY_COUNT; ++$i) {
            $raw = '';
            for ($j = 0; $j < 8; ++$j) {
                $raw .= self::RECOVERY_ALPHABET[random_int(0, strlen(self::RECOVERY_ALPHABET) - 1)];
            }
            $codes[] = substr($raw, 0, 4).'-'.substr($raw, 4);
        }

        return [$codes, array_map(self::recoveryHash(...), $codes)];
    }

    private function remember(User $user, int $step): void
    {
        $this->cache->save($this->cache->getItem($this->key('last', $user))->set($step)->expiresAfter(3 * Totp::STEP));
    }

    private function fail(User $user): void
    {
        $item = $this->cache->getItem($this->key('fail', $user));
        $this->cache->save($item->set(($item->isHit() ? (int) $item->get() : 0) + 1)->expiresAfter(self::WINDOW));
    }

    private function key(string $what, User $user): string
    {
        return 'totp_'.$what.'_'.str_replace('-', '', (string) $user->getId());
    }
}
