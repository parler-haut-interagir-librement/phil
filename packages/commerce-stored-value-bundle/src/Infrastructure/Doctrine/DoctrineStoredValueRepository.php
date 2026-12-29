<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\Common\EventManager;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query\Expr\Join;
use Override;
use Phil\CommerceStoredValueBundle\Application\Contract\GiftCardBatchRepository;
use Phil\CommerceStoredValueBundle\Application\Contract\StoreCreditRecords;
use Phil\CommerceStoredValueBundle\Application\Contract\StoredValueLedger;
use Phil\CommerceStoredValueBundle\Application\InstrumentBalance;
use Phil\CommerceStoredValueBundle\Domain\Instrument\GiftCardOrigin;
use Phil\CommerceStoredValueBundle\Domain\Instrument\InstrumentKind;
use Phil\CommerceStoredValueBundle\Domain\Instrument\MovementKind;
use Phil\CommerceStoredValueBundle\Domain\Model\GiftCardBatch;
use Phil\CommerceStoredValueBundle\Domain\Model\Instrument;
use Phil\CommerceStoredValueBundle\Domain\Model\Movement;
use Phil\CommerceStoredValueBundle\Domain\Repository\InstrumentRepository;
use Phil\Money\Currency;
use Phil\Money\Money;
use Symfony\Component\Uid\Uuid;

/**
 * Gift cards, their batches, store credits and their movements through Doctrine.
 *
 * The cards an order issues, and a batch with its cards, are stored by an entity manager of their own, on the same
 * connection: a unique constraint refusing them closes that manager only, and leaves the application's own, with what it holds, open — and the
 * connection usable, the refusal rolled back to a savepoint when the caller had begun a transaction.
 */
final readonly class DoctrineStoredValueRepository implements InstrumentRepository, StoredValueLedger, GiftCardBatchRepository, StoreCreditRecords
{
    /** What `phil/commerce-returns-bundle` writes before the customer, in place of an order number, without a receipt. */
    private const string RECEIPTLESS = 'no-receipt:';

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function findInstrument(string $id): ?Instrument
    {
        return $this->entityManager->find(Instrument::class, $id);
    }

    #[Override]
    public function findByCodeHash(string $codeHash): ?Instrument
    {
        return $this->entityManager->getRepository(Instrument::class)->findOneBy(['codeHash' => $codeHash]);
    }

    #[Override]
    public function findStoreCredit(string $holder, string $currency): ?Instrument
    {
        // Only a store credit has a holder.
        $credit = $this->entityManager->getRepository(Instrument::class)->findOneBy(['holder' => $holder, 'currencyCode' => $currency]);

        // `utf8mb4_bin` ignores trailing spaces: `ann ` would be given the credit of `ann`.
        return $credit?->holder === $holder ? $credit : null;
    }

    #[Override]
    public function storeCreditsOf(string $holder): array
    {
        $credits = $this->entityManager->getRepository(Instrument::class)->findBy(['holder' => $holder], ['currencyCode' => 'ASC']);

        // `utf8mb4_bin` ignores trailing spaces.
        return array_values(array_filter($credits, static fn (Instrument $credit): bool => $credit->holder === $holder));
    }

    #[Override]
    public function eraseHolder(string $holder): void
    {
        $this->entityManager->wrapInTransaction(function () use ($holder): void {
            // A grant the caller did not write yet would be inserted, note included, after the updates below.
            $this->entityManager->flush();
            $credits = $this->storeCreditsOf($holder);
            $pseudonym = 'erased:'.Uuid::v4()->toRfc4122();

            foreach ($credits as $credit) {
                $credit->pseudonymize($pseudonym);
            }

            $ids = array_map(static fn (Instrument $credit): string => $credit->id, $credits);
            $this->entityManager->createQuery(\sprintf('UPDATE %s m SET m.note = NULL WHERE m.instrument IN (:ids)', Movement::class))
                ->setParameter('ids', $ids, ArrayParameterType::STRING)
                ->execute();
            $this->entityManager->createQuery(\sprintf('UPDATE %s m SET m.orderNumber = NULL WHERE m.instrument IN (:ids) AND m.orderNumber LIKE :receiptless', Movement::class))
                ->setParameter('ids', $ids, ArrayParameterType::STRING)
                ->setParameter('receiptless', self::RECEIPTLESS.'%')
                ->execute();
        });
    }

    #[Override]
    public function addInstrument(Instrument $instrument): void
    {
        $this->entityManager->persist($instrument);
    }

    #[Override]
    public function addMovement(Movement $movement): void
    {
        $this->entityManager->persist($movement);
    }

    #[Override]
    public function addIssuedCards(array $cards): bool
    {
        return $this->storeAtOnce(array_merge(...$cards));
    }

    #[Override]
    public function addBatch(GiftCardBatch $batch, array $cards): bool
    {
        return $this->storeAtOnce([$batch, ...array_merge(...$cards)]);
    }

    #[Override]
    public function batchLabelled(string $label): ?GiftCardBatch
    {
        return $this->entityManager->getRepository(GiftCardBatch::class)->findOneBy(['label' => $label]);
    }

    #[Override]
    public function movementUnderKey(string $instrument, string $idempotencyKey): ?Movement
    {
        return $this->entityManager->getRepository(Movement::class)->findOneBy(['instrument' => $instrument, 'idempotencyKey' => $idempotencyKey]);
    }

    #[Override]
    public function redemptionOf(string $payment): ?Movement
    {
        return $this->entityManager->getRepository(Movement::class)->findOneBy(['payment' => $payment, 'kind' => MovementKind::Redeemed]);
    }

    #[Override]
    public function issuedFor(string $orderNumber): int
    {
        return $this->entityManager->getRepository(Movement::class)->count(['orderNumber' => $orderNumber, 'kind' => MovementKind::Issued]);
    }

    #[Override]
    public function cardsIssuedFor(string $orderNumber): array
    {
        $ids = array_map(
            static fn (Movement $movement): string => $movement->instrument,
            $this->entityManager->getRepository(Movement::class)->findBy(['orderNumber' => $orderNumber, 'kind' => MovementKind::Issued]),
        );

        return $this->entityManager->getRepository(Instrument::class)->findBy(['id' => $ids], ['openedAt' => 'ASC', 'id' => 'ASC']);
    }

    #[Override]
    public function cardsInBatch(GiftCardBatch $batch): array
    {
        return $this->entityManager->getRepository(Instrument::class)->findBy(['batch' => $batch->id], ['openedAt' => 'ASC', 'id' => 'ASC']);
    }

    #[Override]
    public function movementsOf(string $instrument): array
    {
        return $this->entityManager->getRepository(Movement::class)->findBy(['instrument' => $instrument], ['occurredAt' => 'ASC', 'id' => 'ASC']);
    }

    #[Override]
    public function balancesAt(DateTimeImmutable $at): array
    {
        // The ORM hydrates the enum columns read as scalars into their enums.
        /** @var list<array{kind: InstrumentKind, origin: ?GiftCardOrigin, currency: string, expiresAt: ?DateTimeImmutable, balance: int|numeric-string}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('i.kind AS kind', 'i.origin AS origin', 'i.currencyCode AS currency', 'i.expiresAt AS expiresAt', 'SUM(m.amountMinorUnits) AS balance')
            ->from(Movement::class, 'm')
            ->join(Instrument::class, 'i', Join::WITH, 'i.id = m.instrument')
            ->where('m.occurredAt <= :at')
            // Every column read is grouped on, as PostgreSQL asks.
            ->groupBy('i.id')
            ->addGroupBy('i.kind')
            ->addGroupBy('i.origin')
            ->addGroupBy('i.currencyCode')
            ->addGroupBy('i.expiresAt')
            ->having('SUM(m.amountMinorUnits) <> 0')
            ->orderBy('i.id', 'ASC')
            ->setParameter('at', $at, Types::DATETIME_UTC_IMMUTABLE)
            ->getQuery()
            ->getResult();

        return array_map(static fn (array $row): InstrumentBalance => new InstrumentBalance(
            $row['kind'],
            $row['origin'],
            $row['expiresAt'],
            Money::of((int) $row['balance'], Currency::of($row['currency'])),
        ), $rows);
    }

    /**
     * Flushes the entities by a manager of their own: false, storing none, when a unique constraint refuses one.
     *
     * @param list<object> $entities
     */
    private function storeAtOnce(array $entities): bool
    {
        // The application's listeners see these entities stored, as any other.
        $events = $this->entityManager->getEventManager();
        $own = new EntityManager($this->entityManager->getConnection(), $this->entityManager->getConfiguration(), $events instanceof EventManager ? $events : null);

        foreach ($entities as $entity) {
            $own->persist($entity);
        }

        try {
            $own->flush();
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }
}
