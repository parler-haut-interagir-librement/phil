<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Override;
use Phil\AbandonedCartBundle\Domain\Consent\ConsentRecord;
use Phil\AbandonedCartBundle\Domain\Consent\ConsentSource;
use Phil\AbandonedCartBundle\Domain\Contract\ConsentLedger;
use Phil\AbandonedCartBundle\Domain\EmailAddress;

/**
 * The ledger of consents in the table of AbandonedCartTables, through Doctrine DBAL: one row inserted per change,
 * ordered by its identifier, so that two changes in the same microsecond keep their order.
 */
final readonly class DbalConsentLedger implements ConsentLedger
{
    private const string GIVEN = 'given';

    private const string WITHDRAWN = 'withdrawn';

    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function add(ConsentRecord $record): void
    {
        $this->connection->insert(AbandonedCartTables::CONSENTS, [
            'address' => $record->address->value,
            'choice' => $record->given ? self::GIVEN : self::WITHDRAWN,
            'recorded_at' => Row::date($record->at),
            'source' => $record->source->value,
            'wording' => $record->wording,
        ]);
    }

    #[Override]
    public function forget(EmailAddress $address): void
    {
        $this->connection->delete(AbandonedCartTables::CONSENTS, ['address' => $address->value]);
    }

    #[Override]
    public function withdrawnBefore(DateTimeImmutable $before, int $limit): array
    {
        $table = AbandonedCartTables::CONSENTS;
        /** @var list<string> $addresses */
        $addresses = $this->connection->createQueryBuilder()
            ->select('address')
            ->from($table)
            ->where(\sprintf('id IN (SELECT MAX(id) FROM %s GROUP BY address)', $table), 'choice = :withdrawn', 'recorded_at < :before')
            ->orderBy('recorded_at')
            ->addOrderBy('id')
            ->setParameter('withdrawn', self::WITHDRAWN)
            ->setParameter('before', Row::date($before))
            ->setMaxResults($limit)
            ->fetchFirstColumn();

        return array_map(EmailAddress::fromString(...), $addresses);
    }

    #[Override]
    public function latest(EmailAddress $address): ?ConsentRecord
    {
        $row = $this->connection->fetchAssociative(
            'SELECT * FROM '.AbandonedCartTables::CONSENTS.' WHERE id = (SELECT MAX(id) FROM '.AbandonedCartTables::CONSENTS.' WHERE address = ?)',
            [$address->value],
        );

        return false === $row ? null : $this->record($row);
    }

    #[Override]
    public function history(EmailAddress $address): array
    {
        $rows = $this->connection->fetchAllAssociative('SELECT * FROM '.AbandonedCartTables::CONSENTS.' WHERE address = ? ORDER BY id', [$address->value]);

        return array_map($this->record(...), $rows);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function record(array $row): ConsentRecord
    {
        $read = new Row($row);

        return new ConsentRecord(
            EmailAddress::fromString($read->text('address')),
            self::GIVEN === $read->text('choice'),
            $read->dateOf('recorded_at'),
            ConsentSource::from($read->text('source')),
            $read->text('wording'),
        );
    }
}
