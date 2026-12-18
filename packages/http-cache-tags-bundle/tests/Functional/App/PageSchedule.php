<?php

declare(strict_types=1);

namespace Phil\HttpCacheTagsBundle\Tests\Functional\App;

use DateTimeImmutable;
use Doctrine\Common\Collections\Criteria;
use Doctrine\ORM\EntityManagerInterface;
use Phil\HttpCacheTagsBundle\Application\ScheduledChanges;
use Phil\HttpCacheTagsBundle\Tests\Functional\App\Entity\Page;

/**
 * The pages published by schedule within the window.
 */
final readonly class PageSchedule implements ScheduledChanges
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function changedBetween(DateTimeImmutable $since, DateTimeImmutable $until): iterable
    {
        return $this->entityManager->getRepository(Page::class)->matching(Criteria::create()
            ->where(Criteria::expr()->gt('publishAt', $since))
            ->andWhere(Criteria::expr()->lte('publishAt', $until)));
    }
}
