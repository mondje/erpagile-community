<?php

declare(strict_types=1);

namespace App\Modules\Pos\Application;

use App\Core\Crud\Sequence;
use App\Core\Localization\Localization;
use App\Entity\Company;
use App\Entity\User;
use App\Modules\Pos\Domain\Entity\CashRegister;
use App\Modules\Pos\Domain\Entity\CashSession;
use App\Modules\Pos\Domain\Entity\PosPayment;
use App\Modules\Pos\Domain\Enum\PaymentKind;
use App\Modules\Pos\Domain\Enum\PaymentMethod;
use App\Modules\Pos\Domain\Enum\SessionStatus;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Caisse commune : ouverture et fermeture des sessions, encaissements et
 * remboursements. Les modules qui vendent au comptoir (restaurant, billetterie)
 * encaissent par ce service plutôt que d'écrire leurs propres règlements : une
 * seule caisse à compter le soir, un seul rapport Z, une seule écriture.
 *
 * Les méthodes renvoient une clé de traduction (domaine validators) quand
 * l'opération est refusée.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class CashDesk
{
    /** Tolérance d'arrondi sur les montants. */
    public const EPSILON = 0.005;

    /** Ouvre une session sur la caisse, avec le fond compté par le caissier. */
    public static function open(EntityManagerInterface $em, CashRegister $register, ?float $openingFloat = null, ?string $notes = null): CashSession|string
    {
        if (!$register->getActive()) {
            return 'pos.register.inactive';
        }
        if (null !== $register->getOpenSession()) {
            return 'pos.session.already_open';
        }
        if (null !== $openingFloat && $openingFloat < 0) {
            return 'pos.session.negative_float';
        }

        $company = $register->getCompany();
        $session = (new CashSession())
            ->setRegister($register)
            ->setStatus(SessionStatus::OPEN)
            ->setOpenedAt(new \DateTime())
            ->setOpeningFloat(round($openingFloat ?? $register->getDefaultFloat(), 2))
            ->setOpeningNotes(null !== $notes ? mb_substr($notes, 0, 255) : null)
            ->setCurrency(Localization::currency($company));
        $session->setCompany($company);
        self::number($em, $session);
        $register->refreshSession();

        return $session;
    }

    /** Numéro de session (CS-2026-0001), attribué une fois. */
    public static function number(EntityManagerInterface $em, CashSession $session): void
    {
        if ('' === $session->getNumber()) {
            $session->setNumber(Sequence::next($em, CashSession::class, 'number', $session->getCompany(), 'CS'));
        }
    }

    /**
     * Session où encaisser : celle de la caisse demandée, sinon celle que
     * l'utilisateur a ouverte, sinon la seule session ouverte de la société.
     */
    public static function current(EntityManagerInterface $em, ?Company $company, ?CashRegister $register = null, ?User $user = null): ?CashSession
    {
        if (null !== $register) {
            return $register->getOpenSession();
        }

        $repository = $em->getRepository(CashSession::class);
        $criteria = ['status' => SessionStatus::OPEN] + (null !== $company ? ['company' => $company] : []);
        if (null !== $user && ($own = $repository->findOneBy($criteria + ['createdBy' => $user], ['openedAt' => 'DESC']))) {
            return $own;
        }
        $open = $repository->findBy($criteria, ['openedAt' => 'DESC'], 2);

        return 1 === count($open) ? $open[0] : null;
    }

    /**
     * Encaisse un montant dans la session ouverte. En espèces, le montant remis
     * (s'il est donné) doit couvrir le montant et la monnaie est calculée.
     *
     * @param array{source?: string, sourceId?: string|null, sourceNumber?: string|null, tendered?: float|null, reference?: string|null, taxAmount?: float, incomeRole?: string} $options
     */
    public static function collect(EntityManagerInterface $em, CashSession $session, float $amount, PaymentMethod $method, string $label, array $options = []): PosPayment|string
    {
        if (!$session->isOpen()) {
            return 'pos.session.not_open';
        }
        $amount = round($amount, 2);
        if ($amount < 0.01) {
            return 'pos.payment.amount_positive';
        }

        $payment = (new PosPayment())
            ->setKind(PaymentKind::SALE)
            ->setMethod($method)
            ->setAmount($amount)
            ->setLabel(mb_substr('' !== trim($label) ? $label : '—', 0, 255))
            ->setPaidAt(new \DateTime())
            ->setSource(mb_substr($options['source'] ?? 'pos', 0, 30))
            ->setSourceId($options['sourceId'] ?? null)
            ->setSourceNumber(isset($options['sourceNumber']) ? mb_substr((string) $options['sourceNumber'], 0, 50) : null)
            ->setReference(isset($options['reference']) && '' !== trim((string) $options['reference']) ? mb_substr((string) $options['reference'], 0, 100) : null)
            ->setTaxAmount(round(max(0.0, min($amount, (float) ($options['taxAmount'] ?? 0.0))), 2))
            ->setIncomeRole($options['incomeRole'] ?? 'income');

        $tendered = $options['tendered'] ?? null;
        if ($method->isCash() && null !== $tendered) {
            $tendered = round((float) $tendered, 2);
            if ($tendered + self::EPSILON < $amount) {
                return 'pos.payment.tendered_too_low';
            }
            $payment->setTendered($tendered)->setChangeGiven(round($tendered - $amount, 2));
        }

        return self::record($em, $session, $payment);
    }

    /**
     * Rembourse tout ou partie d'un encaissement, dans la session ouverte
     * donnée (pas forcément celle de la vente) et par défaut dans le même mode.
     */
    public static function refund(EntityManagerInterface $em, CashSession $session, PosPayment $original, ?float $amount = null, ?PaymentMethod $method = null, ?string $reason = null): PosPayment|string
    {
        if (!$session->isOpen()) {
            return 'pos.session.not_open';
        }
        if ($original->isRefund()) {
            return 'pos.payment.refund_of_refund';
        }
        $refundable = self::refundable($em, $original);
        $amount = round($amount ?? $refundable, 2);
        if ($amount < 0.01) {
            return 'pos.payment.amount_positive';
        }
        if ($amount - $refundable > self::EPSILON) {
            return 'pos.payment.refund_exceeds';
        }

        $share = $original->getAmount() > 0 ? $amount / $original->getAmount() : 0.0;
        $payment = (new PosPayment())
            ->setKind(PaymentKind::REFUND)
            ->setMethod($method ?? $original->getMethod())
            ->setAmount($amount)
            ->setLabel(mb_substr(trim(($reason ?? '') ?: $original->getLabel()), 0, 255))
            ->setPaidAt(new \DateTime())
            ->setSource($original->getSource())
            ->setSourceId($original->getSourceId())
            ->setSourceNumber($original->getSourceNumber())
            ->setTaxAmount(round($original->getTaxAmount() * $share, 2))
            ->setIncomeRole($original->getIncomeRole())
            ->setRefundOf($original);

        return self::record($em, $session, $payment);
    }

    /** Reste remboursable d'un encaissement (déjà remboursé déduit). */
    public static function refundable(EntityManagerInterface $em, PosPayment $original): float
    {
        $refunded = (float) $em->createQueryBuilder()
            ->select('COALESCE(SUM(p.amount), 0)')
            ->from(PosPayment::class, 'p')
            ->where('p.refundOf = :original')
            ->setParameter('original', $original)
            ->getQuery()->getSingleScalarResult();

        return round(max(0.0, $original->getAmount() - $refunded), 2);
    }

    /**
     * Ferme la session : espèces comptées, montant attendu figé, écart.
     */
    public static function close(CashSession $session, float $countedCash, ?string $notes, ?User $user): ?string
    {
        if (!$session->isOpen()) {
            return 'pos.session.not_open';
        }
        if ($countedCash < 0) {
            return 'pos.session.negative_count';
        }
        $expected = $session->getExpectedCashNow();
        $session->setCountedCash(round($countedCash, 2))
            ->setExpectedCash($expected)
            ->setDifference(round($countedCash - $expected, 2))
            ->setClosingNotes(null !== $notes && '' !== trim($notes) ? $notes : null)
            ->setClosedAt(new \DateTime())
            ->setClosedBy($user ? self::name($user) : null)
            ->setStatus(SessionStatus::CLOSED);
        $session->getRegister()?->refreshSession();

        return null;
    }

    /** Rouvre une session fermée par erreur, tant qu'elle n'est pas comptabilisée. */
    public static function reopen(CashSession $session): ?string
    {
        if (SessionStatus::CLOSED !== $session->getStatus()) {
            return 'pos.session.not_closed';
        }
        $register = $session->getRegister();
        if (null !== $register?->getOpenSession()) {
            return 'pos.session.already_open';
        }
        $session->setStatus(SessionStatus::OPEN)->setClosedAt(null)->setClosedBy(null)
            ->setCountedCash(null)->setExpectedCash(null)->setDifference(null);
        $register?->refreshSession();

        return null;
    }

    /**
     * Encaissements d'une pièce (commande, billet), remboursements déduits.
     */
    public static function paidFor(EntityManagerInterface $em, string $source, string $sourceId): float
    {
        $rows = $em->createQueryBuilder()
            ->select('p.kind AS kind, SUM(p.amount) AS amount')
            ->from(PosPayment::class, 'p')
            ->where('p.source = :source AND p.sourceId = :id')
            ->setParameter('source', $source)->setParameter('id', $sourceId)
            ->groupBy('p.kind')
            ->getQuery()->getArrayResult();
        $total = 0.0;
        foreach ($rows as $row) {
            $kind = $row['kind'] instanceof PaymentKind ? $row['kind'] : PaymentKind::from((string) $row['kind']);
            $total += PaymentKind::REFUND === $kind ? -(float) $row['amount'] : (float) $row['amount'];
        }

        return round($total, 2);
    }

    /** @return list<PosPayment> */
    public static function paymentsFor(EntityManagerInterface $em, string $source, string $sourceId): array
    {
        return $em->getRepository(PosPayment::class)->findBy(['source' => $source, 'sourceId' => $sourceId], ['paidAt' => 'ASC']);
    }

    private static function record(EntityManagerInterface $em, CashSession $session, PosPayment $payment): PosPayment
    {
        $payment->setCompany($session->getCompany());
        $payment->setNumber(Sequence::next($em, PosPayment::class, 'number', $session->getCompany(), 'TK'));
        $session->addPayment($payment);
        $em->persist($payment);
        // Numéro suivant lu en base : chaque ticket est écrit avant le prochain.
        $em->flush();

        return $payment;
    }

    private static function name(User $user): string
    {
        $name = trim($user->getFirstName().' '.$user->getLastName());

        return mb_substr('' !== $name ? $name : $user->getUsername(), 0, 100);
    }
}
