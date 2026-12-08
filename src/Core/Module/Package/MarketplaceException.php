<?php

declare(strict_types=1);

namespace App\Core\Module\Package;

/**
 * Refus lors de l'obtention d'un module depuis le Marketplace. Le message est
 * une clé de traduction (domaine validators) ; `params` complète le texte.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class MarketplaceException extends \RuntimeException
{
    /** @param array<string, string|int> $params */
    public function __construct(string $key, public readonly array $params = [], public readonly int $status = 422, ?\Throwable $previous = null)
    {
        parent::__construct($key, 0, $previous);
    }
}
