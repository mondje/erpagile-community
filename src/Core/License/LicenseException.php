<?php

declare(strict_types=1);

namespace App\Core\License;

/**
 * Licence refusée. Le message est une clé de traduction (domaine validators).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class LicenseException extends \RuntimeException
{
    /** @param array<string, string|int> $params */
    public function __construct(string $key, public readonly array $params = [], public readonly int $status = 422)
    {
        parent::__construct($key);
    }
}
