<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads\Doctrine;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Override;
use Phil\DigitalDownloads\Claim;
use Phil\DigitalDownloads\Contract\ClaimStore;
use Phil\DigitalDownloads\Exception\InvalidDownload;

/**
 * Requests for free products in the claims table of DownloadTables, through Doctrine DBAL. A request replaces the
 * previous one by a delete and an insert in one transaction; a confirmation takes its request by a `DELETE` whose
 * count of rows says which of two confirmations got it, whatever the isolation level.
 */
final readonly class DbalClaimStore implements ClaimStore
{
    private const string DATE = 'Y-m-d\TH:i:s.u\Z';

    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function save(Claim $claim): void
    {
        $this->connection->transactional(function (Connection $connection) use ($claim): void {
            $connection->delete(DownloadTables::CLAIMS, ['email' => $claim->email, 'product' => $claim->product]);
            $connection->insert(DownloadTables::CLAIMS, [
                'email' => $claim->email,
                'product' => $claim->product,
                'secret_hash' => $claim->hash,
                'requested_at' => $this->date($claim->requestedAt),
            ]);
        });
    }

    #[Override]
    public function pending(string $email, string $product): ?Claim
    {
        return $this->one('SELECT * FROM '.DownloadTables::CLAIMS.' WHERE email = ? AND product = ?', [$email, $product]);
    }

    #[Override]
    public function find(string $hash): ?Claim
    {
        return $this->one('SELECT * FROM '.DownloadTables::CLAIMS.' WHERE secret_hash = ?', [$hash]);
    }

    #[Override]
    public function take(string $hash): ?Claim
    {
        $claim = $this->find($hash);

        if (!$claim instanceof Claim || 1 !== $this->connection->delete(DownloadTables::CLAIMS, ['secret_hash' => $hash])) {
            return null;
        }

        return $claim;
    }

    #[Override]
    public function purge(DateTimeImmutable $before): int
    {
        return (int) $this->connection->executeStatement('DELETE FROM '.DownloadTables::CLAIMS.' WHERE requested_at < ?', [$this->date($before)]);
    }

    /**
     * @param list<string> $parameters
     */
    private function one(string $sql, array $parameters): ?Claim
    {
        $row = $this->connection->fetchAssociative($sql, $parameters);

        if (false === $row) {
            return null;
        }

        $requested = DateTimeImmutable::createFromFormat(self::DATE, $this->text($row, 'requested_at'), new DateTimeZone('UTC'));

        if (false === $requested) {
            throw InvalidDownload::because(\sprintf('"%s" is not a date of a request.', $this->text($row, 'requested_at')));
        }

        return new Claim($this->text($row, 'email'), $this->text($row, 'product'), $this->text($row, 'secret_hash'), $requested);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function text(array $row, string $column): string
    {
        $value = $row[$column] ?? null;

        return \is_string($value) ? $value : throw InvalidDownload::because(\sprintf('The column %s of a request is not text.', $column));
    }

    private function date(DateTimeImmutable $date): string
    {
        return $date->setTimezone(new DateTimeZone('UTC'))->format(self::DATE);
    }
}
