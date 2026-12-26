<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\SpeakersBundle\Domain\Contract\SpeakerEventRepository;
use Phil\SpeakersBundle\Domain\Model\SpeakerEvent;

/**
 * The events in the table `phil_speakers_event`.
 */
final readonly class DoctrineSpeakerEventRepository implements SpeakerEventRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function get(string $id): ?SpeakerEvent
    {
        return $this->many([$id])[$id] ?? null;
    }

    #[Override]
    public function many(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        /** @var list<SpeakerEvent> $events */
        $events = $this->entityManager->getRepository(SpeakerEvent::class)->findBy(['id' => $ids]);

        return array_column($events, null, 'id');
    }

    #[Override]
    public function save(SpeakerEvent $event): void
    {
        $this->entityManager->persist($event);
        $this->entityManager->flush();
    }
}
