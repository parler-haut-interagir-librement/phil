<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Infrastructure\Doctrine;

use Closure;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Override;
use Phil\SpeakersBundle\Domain\Contract\ParticipationRepository;
use Phil\SpeakersBundle\Domain\Model\Participation;
use Phil\SpeakersBundle\Domain\Model\SpeakerEvent;
use Phil\SpeakersBundle\Domain\Text;

/**
 * The speakers of each event in the table `phil_speakers_participation`.
 */
final readonly class DoctrineParticipationRepository implements ParticipationRepository
{
    private LockedRow $rows;

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
        $this->rows = new LockedRow($entityManager);
    }

    #[Override]
    public function add(Participation $participation): Participation
    {
        return $this->rows->with(SpeakerEvent::class, $participation->event, 'event', function () use ($participation): Participation {
            $kept = $this->of($participation->event, $participation->speaker);

            if (!$kept instanceof Participation) {
                $this->entityManager->persist($participation);
            }

            return $kept ?? $participation;
        });
    }

    #[Override]
    public function get(string $id): ?Participation
    {
        return $this->select('p.id = :id', ['id' => $id])[0] ?? null;
    }

    #[Override]
    public function of(string $event, string $speaker): ?Participation
    {
        return $this->select('p.event = :event AND p.speaker = :speaker', ['event' => $event, 'speaker' => strtolower($speaker)])[0] ?? null;
    }

    #[Override]
    public function ofInvitation(string $invitation): ?Participation
    {
        return $this->select('p.invitation = :invitation', ['invitation' => $invitation])[0] ?? null;
    }

    #[Override]
    public function ofEvent(string $event): array
    {
        return $this->select('p.event = :event', ['event' => $event]);
    }

    #[Override]
    public function ofSpeaker(string $speaker): array
    {
        return $this->select('p.speaker = :speaker', ['speaker' => strtolower($speaker)]);
    }

    #[Override]
    public function change(string $id, Closure $change): Participation
    {
        return $this->rows->with(Participation::class, $id, 'participation', static function (Participation $participation) use ($change): Participation {
            $change($participation);

            return $participation;
        });
    }

    #[Override]
    public function remove(string $id): bool
    {
        $participation = $this->get($id);

        if (!$participation instanceof Participation) {
            return false;
        }

        $this->entityManager->remove($participation);
        $this->entityManager->flush();

        return true;
    }

    /**
     * @param literal-string        $where
     * @param array<string, string> $parameters
     *
     * @return list<Participation>
     */
    private function select(string $where, array $parameters): array
    {
        if (!array_all($parameters, Text::isKey(...))) {
            return [];
        }

        $query = $this->entityManager->createQueryBuilder()
            ->select('p')
            ->from(Participation::class, 'p')
            ->where($where)
            ->orderBy('p.addedAt', 'ASC')
            ->addOrderBy('p.id', 'ASC');

        foreach ($parameters as $name => $value) {
            $query->setParameter($name, $value);
        }

        /** @var list<Participation> */
        return $query->getQuery()->setHint(Query::HINT_REFRESH, true)->getResult();
    }
}
