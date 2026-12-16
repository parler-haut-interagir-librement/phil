<?php

declare(strict_types=1);

namespace Phil\Invitations\Dbal;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ColumnEditor;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\AccessLinks\TokenHasher;
use Phil\Invitations\Acceptance;
use Phil\Invitations\AcceptOutcome;
use Phil\Invitations\Contract\InvitationStoreInterface;
use Phil\Invitations\Exception\InvalidInvitation;
use Phil\Invitations\Grant;
use Phil\Invitations\Identifier;
use Phil\Invitations\Invitation;
use Phil\Invitations\InvitationKind;
use Throwable;
use UnexpectedValueException;

/**
 * The invitations and their acceptances in two tables of a Doctrine DBAL connection, on PostgreSQL, MySQL, MariaDB or
 * SQLite; moments kept as Unix timestamps.
 *
 * Each change is one conditional `UPDATE`: a use is counted only where the invitation still has the link it was found
 * by, is neither revoked nor declined, has not expired and has a use left, so that of two people taking the last place
 * one wins and a link sent again in between decides nothing; the acceptance row, unique per invitation and member, is
 * written in the same transaction. Identifier columns compare byte by byte: on MySQL and MariaDB they take
 * `utf8mb4_bin`.
 */
final readonly class DbalInvitationStore implements InvitationStoreInterface
{
    public const string INVITATION_TABLE = 'phil_invitation';

    public const string ACCEPTANCE_TABLE = 'phil_invitation_acceptance';

    private const string COLUMNS = 'id, kind, scope, inviter, grant_data, created_at, expires_at, address_hash, max_uses, allowed_domains, uses, resends, revoked_at, declined_at';

    /** @var non-empty-string */
    private string $invitationTable;

    /** @var non-empty-string */
    private string $acceptanceTable;

    public function __construct(
        private Connection $connection,
        string $invitationTable = self::INVITATION_TABLE,
        string $acceptanceTable = self::ACCEPTANCE_TABLE,
    ) {
        $this->invitationTable = $this->tableName($invitationTable);
        $this->acceptanceTable = $this->tableName($acceptanceTable);
    }

    /**
     * Adds both tables to a schema that lacks them: the one a migration builds, or the one the ORM generates, from a
     * listener of its `postGenerateSchema` event.
     */
    public function configureSchema(Schema $schema): Schema
    {
        $editor = $schema->edit();

        if (!$schema->hasTable($this->invitationTable)) {
            $editor->addTable($this->invitationTableDefinition());
        }

        if (!$schema->hasTable($this->acceptanceTable)) {
            $editor->addTable($this->acceptanceTableDefinition());
        }

        return $editor->create();
    }

    #[Override]
    public function add(Invitation $invitation, string $linkHash): void
    {
        $this->connection->insert($this->invitationTable, [
            'id' => $invitation->id,
            'kind' => $invitation->kind->value,
            'scope' => $invitation->scope,
            'inviter' => $invitation->inviter,
            'grant_data' => $invitation->grant->toJson(),
            'created_at' => $invitation->createdAt->getTimestamp(),
            'expires_at' => $invitation->expiresAt->getTimestamp(),
            'address_hash' => $invitation->addressHash,
            'max_uses' => $invitation->maxUses,
            'allowed_domains' => [] === $invitation->allowedDomains ? null : implode(' ', $invitation->allowedDomains),
            'uses' => $invitation->uses,
            'resends' => $invitation->resends,
            'revoked_at' => $invitation->revokedAt?->getTimestamp(),
            'declined_at' => $invitation->declinedAt?->getTimestamp(),
            'link_hash' => $linkHash,
        ], [
            'created_at' => ParameterType::INTEGER,
            'expires_at' => ParameterType::INTEGER,
            'address_hash' => null === $invitation->addressHash ? ParameterType::NULL : ParameterType::STRING,
            'max_uses' => ParameterType::INTEGER,
            'allowed_domains' => [] === $invitation->allowedDomains ? ParameterType::NULL : ParameterType::STRING,
            'uses' => ParameterType::INTEGER,
            'resends' => ParameterType::INTEGER,
            'revoked_at' => $invitation->revokedAt instanceof DateTimeImmutable ? ParameterType::INTEGER : ParameterType::NULL,
            'declined_at' => $invitation->declinedAt instanceof DateTimeImmutable ? ParameterType::INTEGER : ParameterType::NULL,
        ]);
    }

    #[Override]
    public function get(string $invitationId): ?Invitation
    {
        $row = $this->connection->fetchAssociative(
            \sprintf('SELECT %s FROM %s WHERE id = ?', self::COLUMNS, $this->invitationTable),
            [$invitationId],
        );

        return false === $row ? null : $this->invitation($row);
    }

    #[Override]
    public function findByLink(array $linkHashes): ?Invitation
    {
        $row = $this->connection->fetchAssociative(
            \sprintf('SELECT %s FROM %s WHERE link_hash IN (?)', self::COLUMNS, $this->invitationTable),
            [$linkHashes],
            [ArrayParameterType::STRING],
        );

        return false === $row ? null : $this->invitation($row);
    }

    #[Override]
    public function findByAddress(string $scope, array $addressHashes, int $limit): array
    {
        return array_map($this->invitation(...), $this->connection->fetchAllAssociative(
            \sprintf('SELECT %s FROM %s WHERE scope = ? AND address_hash IN (?) ORDER BY created_at DESC, id DESC LIMIT %d', self::COLUMNS, $this->invitationTable, $limit),
            [$scope, $addressHashes],
            [ParameterType::STRING, ArrayParameterType::STRING],
        ));
    }

    #[Override]
    public function accept(string $invitationId, array $linkHashes, string $member, DateTimeImmutable $now): AcceptOutcome
    {
        $at = $now->getTimestamp();
        $this->connection->beginTransaction();

        try {
            if ($this->acceptanceOf($invitationId, $member) instanceof Acceptance) {
                $current = $this->holdsLink($invitationId, $linkHashes);
                $this->connection->commit();

                return $current ? AcceptOutcome::AlreadyAccepted : AcceptOutcome::Unavailable;
            }

            if (1 > $this->connection->executeStatement(
                \sprintf('UPDATE %s SET uses = uses + 1 WHERE id = ? AND link_hash IN (?) AND revoked_at IS NULL AND declined_at IS NULL AND expires_at > ? AND uses < max_uses', $this->invitationTable),
                [$invitationId, $linkHashes, $at],
                [ParameterType::STRING, ArrayParameterType::STRING, ParameterType::INTEGER],
            )) {
                $this->connection->rollBack();

                return AcceptOutcome::Unavailable;
            }

            $this->connection->insert(
                $this->acceptanceTable,
                ['invitation_id' => $invitationId, 'member_id' => $member, 'accepted_at' => $at],
                ['accepted_at' => ParameterType::INTEGER],
            );
            $this->connection->commit();

            return AcceptOutcome::Accepted;
        } catch (UniqueConstraintViolationException) {
            // The same member, accepting at the same instant in another request, recorded first.
            $this->connection->rollBack();

            return AcceptOutcome::AlreadyAccepted;
        } catch (Throwable $throwable) {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }

            throw $throwable;
        }
    }

    #[Override]
    public function acceptanceOf(string $invitationId, string $member): ?Acceptance
    {
        $row = $this->connection->fetchAssociative(
            \sprintf('SELECT invitation_id, member_id, accepted_at FROM %s WHERE invitation_id = ? AND member_id = ?', $this->acceptanceTable),
            [$invitationId, $member],
        );

        return false === $row ? null : $this->acceptance($row);
    }

    #[Override]
    public function decline(string $invitationId, array $linkHashes, DateTimeImmutable $now): bool
    {
        $at = $now->getTimestamp();

        return 0 < $this->connection->executeStatement(
            \sprintf('UPDATE %s SET declined_at = ? WHERE id = ? AND link_hash IN (?) AND kind = ? AND uses = 0 AND revoked_at IS NULL AND declined_at IS NULL AND expires_at > ?', $this->invitationTable),
            [$at, $invitationId, $linkHashes, InvitationKind::Personal->value, $at],
            [ParameterType::INTEGER, ParameterType::STRING, ArrayParameterType::STRING, ParameterType::STRING, ParameterType::INTEGER],
        );
    }

    #[Override]
    public function revoke(string $invitationId, DateTimeImmutable $now): bool
    {
        return 0 < $this->connection->executeStatement(
            \sprintf('UPDATE %s SET revoked_at = ? WHERE id = ? AND revoked_at IS NULL', $this->invitationTable),
            [$now->getTimestamp(), $invitationId],
            [ParameterType::INTEGER, ParameterType::STRING],
        );
    }

    #[Override]
    public function replaceLink(string $invitationId, string $linkHash, DateTimeImmutable $expiresAt, int $maxResends): bool
    {
        return 0 < $this->connection->executeStatement(
            \sprintf('UPDATE %s SET link_hash = ?, expires_at = ?, resends = resends + 1 WHERE id = ? AND uses < max_uses AND revoked_at IS NULL AND declined_at IS NULL AND resends < ?', $this->invitationTable),
            [$linkHash, $expiresAt->getTimestamp(), $invitationId, $maxResends],
            [ParameterType::STRING, ParameterType::INTEGER, ParameterType::STRING, ParameterType::INTEGER],
        );
    }

    #[Override]
    public function countPending(string $inviter, DateTimeImmutable $now): int
    {
        return $this->integer($this->connection->fetchOne(
            \sprintf('SELECT COUNT(*) FROM %s WHERE inviter = ? AND uses < max_uses AND revoked_at IS NULL AND declined_at IS NULL AND expires_at > ?', $this->invitationTable),
            [$inviter, $now->getTimestamp()],
            [ParameterType::STRING, ParameterType::INTEGER],
        ));
    }

    #[Override]
    public function countCreatedSince(string $inviter, DateTimeImmutable $since): int
    {
        return $this->integer($this->connection->fetchOne(
            \sprintf('SELECT COUNT(*) FROM %s WHERE inviter = ? AND created_at > ?', $this->invitationTable),
            [$inviter, $since->getTimestamp()],
            [ParameterType::STRING, ParameterType::INTEGER],
        ));
    }

    #[Override]
    public function sentBy(string $inviter, int $limit): array
    {
        return array_map($this->invitation(...), $this->connection->fetchAllAssociative(
            \sprintf('SELECT %s FROM %s WHERE inviter = ? ORDER BY created_at DESC, id DESC LIMIT %d', self::COLUMNS, $this->invitationTable, $limit),
            [$inviter],
        ));
    }

    #[Override]
    public function acceptances(string $invitationId, int $limit): array
    {
        return array_map($this->acceptance(...), $this->connection->fetchAllAssociative(
            \sprintf('SELECT invitation_id, member_id, accepted_at FROM %s WHERE invitation_id = ? ORDER BY accepted_at, member_id LIMIT %d', $this->acceptanceTable, $limit),
            [$invitationId],
        ));
    }

    #[Override]
    public function purge(DateTimeImmutable $before): int
    {
        $at = $before->getTimestamp();
        $ended = \sprintf('SELECT id FROM %s WHERE expires_at < ? OR revoked_at < ? OR declined_at < ?', $this->invitationTable);
        $types = [ParameterType::INTEGER, ParameterType::INTEGER, ParameterType::INTEGER];

        return $this->connection->transactional(function (Connection $connection) use ($ended, $at, $types): int {
            $connection->executeStatement(
                \sprintf('DELETE FROM %s WHERE invitation_id IN (%s)', $this->acceptanceTable, $ended),
                [$at, $at, $at],
                $types,
            );

            return (int) $connection->executeStatement(
                \sprintf('DELETE FROM %s WHERE expires_at < ? OR revoked_at < ? OR declined_at < ?', $this->invitationTable),
                [$at, $at, $at],
                $types,
            );
        });
    }

    /**
     * Whether the invitation still has one of these link hashes: an already recorded acceptance is confirmed only
     * through the current link, read within the transaction of the acceptance.
     *
     * @param non-empty-list<string> $linkHashes
     */
    private function holdsLink(string $invitationId, array $linkHashes): bool
    {
        return false !== $this->connection->fetchOne(
            \sprintf('SELECT 1 FROM %s WHERE id = ? AND link_hash IN (?)', $this->invitationTable),
            [$invitationId, $linkHashes],
            [ParameterType::STRING, ArrayParameterType::STRING],
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function invitation(array $row): Invitation
    {
        $kind = InvitationKind::tryFrom($this->text($row['kind'])) ?? throw new UnexpectedValueException('A stored invitation has an unknown kind.');
        $domains = null === $row['allowed_domains'] ? [] : explode(' ', $this->text($row['allowed_domains']));

        return new Invitation(
            $this->text($row['id']),
            $kind,
            $this->text($row['scope']),
            $this->text($row['inviter']),
            Grant::fromJson($this->text($row['grant_data'])),
            $this->instant($row['created_at']),
            $this->instant($row['expires_at']),
            null === $row['address_hash'] ? null : $this->text($row['address_hash']),
            $this->integer($row['max_uses']),
            $domains,
            $this->integer($row['uses']),
            $this->integer($row['resends']),
            null === $row['revoked_at'] ? null : $this->instant($row['revoked_at']),
            null === $row['declined_at'] ? null : $this->instant($row['declined_at']),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function acceptance(array $row): Acceptance
    {
        return new Acceptance($this->text($row['invitation_id']), $this->text($row['member_id']), $this->instant($row['accepted_at']));
    }

    private function instant(mixed $value): DateTimeImmutable
    {
        return new DateTimeImmutable('@'.$this->integer($value));
    }

    private function integer(mixed $value): int
    {
        if (!is_numeric($value)) {
            throw new UnexpectedValueException('A column of the invitations is not a number.');
        }

        return (int) $value;
    }

    private function text(mixed $value): string
    {
        if (!\is_string($value)) {
            throw new UnexpectedValueException('A column of the invitations is not text.');
        }

        return $value;
    }

    /**
     * @return non-empty-string
     */
    private function tableName(string $name): string
    {
        if (1 !== preg_match('/^[a-z_][a-z0-9_]{0,62}$/D', $name, $matches)) {
            throw InvalidInvitation::because(\sprintf('"%s" is not a table name: up to 63 lowercase letters, digits or "_", not starting with a digit.', $name));
        }

        return $matches[0];
    }

    /**
     * A text column compared byte by byte on the connection's platform.
     *
     * @param non-empty-string $name
     */
    private function identifier(string $name, int $length): ColumnEditor
    {
        $column = Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length);

        if ($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            $column->setCharset('utf8mb4')->setCollation('utf8mb4_bin');
        }

        return $column;
    }

    /**
     * @param non-empty-string $name
     */
    private function bigint(string $name, bool $notNull = true): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::BIGINT)->setNotNull($notNull)->create();
    }

    /**
     * One row per invitation: its kind, scope and inviter, its grant, its moments, the hash of its address or its
     * domains, its uses and sends again, and the hash of its current link, unique.
     */
    private function invitationTableDefinition(): Table
    {
        return Table::editor()
            ->setUnquotedName($this->invitationTable)
            ->setColumns(
                $this->identifier('id', 32)->create(),
                $this->identifier('kind', 16)->create(),
                $this->identifier('scope', Identifier::MAX_SCOPE_LENGTH)->create(),
                $this->identifier('inviter', Identifier::MAX_MEMBER_LENGTH)->create(),
                Column::editor()->setUnquotedName('grant_data')->setTypeName(Types::TEXT)->create(),
                $this->bigint('created_at'),
                $this->bigint('expires_at'),
                $this->identifier('address_hash', TokenHasher::LENGTH)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('max_uses')->setTypeName(Types::INTEGER)->create(),
                Column::editor()->setUnquotedName('allowed_domains')->setTypeName(Types::TEXT)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('uses')->setTypeName(Types::INTEGER)->setDefaultValue(0)->create(),
                Column::editor()->setUnquotedName('resends')->setTypeName(Types::INTEGER)->setDefaultValue(0)->create(),
                $this->bigint('revoked_at', false),
                $this->bigint('declined_at', false),
                $this->identifier('link_hash', TokenHasher::LENGTH)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName($this->invitationTable.'_link')->setUnquotedColumnNames('link_hash')->setType(IndexType::UNIQUE)->create(),
                Index::editor()->setUnquotedName($this->invitationTable.'_address')->setUnquotedColumnNames('scope', 'address_hash')->create(),
                Index::editor()->setUnquotedName($this->invitationTable.'_inviter')->setUnquotedColumnNames('inviter', 'created_at')->create(),
                Index::editor()->setUnquotedName($this->invitationTable.'_expires')->setUnquotedColumnNames('expires_at')->create(),
            )
            ->create();
    }

    /**
     * One row per person who accepted: the invitation and the member, unique together, and the moment.
     */
    private function acceptanceTableDefinition(): Table
    {
        return Table::editor()
            ->setUnquotedName($this->acceptanceTable)
            ->setColumns(
                $this->identifier('invitation_id', 32)->create(),
                $this->identifier('member_id', Identifier::MAX_MEMBER_LENGTH)->create(),
                $this->bigint('accepted_at'),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('invitation_id', 'member_id')->create())
            ->create();
    }
}
