<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Override;
use Phil\ShareLinks\Contract\MarksShareLinks;
use Phil\ShareLinks\Contract\RenewsPasswordHash;
use Phil\ShareLinks\Contract\ShareLinkStore;
use Phil\ShareLinks\Exception\InvalidShareLink;
use Phil\ShareLinks\SharedResource;
use Phil\ShareLinks\ShareLink;
use SensitiveParameter;

/**
 * The links in the links table of ShareLinkTables, through Doctrine DBAL. Saving a link replaces its row by a delete
 * and an insert in one transaction, so that it works the same whether the link is new or not. An alert and a revocation
 * each update their own columns, so that neither undoes the other.
 */
final readonly class DbalShareLinkStore implements ShareLinkStore, MarksShareLinks, RenewsPasswordHash
{
    private const string DATE = 'Y-m-d\TH:i:s.u\Z';

    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function get(string $id): ?ShareLink
    {
        return $this->one('SELECT * FROM '.ShareLinkTables::LINKS.' WHERE id = ?', $id);
    }

    #[Override]
    public function findByTokenHash(string $tokenHash): ?ShareLink
    {
        return $this->one('SELECT * FROM '.ShareLinkTables::LINKS.' WHERE token_hash = ?', $tokenHash);
    }

    #[Override]
    public function save(ShareLink $link): void
    {
        $this->connection->transactional(function (Connection $connection) use ($link): void {
            $connection->delete(ShareLinkTables::LINKS, ['id' => $link->id]);
            $connection->insert(ShareLinkTables::LINKS, [
                'id' => $link->id,
                'label' => $link->label,
                'resource_type' => $link->resource->type,
                'resource_id' => $link->resource->id,
                'includes_descendants' => $link->includesDescendants,
                'token_hash' => $link->tokenHash,
                'created_by' => $link->createdBy,
                'created_at' => $this->date($link->createdAt),
                'expires_at' => $this->date($link->expiresAt),
                'password_hash' => $link->passwordHash,
                'alert_threshold' => $link->alertThreshold,
                'alerted_at' => $this->date($link->alertedAt),
                'revoked_at' => $this->date($link->revokedAt),
                'revoked_by' => $link->revokedBy,
            ], ['includes_descendants' => 'boolean']);
        });
    }

    #[Override]
    public function renewPasswordHash(string $id, #[SensitiveParameter] string $current, #[SensitiveParameter] string $renewed): bool
    {
        return 1 === $this->connection->update(ShareLinkTables::LINKS, ['password_hash' => $renewed], ['id' => $id, 'password_hash' => $current]);
    }

    #[Override]
    public function markAlerted(string $id, DateTimeImmutable $at): bool
    {
        return 1 === $this->connection->executeStatement(
            'UPDATE '.ShareLinkTables::LINKS.' SET alerted_at = ? WHERE id = ? AND alerted_at IS NULL AND revoked_at IS NULL',
            [$this->date($at), $id],
        );
    }

    #[Override]
    public function markRevoked(string $id, string $by, DateTimeImmutable $at): bool
    {
        return 1 === $this->connection->executeStatement(
            'UPDATE '.ShareLinkTables::LINKS.' SET revoked_at = ?, revoked_by = ? WHERE id = ? AND revoked_at IS NULL',
            [$this->date($at), $by, $id],
        );
    }

    #[Override]
    public function forResource(SharedResource $resource): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT * FROM '.ShareLinkTables::LINKS.' WHERE resource_type = ? AND resource_id = ? ORDER BY created_at, id',
            [$resource->type, $resource->id],
        );

        return array_map($this->link(...), $rows);
    }

    private function one(string $sql, string $parameter): ?ShareLink
    {
        $row = $this->connection->fetchAssociative($sql, [$parameter]);

        return false === $row ? null : $this->link($row);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function link(array $row): ShareLink
    {
        $threshold = $row['alert_threshold'] ?? null;

        return new ShareLink(
            $this->text($row, 'id'),
            $this->text($row, 'label'),
            new SharedResource($this->text($row, 'resource_type'), $this->text($row, 'resource_id')),
            (bool) $row['includes_descendants'],
            $this->text($row, 'token_hash'),
            $this->text($row, 'created_by'),
            $this->moment($this->text($row, 'created_at')),
            $this->optionalMoment($row, 'expires_at'),
            $this->optionalText($row, 'password_hash'),
            is_numeric($threshold) ? (int) $threshold : null,
            $this->optionalMoment($row, 'alerted_at'),
            $this->optionalMoment($row, 'revoked_at'),
            $this->optionalText($row, 'revoked_by'),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function text(array $row, string $column): string
    {
        return $this->optionalText($row, $column) ?? throw InvalidShareLink::because(\sprintf('the column %s of a link is not text', $column));
    }

    /**
     * @param array<string, mixed> $row
     */
    private function optionalText(array $row, string $column): ?string
    {
        $value = $row[$column] ?? null;

        return \is_string($value) ? $value : null;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function optionalMoment(array $row, string $column): ?DateTimeImmutable
    {
        $value = $this->optionalText($row, $column);

        return null === $value ? null : $this->moment($value);
    }

    private function moment(string $value): DateTimeImmutable
    {
        $moment = DateTimeImmutable::createFromFormat(self::DATE, $value, new DateTimeZone('UTC'));

        return false === $moment ? throw InvalidShareLink::because(\sprintf('"%s" is not a date of a link', $value)) : $moment;
    }

    private function date(?DateTimeImmutable $date): ?string
    {
        return $date?->setTimezone(new DateTimeZone('UTC'))->format(self::DATE);
    }
}
