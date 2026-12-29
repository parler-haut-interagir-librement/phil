<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Domain\Draft;

use Doctrine\ORM\Mapping as ORM;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\LocaleDimensions\Locale;

/**
 * The draft a scheduled publication may put online, by its revision: the one its scheduler saw. A draft changed since
 * is not published at the set moment, whoever changed it.
 *
 * One row per content and locale. It names the scheduled transition it was given for: a publication scheduled later by
 * other means is not held to it.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
final readonly class ApprovedDraft
{
    public const string TABLE = 'phil_content_approved_draft';

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'resource_key', length: 64)]
        public string $resourceKey,
        #[ORM\Id]
        #[ORM\Column(name: 'resource_id', length: 64)]
        public string $resourceId,
        #[ORM\Id]
        #[ORM\Column(name: 'locale', length: 12)]
        public string $locale,
        #[ORM\Column(name: 'revision', length: 64)]
        public string $revision,
        #[ORM\Column(name: 'transition_id', length: 64)]
        public string $transitionId,
    ) {
    }

    /**
     * @param string $transitionId the identifier the scheduler gave the publication
     */
    public static function of(ContentReference $content, Locale $locale, string $revision, string $transitionId): self
    {
        return new self($content->resourceKey, $content->resourceId, $locale->value, $revision, $transitionId);
    }
}
