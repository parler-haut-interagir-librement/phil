<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\EditorialCalendarBundle\Domain\Contract\FeedTokenRepository;
use Phil\EditorialCalendarBundle\Domain\Model\FeedToken;

/**
 * The digests of the secret addresses, in the table `phil_editorial_feed_token`.
 */
final readonly class DoctrineFeedTokenRepository implements FeedTokenRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function replace(FeedToken $token): void
    {
        $this->entityManager->wrapInTransaction(function () use ($token): void {
            $this->forget($token->person);
            $this->entityManager->persist($token);
            $this->entityManager->flush();
        });
    }

    #[Override]
    public function ofPerson(string $person): ?FeedToken
    {
        return $this->entityManager->getRepository(FeedToken::class)->findOneBy(['personHash' => FeedToken::hash($person)]);
    }

    #[Override]
    public function byDigest(string $digest): ?FeedToken
    {
        return $this->entityManager->getRepository(FeedToken::class)->findOneBy(['digest' => $digest]);
    }

    #[Override]
    public function forget(string $person): void
    {
        $token = $this->ofPerson($person);

        if ($token instanceof FeedToken) {
            $this->entityManager->remove($token);
            $this->entityManager->flush();
        }
    }
}
