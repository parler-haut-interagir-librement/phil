<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\IdentityProviderBundle\Domain\Contract\GrantRepository;
use Phil\IdentityProviderBundle\Domain\Model\Oidc\AuthorizationCode;
use Phil\IdentityProviderBundle\Domain\Model\Oidc\IssuedToken;
use Phil\IdentityProviderBundle\Domain\Model\Oidc\RevokedFamily;
use Phil\IdentityProviderBundle\Domain\Model\Oidc\UsedAssertion;

/**
 * The codes in `phil_identity_code`, the tokens in `phil_identity_token` and the marks of revoked families in
 * `phil_identity_revoked_family`; each save is flushed, the purge is one statement by table. A code is used, and a
 * refresh token rotated, by one conditional `UPDATE`, whose count of rows tells the one request that won; a client
 * assertion and the mark of a revoked family are recorded by one `INSERT` on the connection, outside the unit of work,
 * the key of the row refusing the second. The removal of an account's codes and tokens is one statement by table. Every
 * instant is written and read in UTC.
 */
final readonly class DoctrineGrantRepository implements GrantRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function code(string $id): ?AuthorizationCode
    {
        return $this->entityManager->find(AuthorizationCode::class, $id);
    }

    #[Override]
    public function saveCode(AuthorizationCode $code): void
    {
        $this->entityManager->persist($code);
        $this->entityManager->flush();
    }

    #[Override]
    public function consumeCode(AuthorizationCode $code, DateTimeImmutable $now): bool
    {
        $count = $this->entityManager->createQuery(\sprintf('UPDATE %s c SET c.usedAt = :now WHERE c.id = :id AND c.usedAt IS NULL', AuthorizationCode::class))
            ->setParameter('now', $now, Types::DATETIME_UTC_IMMUTABLE)
            ->setParameter('id', $code->id())
            ->execute();

        if (1 !== $count) {
            return false;
        }

        $code->use($now);

        return true;
    }

    #[Override]
    public function token(string $id): ?IssuedToken
    {
        return $this->entityManager->find(IssuedToken::class, $id);
    }

    #[Override]
    public function family(string $family): array
    {
        return $this->entityManager->getRepository(IssuedToken::class)->findBy(['family' => $family], ['issuedAt' => 'ASC', 'id' => 'ASC']);
    }

    #[Override]
    public function activeFor(string $accountId, ?string $clientId = null): array
    {
        return $this->entityManager->getRepository(IssuedToken::class)->findBy(
            ['accountId' => $accountId, 'revokedAt' => null] + (null === $clientId ? [] : ['clientId' => $clientId]),
            ['issuedAt' => 'ASC', 'id' => 'ASC'],
        );
    }

    #[Override]
    public function forSession(string $sessionId): array
    {
        return $this->entityManager->getRepository(IssuedToken::class)->findBy(['sessionId' => $sessionId, 'revokedAt' => null], ['issuedAt' => 'ASC', 'id' => 'ASC']);
    }

    #[Override]
    public function exchangedFor(string $tokenId): array
    {
        return $this->entityManager->getRepository(IssuedToken::class)->findBy(['parentId' => $tokenId], ['issuedAt' => 'ASC', 'id' => 'ASC']);
    }

    #[Override]
    public function isTokenRevoked(string $tokenId): bool
    {
        return false === $this->entityManager->getConnection()->fetchOne(\sprintf('SELECT 1 FROM %s WHERE id = ? AND revoked_at IS NULL', IssuedToken::TABLE), [$tokenId]);
    }

    #[Override]
    public function grantedBy(string $accountId, ?string $clientId = null): array
    {
        $ofClient = null === $clientId ? [] : ['clientId' => $clientId];

        return [
            ...$this->naming(AuthorizationCode::class, $accountId, $ofClient, []),
            ...$this->naming(IssuedToken::class, $accountId, $ofClient + ['revokedAt' => null], ['issuedAt' => 'ASC', 'id' => 'ASC']),
        ];
    }

    #[Override]
    public function saveToken(IssuedToken ...$tokens): void
    {
        foreach ($tokens as $token) {
            $this->entityManager->persist($token);
        }

        $this->entityManager->flush();
    }

    #[Override]
    public function revokeFamily(string $family, DateTimeImmutable $now, DateTimeImmutable $keepUntil): void
    {
        try {
            $this->entityManager->getConnection()->insert(
                RevokedFamily::TABLE,
                ['family' => $family, 'revoked_at' => $now, 'expires_at' => $keepUntil],
                ['revoked_at' => Types::DATETIME_UTC_IMMUTABLE, 'expires_at' => Types::DATETIME_UTC_IMMUTABLE],
            );
        } catch (UniqueConstraintViolationException) {
            // Marked already, by another request: its tokens are revoked again below, which changes none revoked.
        }

        foreach ($this->family($family) as $token) {
            $token->revoke($now);
        }

        $this->entityManager->flush();
    }

    #[Override]
    public function isFamilyRevoked(string $family): bool
    {
        return false !== $this->entityManager->getConnection()->fetchOne(\sprintf('SELECT 1 FROM %s WHERE family = ?', RevokedFamily::TABLE), [$family]);
    }

    #[Override]
    public function rotateToken(IssuedToken $token, DateTimeImmutable $now): bool
    {
        $count = $this->entityManager->createQuery(\sprintf('UPDATE %s t SET t.rotatedAt = :now WHERE t.id = :id AND t.rotatedAt IS NULL AND t.revokedAt IS NULL', IssuedToken::class))
            ->setParameter('now', $now, Types::DATETIME_UTC_IMMUTABLE)
            ->setParameter('id', $token->id())
            ->execute();

        if (1 !== $count) {
            return false;
        }

        $token->rotate($now);

        return true;
    }

    #[Override]
    public function useAssertion(UsedAssertion $assertion): bool
    {
        try {
            $this->entityManager->getConnection()->insert(UsedAssertion::TABLE, ['id' => $assertion->id(), 'expires_at' => $assertion->expiresAt()], ['expires_at' => Types::DATETIME_UTC_IMMUTABLE]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    #[Override]
    public function forget(string $accountId): int
    {
        $removed = 0;

        foreach ([AuthorizationCode::class, IssuedToken::class] as $class) {
            $count = $this->entityManager->createQuery(\sprintf('DELETE FROM %s g WHERE g.accountId = :account', $class))
                ->setParameter('account', $accountId)
                ->execute();
            \assert(\is_int($count));
            $removed += $count;

            // The actors are a JSON list, which no query reads the same on every platform: the rows that name actors,
            // the few issued under a delegation, are read, and those that name the account deleted by identifier.
            $acting = [];

            foreach ($this->entityManager->createQuery(\sprintf('SELECT g.id, g.actors FROM %s g WHERE g.actors IS NOT NULL', $class))->toIterable() as $row) {
                \assert(\is_array($row));

                if (\is_array($row['actors']) && \in_array($accountId, $row['actors'], true)) {
                    $acting[] = $row['id'];
                }
            }

            if ([] !== $acting) {
                $count = $this->entityManager->createQuery(\sprintf('DELETE FROM %s g WHERE g.id IN (:ids)', $class))
                    ->setParameter('ids', $acting)
                    ->execute();
                \assert(\is_int($count));
                $removed += $count;
            }
        }

        return $removed;
    }

    /**
     * @template T of AuthorizationCode|IssuedToken
     *
     * @param class-string<T>            $class
     * @param array<string, string|null> $criteria
     * @param array<string, 'ASC'>       $order
     *
     * @return array<int, T>
     */
    private function naming(string $class, string $accountId, array $criteria, array $order): array
    {
        $query = $this->entityManager->createQueryBuilder()->select('g')->from($class, 'g')
            // The actors are a JSON list, which no query reads the same on every platform: the few rows that have some are
            // read, and kept below when they name the account.
            ->where('g.accountId = :account OR g.actors IS NOT NULL')
            ->setParameter('account', $accountId);

        foreach ($criteria as $field => $value) {
            if (null === $value) {
                $query->andWhere('g.'.$field.' IS NULL');
            } else {
                $query->andWhere('g.'.$field.' = :'.$field)->setParameter($field, $value);
            }
        }

        foreach ($order as $field => $direction) {
            $query->addOrderBy('g.'.$field, $direction);
        }

        /** @var list<T> $grants */
        $grants = $query->getQuery()->getResult();

        return array_filter($grants, static fn (AuthorizationCode|IssuedToken $grant): bool => $grant->accountId() === $accountId || \in_array($accountId, $grant->actors(), true));
    }

    #[Override]
    public function purge(DateTimeImmutable $before): int
    {
        $removed = 0;

        foreach ([AuthorizationCode::class, IssuedToken::class, UsedAssertion::class, RevokedFamily::class] as $class) {
            $count = $this->entityManager->createQuery(\sprintf('DELETE FROM %s g WHERE g.expiresAt < :before', $class))
                ->setParameter('before', $before, Types::DATETIME_UTC_IMMUTABLE)
                ->execute();
            \assert(\is_int($count));
            $removed += $count;
        }

        return $removed;
    }
}
