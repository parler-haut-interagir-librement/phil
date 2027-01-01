<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\DirectoryBundle\Application\UserErasure;
use Phil\DirectoryBundle\Domain\Model\Listing;
use Phil\DirectoryBundle\Domain\Model\ListingClaim;
use Phil\DirectoryBundle\Domain\Model\ListingDimension;

/**
 * `UserErasure` on the Doctrine ORM, in one transaction, through the entities so that those already loaded stay
 * true: the versions whose `edited_by` names the user, and the listings, read one at a time — the editors are a JSON
 * list, which no portable query searches —, each forgotten.
 *
 * The walk is flushed every `BATCH` entities, and the listings and versions it loaded are then detached, so that the
 * unit of work stays bounded however large the directory is. Only those: a listing or a version the caller held before
 * `erase()` stays managed, and so does every entity of another class.
 */
final readonly class DoctrineUserErasure implements UserErasure
{
    public const int BATCH = 500;

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function erase(string $user): int
    {
        return $this->entityManager->wrapInTransaction(function () use ($user): int {
            $held = $this->held();
            $changed = 0;
            $walked = 0;
            $versions = $this->entityManager->createQueryBuilder()
                ->select('d')
                ->from(ListingDimension::class, 'd')
                ->where('d.editedBy = :user')
                ->setParameter('user', $user)
                ->getQuery();

            foreach ($versions->toIterable() as $version) {
                if ($version instanceof ListingDimension) {
                    $version->setEditedBy(null);
                    // Written to them, it may name them.
                    $version->forgetRefusal();
                    ++$changed;
                }

                $this->walked(++$walked, $held);
            }

            $query = $this->entityManager->createQueryBuilder()->select('l')->from(Listing::class, 'l')->getQuery();

            foreach ($query->toIterable() as $listing) {
                if ($listing instanceof Listing && $listing->forget($user)) {
                    ++$changed;
                }

                $this->walked(++$walked, $held);
            }

            $this->release($held);

            foreach ($this->entityManager->getRepository(ListingClaim::class)->findBy(['claimant' => $user]) as $claim) {
                $this->entityManager->remove($claim);
                ++$changed;
            }

            return $changed;
        });
    }

    /**
     * Releases the batch once `BATCH` entities are walked.
     *
     * @param array<int, true> $held
     */
    private function walked(int $walked, array $held): void
    {
        if (0 === $walked % self::BATCH) {
            $this->release($held);
        }
    }

    /**
     * Flushes, then detaches the listings and versions of the identity map the caller did not hold: those the walk
     * loaded, and the listings a version loaded as its root.
     *
     * @param array<int, true> $held
     */
    private function release(array $held): void
    {
        $this->entityManager->flush();

        foreach ($this->listingsAndVersions() as $entity) {
            if (!($held[spl_object_id($entity)] ?? false)) {
                $this->entityManager->detach($entity);
            }
        }
    }

    /**
     * The listings and versions the caller holds before the erasure, by object identifier.
     *
     * @return array<int, true>
     */
    private function held(): array
    {
        $held = [];

        foreach ($this->listingsAndVersions() as $entity) {
            $held[spl_object_id($entity)] = true;
        }

        return $held;
    }

    /**
     * The listings and versions in the identity map.
     *
     * @return list<object>
     */
    private function listingsAndVersions(): array
    {
        $map = $this->entityManager->getUnitOfWork()->getIdentityMap();
        $entities = [];

        foreach ([Listing::class, ListingDimension::class] as $class) {
            foreach ($map[$this->entityManager->getClassMetadata($class)->rootEntityName] ?? [] as $entity) {
                $entities[] = $entity;
            }
        }

        return $entities;
    }
}
