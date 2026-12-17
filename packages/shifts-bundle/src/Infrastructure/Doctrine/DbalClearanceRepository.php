<?php

declare(strict_types=1);

namespace Phil\ShiftsBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\Shifts\Clearance\Attestation;
use Phil\Shifts\Clearance\BackgroundCheck;
use Phil\Shifts\Clearance\CheckResult;
use Phil\Shifts\Clearance\Requirements;
use Phil\Shifts\Exception\InvalidDocument;
use Phil\ShiftsBundle\Domain\Repository\ClearanceRepository;

/**
 * The attestations and the background checks through Doctrine DBAL, each replaced in one transaction.
 */
final readonly class DbalClearanceRepository implements ClearanceRepository
{
    private const int MAX = 500;

    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function saveAttestation(Attestation $attestation): void
    {
        $this->connection->transactional(function () use ($attestation): void {
            $this->connection->delete(ShiftsTables::ATTESTATIONS, ['volunteer' => $attestation->volunteer, 'kind' => $attestation->kind]);
            $this->connection->insert(ShiftsTables::ATTESTATIONS, [
                'volunteer' => $attestation->volunteer,
                'kind' => $attestation->kind,
                'issued_at' => $attestation->issuedAt,
                'expires_at' => $attestation->expiresAt,
            ], ['issued_at' => Types::DATETIME_UTC_IMMUTABLE, 'expires_at' => Types::DATETIME_UTC_IMMUTABLE]);
        });
    }

    #[Override]
    public function removeAttestation(string $volunteer, string $kind): bool
    {
        return 1 === $this->connection->delete(ShiftsTables::ATTESTATIONS, ['volunteer' => $volunteer, 'kind' => $kind]);
    }

    #[Override]
    public function attestationsOf(string $volunteer): array
    {
        return $this->attestations(
            'SELECT volunteer, kind, issued_at, expires_at FROM '.ShiftsTables::ATTESTATIONS.' WHERE volunteer = ? ORDER BY kind LIMIT '.self::MAX,
            [$volunteer],
            [Types::STRING],
        );
    }

    #[Override]
    public function saveCheck(BackgroundCheck $check): void
    {
        $this->connection->transactional(function () use ($check): void {
            $this->connection->delete(ShiftsTables::CHECKS, ['volunteer' => $check->volunteer]);
            $this->connection->insert(ShiftsTables::CHECKS, [
                'volunteer' => $check->volunteer,
                'checked_at' => $check->checkedAt,
                'result' => $check->result->value,
            ], ['checked_at' => Types::DATETIME_UTC_IMMUTABLE]);
        });
    }

    #[Override]
    public function checkOf(string $volunteer): ?BackgroundCheck
    {
        $checks = $this->checks('SELECT volunteer, checked_at, result FROM '.ShiftsTables::CHECKS.' WHERE volunteer = ?', [$volunteer], [Types::STRING]);

        return $checks[0] ?? null;
    }

    #[Override]
    public function attestationsToNotice(DateTimeImmutable $after, DateTimeImmutable $by, int $limit): array
    {
        return $this->attestations(
            'SELECT volunteer, kind, issued_at, expires_at FROM '.ShiftsTables::ATTESTATIONS.' WHERE noticed_at IS NULL AND expires_at > ? AND expires_at <= ? ORDER BY expires_at, volunteer, kind LIMIT '.$limit,
            [$after, $by],
            [Types::DATETIME_UTC_IMMUTABLE, Types::DATETIME_UTC_IMMUTABLE],
        );
    }

    #[Override]
    public function checksToNotice(DateTimeImmutable $after, DateTimeImmutable $by, int $limit): array
    {
        return $this->checks(
            'SELECT volunteer, checked_at, result FROM '.ShiftsTables::CHECKS.' WHERE noticed_at IS NULL AND result = ? AND checked_at > ? AND checked_at <= ? ORDER BY checked_at, volunteer LIMIT '.$limit,
            [CheckResult::Cleared->value, $after, $by],
            [Types::STRING, Types::DATETIME_UTC_IMMUTABLE, Types::DATETIME_UTC_IMMUTABLE],
        );
    }

    #[Override]
    public function markNoticed(string $volunteer, string $kind, DateTimeImmutable $at): void
    {
        if (Requirements::BACKGROUND_CHECK === $kind) {
            $this->connection->update(ShiftsTables::CHECKS, ['noticed_at' => $at], ['volunteer' => $volunteer], ['noticed_at' => Types::DATETIME_UTC_IMMUTABLE]);

            return;
        }

        $this->connection->update(ShiftsTables::ATTESTATIONS, ['noticed_at' => $at], ['volunteer' => $volunteer, 'kind' => $kind], ['noticed_at' => Types::DATETIME_UTC_IMMUTABLE]);
    }

    #[Override]
    public function purge(DateTimeImmutable $now, DateTimeImmutable $checksMadeBy): int
    {
        $attestations = $this->connection->executeStatement('DELETE FROM '.ShiftsTables::ATTESTATIONS.' WHERE expires_at <= ?', [$now], [Types::DATETIME_UTC_IMMUTABLE]);
        $checks = $this->connection->executeStatement('DELETE FROM '.ShiftsTables::CHECKS.' WHERE checked_at <= ?', [$checksMadeBy], [Types::DATETIME_UTC_IMMUTABLE]);

        return (int) $attestations + (int) $checks;
    }

    #[Override]
    public function eraseVolunteer(string $volunteer): void
    {
        $this->connection->delete(ShiftsTables::ATTESTATIONS, ['volunteer' => $volunteer]);
        $this->connection->delete(ShiftsTables::CHECKS, ['volunteer' => $volunteer]);
    }

    /**
     * @param list<mixed>  $parameters
     * @param list<string> $types
     *
     * @return list<Attestation>
     */
    private function attestations(string $sql, array $parameters, array $types): array
    {
        return array_map(fn (array $row): Attestation => new Attestation(
            Json::string($row['volunteer']),
            Json::string($row['kind']),
            Json::requiredInstant($this->connection, $row['issued_at']),
            Json::requiredInstant($this->connection, $row['expires_at']),
        ), $this->connection->fetchAllAssociative($sql, $parameters, $types));
    }

    /**
     * @param list<mixed>  $parameters
     * @param list<string> $types
     *
     * @return list<BackgroundCheck>
     *
     * @throws InvalidDocument when a stored result is not one
     */
    private function checks(string $sql, array $parameters, array $types): array
    {
        return array_map(fn (array $row): BackgroundCheck => new BackgroundCheck(
            Json::string($row['volunteer']),
            Json::requiredInstant($this->connection, $row['checked_at']),
            CheckResult::tryFrom(Json::string($row['result'])) ?? throw InvalidDocument::because('A stored column holds the result of a check.'),
        ), $this->connection->fetchAllAssociative($sql, $parameters, $types));
    }
}
