<?php

declare(strict_types=1);

namespace App\Core\Schedule;

/**
 * Résultat d'une exécution : `ok` (travail fait), `idle` (rien à faire),
 * `skipped` (module absent, licence en lecture seule, service non configuré)
 * ou `error`. Le message est une clé du domaine `schedule`, traduite à
 * l'affichage dans la langue de l'utilisateur.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class JobResult
{
    public const OK = 'ok';
    public const IDLE = 'idle';
    public const SKIPPED = 'skipped';
    public const ERROR = 'error';

    /** @param array<string, scalar> $params */
    private function __construct(public readonly string $status, public readonly string $key, public readonly array $params = [], public readonly ?string $error = null)
    {
    }

    /** @param array<string, scalar> $params */
    public static function ok(string $key, array $params = []): self
    {
        return new self(self::OK, $key, $params);
    }

    /** @param array<string, scalar> $params */
    public static function idle(string $key, array $params = []): self
    {
        return new self(self::IDLE, $key, $params);
    }

    /** @param array<string, scalar> $params */
    public static function skipped(string $key, array $params = []): self
    {
        return new self(self::SKIPPED, $key, $params);
    }

    public static function error(string $detail): self
    {
        return new self(self::ERROR, 'run.error', [], mb_substr($detail, 0, 4000));
    }

    /** Résultat selon un nombre de choses faites : `ok` s'il y en a, `idle` sinon. */
    public static function count(int $done, string $okKey, string $idleKey, array $params = []): self
    {
        return $done > 0 ? self::ok($okKey, ['%count%' => $done] + $params) : self::idle($idleKey, $params);
    }
}
