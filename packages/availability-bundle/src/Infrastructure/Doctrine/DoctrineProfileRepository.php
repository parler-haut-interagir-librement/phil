<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\AvailabilityBundle\Application\Contract\ResourcePeople;
use Phil\AvailabilityBundle\Domain\Model\ResourceProfile;
use Phil\AvailabilityBundle\Domain\Repository\ProfileRepository;

/**
 * The profiles with Doctrine, and the person of each resource as its profile says.
 */
final readonly class DoctrineProfileRepository implements ProfileRepository, ResourcePeople
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function get(string $resource): ?ResourceProfile
    {
        return $this->entityManager->find(ResourceProfile::class, $resource);
    }

    #[Override]
    public function linkedTo(string $person): array
    {
        /** @var list<ResourceProfile> $profiles */
        $profiles = $this->entityManager->createQuery('SELECT p FROM '.ResourceProfile::class.' p WHERE p.person = :person')
            ->setParameter('person', $person)
            ->getResult();

        // The binary collation of MySQL still ignores final spaces.
        return array_values(array_filter($profiles, static fn (ResourceProfile $profile): bool => $person === $profile->person()));
    }

    #[Override]
    public function save(ResourceProfile ...$profiles): void
    {
        foreach ($profiles as $profile) {
            $this->entityManager->persist($profile);
        }

        $this->entityManager->flush();
    }

    #[Override]
    public function personOf(string $resourceId): ?string
    {
        return $this->get($resourceId)?->person();
    }

    #[Override]
    public function resourcesOf(string $person): array
    {
        return array_map(static fn (ResourceProfile $profile): string => $profile->resource->id, $this->linkedTo($person));
    }
}
