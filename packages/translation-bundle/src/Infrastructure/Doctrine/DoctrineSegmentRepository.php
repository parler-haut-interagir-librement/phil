<?php

declare(strict_types=1);

namespace Phil\TranslationBundle\Infrastructure\Doctrine;

use Closure;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Override;
use Phil\TranslationBundle\Domain\Model\SegmentRecord;
use Phil\TranslationBundle\Domain\Repository\Contract\LockingSegmentRepository;
use Phil\TranslationMemory\LanguageTag;

/**
 * The segments in the table `phil_translation_segment`, through the entity manager; each save and removal is flushed
 * once. SQLite has no lock on a row: its transaction holds the whole file.
 */
final readonly class DoctrineSegmentRepository implements LockingSegmentRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function forDocument(string $document, LanguageTag $targetLanguage): array
    {
        return $this->entityManager->getRepository(SegmentRecord::class)->findBy(['document' => $document, 'targetLanguage' => $targetLanguage->value], ['position' => 'ASC']);
    }

    #[Override]
    public function locked(string $document, LanguageTag $targetLanguage, string $key, Closure $change): mixed
    {
        // Not `wrapInTransaction()`, which closes the entity manager when a change is refused.
        return $this->entityManager->getConnection()->transactional(function () use ($document, $targetLanguage, $key, $change): mixed {
            $record = $this->entityManager->createQueryBuilder()
                ->select('segment')
                ->from(SegmentRecord::class, 'segment')
                ->where('segment.document = :document', 'segment.targetLanguage = :language', 'segment.segmentKey = :key')
                ->setParameter('document', $document)
                ->setParameter('language', $targetLanguage->value)
                ->setParameter('key', $key)
                ->getQuery()
                ->setLockMode(LockMode::PESSIMISTIC_WRITE)
                ->setHint(Query::HINT_REFRESH, true)
                ->getOneOrNullResult();
            $result = $change($record instanceof SegmentRecord ? $record : null);
            $this->entityManager->flush();

            return $result;
        });
    }

    #[Override]
    public function save(SegmentRecord ...$records): void
    {
        foreach ($records as $record) {
            $this->entityManager->persist($record);
        }

        $this->entityManager->flush();
    }

    #[Override]
    public function remove(SegmentRecord ...$records): void
    {
        foreach ($records as $record) {
            $this->entityManager->remove($record);
        }

        $this->entityManager->flush();
    }
}
