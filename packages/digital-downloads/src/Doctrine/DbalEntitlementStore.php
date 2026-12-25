<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads\Doctrine;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Override;
use Phil\DigitalDownloads\Contract\EntitlementStore;
use Phil\DigitalDownloads\Entitlement;
use Phil\DigitalDownloads\Exception\InvalidDownload;

/**
 * Rights and pages in the tables of DownloadTables, through Doctrine DBAL. A right is added by one `INSERT` that the
 * unique key on order and product refuses the second time, whatever the isolation level; a page is replaced by a
 * delete and an insert in one transaction.
 */
final readonly class DbalEntitlementStore implements EntitlementStore
{
    private const string DATE = 'Y-m-d\TH:i:s.u\Z';

    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function add(Entitlement $entitlement): Entitlement
    {
        try {
            $this->connection->insert(DownloadTables::ENTITLEMENTS, [
                'id' => $entitlement->id,
                'email' => $entitlement->email,
                'order_ref' => $entitlement->order,
                'product' => $entitlement->product,
                'files' => json_encode($entitlement->files, \JSON_THROW_ON_ERROR),
                'buyer' => $entitlement->buyer,
                'granted_at' => $this->date($entitlement->grantedAt),
                'revoked_at' => $entitlement->revokedAt instanceof DateTimeImmutable ? $this->date($entitlement->revokedAt) : null,
            ]);
        } catch (UniqueConstraintViolationException) {
            return $this->one('SELECT * FROM '.DownloadTables::ENTITLEMENTS.' WHERE order_ref = ? AND product = ?', [$entitlement->order, $entitlement->product])
                ?? throw InvalidDownload::because(\sprintf('A right has the identifier %s already.', $entitlement->id));
        }

        return $entitlement;
    }

    #[Override]
    public function find(string $id): ?Entitlement
    {
        return $this->one('SELECT * FROM '.DownloadTables::ENTITLEMENTS.' WHERE id = ?', [$id]);
    }

    #[Override]
    public function forEmail(string $email): array
    {
        return $this->all('SELECT * FROM '.DownloadTables::ENTITLEMENTS.' WHERE email = ? ORDER BY granted_at DESC, id', [$email]);
    }

    #[Override]
    public function forOrder(string $order): array
    {
        return $this->all('SELECT * FROM '.DownloadTables::ENTITLEMENTS.' WHERE order_ref = ? ORDER BY granted_at, id', [$order]);
    }

    #[Override]
    public function owners(string $product): array
    {
        /** @var list<string> */
        return $this->connection->fetchFirstColumn('SELECT DISTINCT email FROM '.DownloadTables::ENTITLEMENTS.' WHERE product = ? AND revoked_at IS NULL ORDER BY email', [$product]);
    }

    #[Override]
    public function revoke(string $id, DateTimeImmutable $at): void
    {
        $this->connection->executeStatement('UPDATE '.DownloadTables::ENTITLEMENTS.' SET revoked_at = ? WHERE id = ? AND revoked_at IS NULL', [$this->date($at), $id]);
    }

    #[Override]
    public function restore(string $id): void
    {
        $this->connection->executeStatement('UPDATE '.DownloadTables::ENTITLEMENTS.' SET revoked_at = NULL WHERE id = ?', [$id]);
    }

    #[Override]
    public function savePage(string $email, string $hash, DateTimeImmutable $at): void
    {
        $this->connection->transactional(function (Connection $connection) use ($email, $hash, $at): void {
            $connection->delete(DownloadTables::PAGES, ['email' => $email]);
            $connection->insert(DownloadTables::PAGES, ['email' => $email, 'secret_hash' => $hash, 'issued_at' => $this->date($at)]);
        });
    }

    #[Override]
    public function pageOwner(string $hash): ?string
    {
        $email = $this->connection->fetchOne('SELECT email FROM '.DownloadTables::PAGES.' WHERE secret_hash = ?', [$hash]);

        return \is_string($email) ? $email : null;
    }

    /**
     * @param list<string> $parameters
     */
    private function one(string $sql, array $parameters): ?Entitlement
    {
        $row = $this->connection->fetchAssociative($sql, $parameters);

        return false === $row ? null : $this->entitlement($row);
    }

    /**
     * @param list<string> $parameters
     *
     * @return list<Entitlement>
     */
    private function all(string $sql, array $parameters): array
    {
        return array_map($this->entitlement(...), $this->connection->fetchAllAssociative($sql, $parameters));
    }

    /**
     * @param array<string, mixed> $row
     */
    private function entitlement(array $row): Entitlement
    {
        /** @var list<string> $files */
        $files = json_decode($this->text($row, 'files'), true, 2, \JSON_THROW_ON_ERROR);
        $buyer = $row['buyer'] ?? null;
        $revoked = $row['revoked_at'] ?? null;

        return new Entitlement(
            $this->text($row, 'id'),
            $this->text($row, 'email'),
            $this->text($row, 'order_ref'),
            $this->text($row, 'product'),
            $files,
            \is_string($buyer) ? $buyer : null,
            $this->read($this->text($row, 'granted_at')),
            \is_string($revoked) ? $this->read($revoked) : null,
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function text(array $row, string $column): string
    {
        $value = $row[$column] ?? null;

        return \is_string($value) ? $value : throw InvalidDownload::because(\sprintf('The column %s of a right is not text.', $column));
    }

    private function date(DateTimeImmutable $date): string
    {
        return $date->setTimezone(new DateTimeZone('UTC'))->format(self::DATE);
    }

    private function read(string $date): DateTimeImmutable
    {
        $read = DateTimeImmutable::createFromFormat(self::DATE, $date, new DateTimeZone('UTC'));

        return false === $read ? throw InvalidDownload::because(\sprintf('"%s" is not a date of a right.', $date)) : $read;
    }
}
