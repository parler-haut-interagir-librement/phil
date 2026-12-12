<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\ConversionException;
use Doctrine\DBAL\Types\Types;
use JsonException;
use Override;
use Phil\ContentTransfer\Action;
use Phil\ContentTransferBundle\Application\Contract\ReceiptStoreInterface;
use Phil\ContentTransferBundle\Application\Exception\StoredReceiptUnreadable;
use Phil\ContentTransferBundle\Application\Receipt;
use ValueError;

/**
 * The receipts in the table `phil_content_transfer_receipts`, read in the order they were received: by identifier, a
 * ULID that grows with time. The report of an import is a JSON object of the counts by action and the links left.
 */
final readonly class DbalReceiptStore implements ReceiptStoreInterface
{
    private const string TABLE = ContentTransferTables::RECEIPTS;

    private const string COLUMNS = 'id, origin, source, sha256, exported_at, received_at, items, allow_localhost, imported_at, report';

    private const array TYPES = [
        'exported_at' => Types::DATETIME_UTC_IMMUTABLE,
        'received_at' => Types::DATETIME_UTC_IMMUTABLE,
        'imported_at' => Types::DATETIME_UTC_IMMUTABLE,
        'allow_localhost' => Types::BOOLEAN,
    ];

    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function add(Receipt $receipt, string $package): void
    {
        $this->connection->insert(self::TABLE, [
            'id' => $receipt->id,
            'origin' => $receipt->origin,
            'source' => $receipt->source,
            'sha256' => $receipt->sha256,
            'exported_at' => $receipt->exportedAt,
            'received_at' => $receipt->receivedAt,
            'items' => $receipt->items,
            'allow_localhost' => $receipt->allowLocalhost,
            'imported_at' => null,
            'report' => null,
            'package' => $package,
        ], self::TYPES);
    }

    #[Override]
    public function find(string $id): ?Receipt
    {
        $row = $this->connection->fetchAssociative('SELECT '.self::COLUMNS.' FROM '.self::TABLE.' WHERE id = ?', [$id]);

        return false === $row ? null : $this->receipt($row);
    }

    #[Override]
    public function package(string $id): ?string
    {
        $package = $this->connection->fetchOne('SELECT package FROM '.self::TABLE.' WHERE id = ?', [$id]);

        return \is_string($package) ? $package : null;
    }

    #[Override]
    public function markImported(Receipt $receipt, bool $releasePackage): void
    {
        $values = [
            'imported_at' => $receipt->importedAt,
            'report' => json_encode(['counts' => $receipt->counts, 'remaining_links' => $receipt->remainingLinks], \JSON_THROW_ON_ERROR),
        ];

        if ($releasePackage) {
            $values['package'] = null;
        }

        $this->connection->update(self::TABLE, $values, ['id' => $receipt->id], self::TYPES);
    }

    #[Override]
    public function recent(int $limit): array
    {
        $sql = $this->connection->getDatabasePlatform()->modifyLimitQuery('SELECT '.self::COLUMNS.' FROM '.self::TABLE.' ORDER BY id DESC', $limit);

        return array_map($this->receipt(...), $this->connection->fetchAllAssociative($sql));
    }

    /**
     * @param array<string, mixed> $row
     *
     * @throws StoredReceiptUnreadable when the row holds what the bundle never writes
     */
    private function receipt(array $row): Receipt
    {
        $id = \is_string($row['id']) ? $row['id'] : '';

        try {
            [$counts, $remainingLinks] = $this->report($row['report']);

            return new Receipt(
                $id,
                $this->string($row['origin']),
                null === $row['source'] ? null : $this->string($row['source']),
                $this->string($row['sha256']),
                $this->instant($row['exported_at']) ?? throw new ValueError('A package has its instant of export.'),
                $this->instant($row['received_at']) ?? throw new ValueError('A package has its instant of reception.'),
                $this->integer($row['items']),
                (bool) $this->connection->convertToPHPValue($row['allow_localhost'], Types::BOOLEAN),
                $this->instant($row['imported_at']),
                $counts,
                $remainingLinks,
            );
        } catch (ConversionException|JsonException|ValueError $exception) {
            throw StoredReceiptUnreadable::row($id, $exception);
        }
    }

    /**
     * @return array{array<string, int>, int}
     *
     * @throws JsonException|ValueError
     */
    private function report(mixed $report): array
    {
        if (null === $report) {
            return [[], 0];
        }

        $decoded = json_decode($this->string($report), true, flags: \JSON_THROW_ON_ERROR);

        if (!\is_array($decoded) || !\is_array($decoded['counts'] ?? null) || !\is_int($decoded['remaining_links'] ?? null)) {
            throw new ValueError('A report holds its counts and its links left.');
        }

        $counts = [];

        foreach ($decoded['counts'] as $action => $count) {
            $counts[Action::from((string) $action)->value] = $this->integer($count);
        }

        return [$counts, $decoded['remaining_links']];
    }

    private function string(mixed $value): string
    {
        return \is_string($value) ? $value : throw new ValueError('A text column holds text.');
    }

    /**
     * PDO gives an integer as a string on some platforms.
     */
    private function integer(mixed $value): int
    {
        if (\is_int($value)) {
            return $value;
        }

        if (\is_string($value) && 1 === preg_match('/^\d{1,10}$/D', $value)) {
            return (int) $value;
        }

        throw new ValueError('A count is a whole number.');
    }

    private function instant(mixed $value): ?DateTimeImmutable
    {
        $instant = $this->connection->convertToPHPValue($value, Types::DATETIME_UTC_IMMUTABLE);

        return $instant instanceof DateTimeImmutable ? $instant : null;
    }
}
