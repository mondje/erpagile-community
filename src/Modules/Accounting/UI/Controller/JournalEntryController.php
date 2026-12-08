<?php

declare(strict_types=1);

namespace App\Modules\Accounting\UI\Controller;

use App\Core\Crud\ResourceController;
use App\Core\Crud\Sequence;
use App\Modules\Accounting\Domain\Entity\Account;
use App\Modules\Accounting\Domain\Entity\AnalyticAccount;
use App\Modules\Accounting\Domain\Entity\Journal;
use App\Modules\Accounting\Domain\Entity\JournalEntry;
use App\Modules\Accounting\Domain\Entity\JournalEntryLine;
use App\Modules\Accounting\Domain\Enum\EntryStatus;
use App\Modules\Accounting\Service\Poster;
use App\Routing\RouteRequirements;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Écritures comptables : générées par les factures et règlements, ou saisies
 * manuellement (opérations diverses). Une écriture validée est figée.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/accounting/entries', name: 'accounting_entries_')]
class JournalEntryController extends ResourceController
{
    public function __construct(private readonly Poster $poster)
    {
    }

    protected static function entityClass(): string
    {
        return JournalEntry::class;
    }

    protected static function moduleCode(): string
    {
        return 'accounting';
    }

    protected static function permissionResource(): string
    {
        return 'journal_entries';
    }

    protected static function relations(): array
    {
        return ['journal' => Journal::class];
    }

    protected static function dates(): array
    {
        return ['entryDate'];
    }

    protected static function readOnlyFields(): array
    {
        return ['reference', 'status', 'kind', 'totalDebit', 'totalCredit', 'postedAt', 'lines', 'balanced'];
    }

    protected static function searchFields(): array
    {
        return ['reference', 'label', 'sourceDocument'];
    }

    protected static function sortFields(): array
    {
        return ['entryDate', 'reference', 'totalDebit', 'createdAt'];
    }

    protected static function filters(): array
    {
        return ['journalId' => ['journal', 'ref'], 'status' => ['status'], 'kind' => ['kind'], 'from' => ['entryDate', 'gte'], 'to' => ['entryDate', 'lte']];
    }

    protected static function defaultSort(): array
    {
        return ['entryDate', 'DESC'];
    }

    protected static function lineSpec(): ?array
    {
        return ['class' => JournalEntryLine::class, 'parent' => 'entry', 'collection' => 'lines', 'relations' => ['account' => Account::class, 'analyticAccount' => AnalyticAccount::class]];
    }

    protected function lineLock(object $parent): ?string
    {
        /* @var JournalEntry $parent */
        return EntryStatus::DRAFT === $parent->getStatus() ? null : 'accounting.entry.locked';
    }

    protected function recompute(object $parent, EntityManagerInterface $em): void
    {
        /* @var JournalEntry $parent */
        $parent->recomputeTotals();
    }

    protected function prepare(object $entity, array $data, EntityManagerInterface $em, bool $creating): void
    {
        /** @var JournalEntry $entity */
        if ($creating && $entity->getJournal()) {
            $entity->setReference(Sequence::next($em, JournalEntry::class, 'reference', $entity->getCompany(), $entity->getJournal()->getCode()));
        }
    }

    protected function check(object $entity, EntityManagerInterface $em, bool $creating): array
    {
        /* @var JournalEntry $entity */
        return !$creating && EntryStatus::DRAFT !== $entity->getStatus() ? ['status' => ['accounting.entry.locked']] : [];
    }

    #[Route(path: '/{id}/post', name: 'post', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function post(string $id, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('post_journal_entries', 'accounting');

        return $this->transition($id, $request, $em, function (JournalEntry $entry) {
            if (EntryStatus::DRAFT !== $entry->getStatus()) {
                return 'accounting.entry.locked';
            }

            return $this->poster->postEntry($entry);
        }, permission: 'post_journal_entries');
    }

    #[Route(path: '/{id}', name: 'delete', requirements: ['id' => RouteRequirements::UUID], methods: ['DELETE'])]
    public function delete(string $id, Request $request, EntityManagerInterface $em): Response
    {
        /** @var JournalEntry $entry */
        $entry = $this->findOr404($id, $request, $em);

        if (EntryStatus::DRAFT !== $entry->getStatus()) {
            $message = $this->getTranslator()->trans('accounting.entry.locked', [], 'validators');

            return $this->json(['title' => $message, 'violations' => ['status' => [$message]]], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return parent::delete($id, $request, $em);
    }
}
