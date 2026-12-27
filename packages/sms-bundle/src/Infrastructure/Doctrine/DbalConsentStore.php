<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\DBAL\Types\ConversionException;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\SmsBundle\Domain\ConsentRecord;
use Phil\SmsBundle\Domain\ConsentSource;
use Phil\SmsBundle\Domain\ConsentStatus;
use Phil\SmsBundle\Domain\Contract\ConsentStoreInterface;
use Phil\SmsBundle\Domain\Exception\InvalidSms;
use Phil\SmsBundle\Domain\Exception\UnreadableConsentRecord;

/**
 * The records in the table `phil_sms_consent`, through DBAL: one insert each, never an update nor a delete. The instant
 * is kept in UTC to the second. A row that no longer reads throws `UnreadableConsentRecord` rather than being skipped.
 */
final readonly class DbalConsentStore implements ConsentStoreInterface
{
    private const string UNREADABLE = 'A row of '.ConsentTable::NAME.' does not read as a change of consent.';

    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function add(ConsentRecord $record): void
    {
        $this->connection->insert(ConsentTable::NAME, [
            'phone' => $record->phone,
            'status' => $record->status->value,
            'recorded_at' => $record->at,
            'source' => $record->source->value,
            'evidence' => $record->evidence,
            'message_digest' => $record->messageDigest,
            'message_at' => $record->messageAt,
        ], ['recorded_at' => Types::DATETIME_UTC_IMMUTABLE, 'message_at' => Types::DATETIME_UTC_IMMUTABLE]);
    }

    #[Override]
    public function latest(string $phone): ?ConsentRecord
    {
        $row = $this->ofNumber($phone)->orderBy('id', 'DESC')->setMaxResults(1)->executeQuery()->fetchAssociative();

        return false === $row ? null : $this->hydrate($phone, $row);
    }

    #[Override]
    public function holds(string $phone, string $messageDigest): bool
    {
        return false !== $this->connection->fetchOne(\sprintf('SELECT 1 FROM %s WHERE phone = ? AND message_digest = ?', ConsentTable::NAME), [$phone, $messageDigest]);
    }

    #[Override]
    public function history(string $phone): array
    {
        return array_map(fn (array $row): ConsentRecord => $this->hydrate($phone, $row), $this->ofNumber($phone)->orderBy('id')->executeQuery()->fetchAllAssociative());
    }

    private function ofNumber(string $phone): QueryBuilder
    {
        return $this->connection->createQueryBuilder()
            ->select('status', 'recorded_at', 'source', 'evidence', 'message_digest', 'message_at')
            ->from(ConsentTable::NAME)
            ->where('phone = :phone')
            ->setParameter('phone', $phone);
    }

    /**
     * @param string               $phone the number the row was selected by
     * @param array<string, mixed> $row
     */
    private function hydrate(string $phone, array $row): ConsentRecord
    {
        $status = ConsentStatus::tryFrom(\is_string($row['status'] ?? null) ? $row['status'] : '');
        $source = ConsentSource::tryFrom(\is_string($row['source'] ?? null) ? $row['source'] : '');
        $evidence = $row['evidence'] ?? null;
        $digest = $row['message_digest'] ?? null;

        $at = $this->instant($row['recorded_at'] ?? null);

        if (!$status instanceof ConsentStatus || !$source instanceof ConsentSource || !\is_string($evidence) || !$at instanceof DateTimeImmutable || (null !== $digest && !\is_string($digest))) {
            throw UnreadableConsentRecord::because(self::UNREADABLE);
        }

        try {
            return new ConsentRecord($phone, $status, $at, $source, $evidence, $digest, $this->instant($row['message_at'] ?? null));
        } catch (InvalidSms $invalidSms) {
            throw UnreadableConsentRecord::because(self::UNREADABLE, $invalidSms);
        }
    }

    private function instant(mixed $value): ?DateTimeImmutable
    {
        try {
            $instant = $this->connection->convertToPHPValue($value, Types::DATETIME_UTC_IMMUTABLE);
        } catch (ConversionException) {
            throw UnreadableConsentRecord::because(self::UNREADABLE);
        }

        return $instant instanceof DateTimeImmutable ? $instant : null;
    }
}
