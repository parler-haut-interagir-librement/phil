<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Infrastructure\Doctrine;

use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Override;
use Phil\PodcastBundle\Domain\Contract\EpisodeRepository;
use Phil\PodcastBundle\Domain\Enum\Audience;
use Phil\PodcastBundle\Domain\Enum\EpisodeType;
use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Exception\InputRefused;
use Phil\PodcastBundle\Domain\Exception\NotFound;
use Phil\PodcastBundle\Domain\Model\Chapters;
use Phil\PodcastBundle\Domain\Model\Episode;
use Phil\PodcastBundle\Domain\Model\Transcript;

/**
 * The episodes and what goes with them, in the tables `phil_podcast_episode`, `phil_podcast_transcript` and
 * `phil_podcast_chapters`.
 */
final readonly class DoctrineEpisodeRepository implements EpisodeRepository
{
    private LockedRow $rows;

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
        $this->rows = new LockedRow($entityManager);
    }

    #[Override]
    public function add(Episode $episode): void
    {
        $this->entityManager->persist($episode);

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $uniqueConstraintViolationException) {
            // Taken at the same instant by another request, past the check of the caller.
            throw InputRefused::because(Refusal::SlugTaken, previous: $uniqueConstraintViolationException);
        }
    }

    #[Override]
    public function get(string $id): ?Episode
    {
        return $this->entityManager->find(Episode::class, strtolower($id));
    }

    #[Override]
    public function bySlug(string $podcast, string $slug): ?Episode
    {
        return $this->entityManager->getRepository(Episode::class)->findOneBy(['podcast' => $podcast, 'slug' => $slug]);
    }

    #[Override]
    public function ofPodcast(string $podcast, int $limit, int $offset): array
    {
        /** @var list<Episode> */
        return $this->entityManager->createQueryBuilder()
            ->select('e')
            ->addSelect('CASE WHEN e.publishedAt IS NULL THEN 0 ELSE 1 END AS HIDDEN dated')
            ->from(Episode::class, 'e')
            ->where('e.podcast = :podcast')
            ->setParameter('podcast', strtolower($podcast))
            ->orderBy('dated', 'ASC')
            ->addOrderBy('e.publishedAt', 'DESC')
            ->addOrderBy('e.id', 'DESC')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function out(string $podcast, DateTimeImmutable $now, bool $withSubscribers, int $limit, int $offset, bool $oldestFirst): array
    {
        $order = $oldestFirst ? 'ASC' : 'DESC';

        /** @var list<Episode> */
        return $this->whereOut($podcast, $now, $withSubscribers)
            ->select('e')
            ->orderBy('e.publishedAt', $order)
            ->addOrderBy('e.id', $order)
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function countOut(string $podcast, DateTimeImmutable $now, bool $withSubscribers): int
    {
        return (int) $this->whereOut($podcast, $now, $withSubscribers)->select('COUNT(e.id)')->getQuery()->getSingleScalarResult();
    }

    #[Override]
    public function lastNumber(string $podcast, ?int $season): ?int
    {
        $query = $this->entityManager->createQueryBuilder()
            ->select('MAX(e.number)')
            ->from(Episode::class, 'e')
            ->where('e.podcast = :podcast')
            ->andWhere('e.type = :type')
            ->andWhere('e.firstPublishedAt IS NOT NULL')
            ->setParameter('podcast', strtolower($podcast))
            ->setParameter('type', EpisodeType::Full->value);

        if (null === $season) {
            $query->andWhere('e.season IS NULL');
        } else {
            $query->andWhere('e.season = :season')->setParameter('season', $season);
        }

        $last = $query->getQuery()->getSingleScalarResult();

        return null === $last ? null : (int) $last;
    }

    #[Override]
    public function change(string $id, Closure $change): Episode
    {
        return $this->rows->with(Episode::class, $id, 'episode', $change);
    }

    #[Override]
    public function remove(string $id): bool
    {
        try {
            $this->rows->with(Episode::class, $id, 'episode', function (Episode $episode): void {
                foreach ([...$this->transcriptsOf($episode->id), $this->chapters($episode->id)] as $held) {
                    if (null !== $held) {
                        $this->entityManager->remove($held);
                    }
                }

                $this->entityManager->remove($episode);
            });

            return true;
        } catch (NotFound) {
            return false;
        }
    }

    #[Override]
    public function saveTranscript(Transcript $transcript): void
    {
        $this->rows->with(Episode::class, $transcript->episode, 'episode', function () use ($transcript): void {
            $kept = $this->transcript($transcript->episode, $transcript->language);

            if ($kept instanceof Transcript) {
                $kept->rewrite($transcript->webVtt(), $transcript->isCaptions());
            } else {
                $this->entityManager->persist($transcript);
            }
        });
    }

    #[Override]
    public function removeTranscript(string $episode, string $language): bool
    {
        return $this->drop($this->transcript($episode, $language));
    }

    #[Override]
    public function transcript(string $episode, string $language): ?Transcript
    {
        return $this->entityManager->find(Transcript::class, ['episode' => strtolower($episode), 'language' => $language]);
    }

    #[Override]
    public function transcriptLanguages(array $episodes): array
    {
        return array_map(array_keys(...), $this->captionsByLanguage($episodes));
    }

    #[Override]
    public function captionsByLanguage(array $episodes): array
    {
        if ([] === $episodes) {
            return [];
        }

        /** @var list<array{episode: string, language: string, captions: bool}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('t.episode', 't.language', 't.captions')
            ->from(Transcript::class, 't')
            ->where('t.episode IN (:episodes)')
            ->setParameter('episodes', $episodes)
            ->orderBy('t.language', 'ASC')
            ->getQuery()
            ->getArrayResult();
        $captions = [];

        foreach ($rows as $row) {
            $captions[$row['episode']][$row['language']] = $row['captions'];
        }

        return $captions;
    }

    #[Override]
    public function saveChapters(Chapters $chapters): void
    {
        $this->rows->with(Episode::class, $chapters->episode, 'episode', function () use ($chapters): void {
            $kept = $this->chapters($chapters->episode);

            if ($kept instanceof Chapters) {
                $kept->rewrite($chapters->json());
            } else {
                $this->entityManager->persist($chapters);
            }
        });
    }

    #[Override]
    public function removeChapters(string $episode): bool
    {
        return $this->drop($this->chapters($episode));
    }

    #[Override]
    public function chapters(string $episode): ?Chapters
    {
        return $this->entityManager->find(Chapters::class, strtolower($episode));
    }

    #[Override]
    public function withChapters(array $episodes): array
    {
        if ([] === $episodes) {
            return [];
        }

        /** @var list<string> */
        return $this->entityManager->createQueryBuilder()
            ->select('c.episode')
            ->from(Chapters::class, 'c')
            ->where('c.episode IN (:episodes)')
            ->setParameter('episodes', $episodes)
            ->getQuery()
            ->getSingleColumnResult();
    }

    private function whereOut(string $podcast, DateTimeImmutable $now, bool $withSubscribers): QueryBuilder
    {
        $query = $this->entityManager->createQueryBuilder()
            ->from(Episode::class, 'e')
            ->where('e.podcast = :podcast')
            ->andWhere('e.publishedAt <= :now')
            ->setParameter('podcast', $podcast)
            ->setParameter('now', $now, Types::DATETIME_UTC_IMMUTABLE);

        return $withSubscribers ? $query : $query->andWhere('e.audience = :audience')->setParameter('audience', Audience::Everyone->value);
    }

    /**
     * @return list<Transcript>
     */
    private function transcriptsOf(string $episode): array
    {
        return $this->entityManager->getRepository(Transcript::class)->findBy(['episode' => $episode]);
    }

    private function drop(Transcript|Chapters|null $held): bool
    {
        if (null === $held) {
            return false;
        }

        $this->entityManager->remove($held);
        $this->entityManager->flush();

        return true;
    }
}
