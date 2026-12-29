<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\ContentBundle\Domain\Contract\ApprovedDraftRepository;
use Phil\ContentBundle\Domain\Draft\ApprovedDraft;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\LocaleDimensions\Locale;

/**
 * `ApprovedDraftRepository` on the table of `ApprovedDraft`, by statements of the entity manager's connection rather
 * than through its unit of work: an approval is written at once, and read as the store holds it.
 */
final readonly class DoctrineApprovedDraftRepository implements ApprovedDraftRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function record(ApprovedDraft $approved): void
    {
        $key = ['resource_key' => $approved->resourceKey, 'resource_id' => $approved->resourceId, 'locale' => $approved->locale];
        $connection = $this->entityManager->getConnection();
        $connection->delete(ApprovedDraft::TABLE, $key);
        $connection->insert(ApprovedDraft::TABLE, [...$key, 'revision' => $approved->revision, 'transition_id' => $approved->transitionId]);
    }

    #[Override]
    public function find(ContentReference $content, Locale $locale): ?ApprovedDraft
    {
        /** @var array{revision: string, transition_id: string}|false $row */
        $row = $this->entityManager->getConnection()->fetchAssociative(
            'SELECT revision, transition_id FROM '.ApprovedDraft::TABLE.' WHERE resource_key = ? AND resource_id = ? AND locale = ?',
            [$content->resourceKey, $content->resourceId, $locale->value],
        );

        return false === $row ? null : ApprovedDraft::of($content, $locale, $row['revision'], $row['transition_id']);
    }

    #[Override]
    public function forget(ContentReference $content, ?Locale $locale = null): void
    {
        $this->entityManager->getConnection()->delete(ApprovedDraft::TABLE, [
            'resource_key' => $content->resourceKey,
            'resource_id' => $content->resourceId,
            ...$locale instanceof Locale ? ['locale' => $locale->value] : [],
        ]);
    }
}
