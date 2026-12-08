<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Application\EInvoice;

/**
 * Refus de certification : clé de traduction (domaine validators) et paramètres.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class EInvoiceException extends \RuntimeException
{
    /** @param array<string, string|int> $params */
    public function __construct(public readonly string $key, public readonly array $params = [], ?\Throwable $previous = null)
    {
        parent::__construct($key, 0, $previous);
    }
}
