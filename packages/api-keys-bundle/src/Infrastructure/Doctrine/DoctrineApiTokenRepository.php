<?php

declare(strict_types=1);

namespace Phil\ApiKeysBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\ApiKeysBundle\Domain\Contract\ApiTokenRepository;
use Phil\ApiKeysBundle\Domain\Contract\OwnerTokens;
use Phil\ApiKeysBundle\Domain\Model\ApiToken;
use Phil\ApiKeysBundle\Domain\Token\TokenOwner;

/**
 * The tokens in the table `phil_api_token`, through the entity manager. A save is flushed, and so is a rotation once its
 * conditional write has ended the token; the last use and the purge are single statements, which flush nothing else of
 * the unit of work.
 */
final readonly class DoctrineApiTokenRepository implements ApiTokenRepository, OwnerTokens
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function get(string $id): ?ApiToken
    {
        return $this->entityManager->find(ApiToken::class, $id);
    }

    #[Override]
    public function find(?TokenOwner $owner, int $limit): array
    {
        $query = $this->entityManager->createQueryBuilder()
            ->select('t')
            ->from(ApiToken::class, 't')
            ->orderBy('t.createdAt', 'DESC')
            ->addOrderBy('t.id', 'ASC')
            ->setMaxResults($limit);

        if ($owner instanceof TokenOwner) {
            $query->where('t.ownerType = :type AND t.owner = :owner AND LENGTH(t.owner) = LENGTH(:owner)')
                ->setParameter('type', $owner->type)
                ->setParameter('owner', $owner->id);
        }

        /** @var list<ApiToken> */
        return $query->getQuery()->getResult();
    }

    #[Override]
    public function active(TokenOwner $owner, DateTimeImmutable $now, int $limit): array
    {
        /** @var list<ApiToken> $tokens */
        $tokens = $this->entityManager->createQuery(\sprintf('SELECT t FROM %s t WHERE t.ownerType = :type AND t.owner = :owner AND LENGTH(t.owner) = LENGTH(:owner) AND t.revokedAt IS NULL AND t.expiresAt > :now ORDER BY t.createdAt DESC, t.id ASC', ApiToken::class))
            ->setParameter('type', $owner->type)
            ->setParameter('owner', $owner->id)
            ->setParameter('now', $now, Types::DATETIME_UTC_IMMUTABLE)
            ->setMaxResults($limit)
            ->getResult();

        return $tokens;
    }

    #[Override]
    public function save(ApiToken ...$tokens): void
    {
        foreach ($tokens as $token) {
            $this->entityManager->persist($token);
        }

        $this->entityManager->flush();
    }

    #[Override]
    public function replace(ApiToken $token, ApiToken $successor, DateTimeImmutable $now, int $grace): bool
    {
        // The entity itself changes only once its row has: a later flush would otherwise write a refused rotation.
        $replaced = clone $token;
        $replaced->replace($now, $grace);

        return $this->entityManager->getConnection()->transactional(function () use ($token, $replaced, $successor, $now, $grace): bool {
            $written = $this->entityManager->createQuery(\sprintf('UPDATE %s t SET t.revokedAt = :revokedAt, t.expiresAt = :expiresAt WHERE t.id = :id AND t.revokedAt IS NULL AND t.expiresAt = :readExpiresAt', ApiToken::class))
                ->setParameter('revokedAt', $replaced->revokedAt(), Types::DATETIME_UTC_IMMUTABLE)
                ->setParameter('expiresAt', $replaced->expiresAt(), Types::DATETIME_UTC_IMMUTABLE)
                ->setParameter('id', $token->id())
                ->setParameter('readExpiresAt', $token->expiresAt(), Types::DATETIME_UTC_IMMUTABLE)
                ->execute();

            if (1 !== $written) {
                // The entity is stale: the next read takes the row as it is now.
                $this->entityManager->detach($token);

                return false;
            }

            $token->replace($now, $grace);
            $this->save($token, $successor);

            return true;
        });
    }

    #[Override]
    public function recordUse(ApiToken $token): void
    {
        $this->entityManager->createQuery(\sprintf('UPDATE %s t SET t.lastUsedAt = :at, t.lastUsedAddress = :address WHERE t.id = :id', ApiToken::class))
            ->setParameter('at', $token->lastUsedAt(), Types::DATETIME_UTC_IMMUTABLE)
            ->setParameter('address', $token->lastUsedAddress())
            ->setParameter('id', $token->id())
            ->execute();
    }

    #[Override]
    public function purge(DateTimeImmutable $before): int
    {
        $removed = $this->entityManager->createQuery(\sprintf('DELETE FROM %s t WHERE t.expiresAt < :before OR t.revokedAt < :before', ApiToken::class))
            ->setParameter('before', $before, Types::DATETIME_UTC_IMMUTABLE)
            ->execute();

        return \is_int($removed) ? $removed : 0;
    }

    #[Override]
    public function allOf(TokenOwner $owner): array
    {
        return $this->find($owner, \PHP_INT_MAX);
    }

    #[Override]
    public function removeAllOf(TokenOwner $owner): void
    {
        foreach ($this->allOf($owner) as $token) {
            $this->entityManager->remove($token);
        }

        $this->entityManager->flush();
    }
}
