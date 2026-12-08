<?php

declare(strict_types=1);

namespace App\Modules\CRM\Application\Portal;

use App\Modules\CRM\Domain\Entity\Customer;
use App\Modules\CRM\Domain\Entity\PortalAccess;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rubrique du portail client fournie par un module (devis, factures,
 * tickets…). Toute classe qui l'implémente est trouvée seule ; elle n'est
 * montrée que si son module est installé. Une rubrique ne lit et n'écrit que
 * les pièces du client connecté : c'est elle qui filtre.
 *
 * Élément d'une liste : `{id, number, title, date, dueDate, amount, amountDue,
 * currency, status, statusLabel, tone (neutral|info|success|warning|danger),
 * pdf, actions: [{code, label, confirm?, fields?}], details: [{label, value}]}`.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[AutoconfigureTag(self::TAG)]
interface PortalSection
{
    public const TAG = 'erpagile.portal_section';

    /** Code de la rubrique (« invoices »), libellé `section.<code>` du domaine `portal`. */
    public function code(): string;

    /** Module qui la fournit (installé, sinon la rubrique n'apparaît pas). */
    public function module(): string;

    /** Ordre dans le menu du portail. */
    public function position(): int;

    /** Nombre de pièces, pour le tableau de bord. */
    public function count(Customer $customer): int;

    /** Ce qui demande l'attention du client (factures à régler, devis à signer…), pour le tableau de bord. */
    public function pending(Customer $customer): int;

    /**
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function list(Customer $customer, int $page, int $limit, string $locale): array;

    /** PDF d'une pièce du client, ou null (inconnue, d'un autre client, sans PDF). */
    public function pdf(Customer $customer, string $id, string $locale): ?Response;

    /**
     * Action sur une pièce (accepter un devis, noter un ticket).
     *
     * @param array<string, mixed> $data
     *
     * @return string|null clé de refus (domaine validators), null si fait
     */
    public function act(Customer $customer, PortalAccess $access, string $id, string $action, array $data): ?string;

    /** Champs de création proposés au client (vide = la rubrique ne crée rien). */
    public function createFields(string $locale): array;

    /**
     * Création par le client (un ticket).
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>|string l'élément créé, ou la clé du refus
     */
    public function create(Customer $customer, PortalAccess $access, array $data, string $locale): array|string;
}
