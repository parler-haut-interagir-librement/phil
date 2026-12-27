<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use Override;
use Phil\CommerceBundle\Application\Contract\DocumentSeries;
use Phil\CommerceBundle\Application\Port\DocumentNumbering;
use Phil\CommerceBundle\Domain\Receipt\DocumentKind;
use Phil\CommerceBundle\Domain\ValueObject\DocumentType;
use Phil\CommerceBundle\Infrastructure\Doctrine\Entity\DocumentSequence;

/**
 * `DocumentNumbering` on a row per series of `phil_commerce_document_sequence`, locked for writing until the
 * transaction ends: two documents issued at once wait for each other, and a rolled-back document gives its number
 * back. The number is the series' prefix and the sequence padded with zeros: `R-00000001`.
 *
 * The counter is moved in SQL, never through the unit of work: the number is stored even when the caller keeps its
 * document with DBAL alone and never flushes the entity manager, and a long-lived entity manager holds no stale copy.
 * A series' first row is inserted on its own, in a savepoint: when two first issues race, the second one's insert
 * fails on the key, is rolled back to the savepoint, and the issue goes on with the row the first one created, waiting
 * on its lock.
 *
 * The register's types go through `nextIn()`, one series per type's code, under the same lock.
 */
final readonly class DoctrineDocumentNumbering implements DocumentNumbering, DocumentSeries
{
    /**
     * @param array<value-of<DocumentKind>, string> $prefixes kind → prefix
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private array $prefixes,
        private int $digits,
    ) {
    }

    #[Override]
    public function next(DocumentKind $kind): string
    {
        return ($this->prefixes[$kind->value] ?? '').str_pad((string) $this->sequence($kind->value), $this->digits, '0', \STR_PAD_LEFT);
    }

    #[Override]
    public function nextIn(DocumentType $type): string
    {
        return $type->format($this->sequence($type->code));
    }

    private function sequence(string $series): int
    {
        if (!$this->entityManager->getConnection()->isTransactionActive()) {
            throw new LogicException('A document number is taken inside a transaction, committed or rolled back with the document: wrap the issue in EntityManagerInterface::wrapInTransaction().');
        }

        if (!$this->advance($series)) {
            $this->createRow($series);

            if (!$this->advance($series)) {
                throw new LogicException(\sprintf('The document series "%s" has no row once created.', $series));
            }
        }

        $metadata = $this->entityManager->getClassMetadata(DocumentSequence::class);
        $last = $this->entityManager->getConnection()->fetchOne(\sprintf('SELECT %s FROM %s WHERE %s = ?', $metadata->getColumnName('last'), $metadata->getTableName(), $metadata->getColumnName('series')), [$series]);

        // A driver may return a BIGINT as a string.
        return is_numeric($last) ? (int) $last : throw new LogicException(\sprintf('The document series "%s" has no last number.', $series));
    }

    /**
     * Moves the series to its next number, which locks its row until the transaction ends; false when it has no row yet.
     */
    private function advance(string $series): bool
    {
        $metadata = $this->entityManager->getClassMetadata(DocumentSequence::class);
        $last = $metadata->getColumnName('last');

        return 1 === $this->entityManager->getConnection()->executeStatement(\sprintf('UPDATE %s SET %s = %s + 1 WHERE %s = ?', $metadata->getTableName(), $last, $last, $metadata->getColumnName('series')), [$series]);
    }

    private function createRow(string $series): void
    {
        $metadata = $this->entityManager->getClassMetadata(DocumentSequence::class);
        $connection = $this->entityManager->getConnection();

        try {
            // Nested in the caller's transaction, so in a savepoint: a duplicate key leaves the transaction usable.
            $connection->transactional(static fn (Connection $connection): int|string => $connection->insert($metadata->getTableName(), [
                $metadata->getColumnName('series') => $series,
                $metadata->getColumnName('last') => 0,
            ]));
        } catch (UniqueConstraintViolationException) {
            // Another transaction created the row first; its lock is taken next.
        }
    }
}
