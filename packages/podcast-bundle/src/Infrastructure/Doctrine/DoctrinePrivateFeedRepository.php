<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\PodcastBundle\Domain\Contract\PrivateFeedRepository;
use Phil\PodcastBundle\Domain\Exception\InputRefused;
use Phil\PodcastBundle\Domain\Model\Podcast;
use Phil\PodcastBundle\Domain\Model\PrivateFeed;

/**
 * The private feeds, in the table `phil_podcast_private_feed`. They are written without the entity manager, which a lost
 * race would close.
 */
final readonly class DoctrinePrivateFeedRepository implements PrivateFeedRepository
{
    private LockedRow $rows;

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
        $this->rows = new LockedRow($entityManager);
    }

    #[Override]
    public function replace(PrivateFeed $feed): void
    {
        try {
            $this->write($feed);
        } catch (RetryableException) {
            // On MySQL, the gaps locked by the feeds of another podcast may cross those of this one.
            $this->write($feed);
        }
    }

    #[Override]
    public function byToken(array $hashes): ?PrivateFeed
    {
        $feed = $this->entityManager->createQueryBuilder()
            ->select('f')
            ->from(PrivateFeed::class, 'f')
            ->where('f.tokenHash IN (:hashes)')
            ->setParameter('hashes', $hashes, ArrayParameterType::STRING)
            ->getQuery()
            ->getOneOrNullResult();

        return $feed instanceof PrivateFeed ? $feed : null;
    }

    #[Override]
    public function ofSubscriber(string $subscriber): array
    {
        try {
            $key = PrivateFeed::keyOf($subscriber);
        } catch (InputRefused) {
            // No feed is ever issued to such an identifier; an export or an erasure still asks.
            return [];
        }

        return $this->entityManager->getRepository(PrivateFeed::class)->findBy(['subscriberKey' => $key], ['issuedAt' => 'ASC', 'id' => 'ASC']);
    }

    #[Override]
    public function remove(string $id): bool
    {
        return 0 < $this->entityManager->getConnection()->delete(PrivateFeed::TABLE, ['id' => $id]);
    }

    private function write(PrivateFeed $feed): void
    {
        // The podcast is locked: of the feeds issued to one person at the same instant, the last one stays, and none is
        // issued for a podcast that is being removed.
        $this->rows->with(Podcast::class, $feed->podcast, 'podcast', function () use ($feed): void {
            $connection = $this->entityManager->getConnection();
            $connection->delete(PrivateFeed::TABLE, ['podcast_id' => $feed->podcast, 'subscriber_key' => $feed->subscriberKey]);
            $connection->insert(PrivateFeed::TABLE, [
                'id' => $feed->id,
                'podcast_id' => $feed->podcast,
                'subscriber' => $feed->subscriber,
                'subscriber_key' => $feed->subscriberKey,
                'token_hash' => $feed->tokenHash,
                'issued_at' => $feed->issuedAt,
            ], ['issued_at' => Types::DATETIME_UTC_IMMUTABLE]);
        });
    }
}
