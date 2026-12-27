<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Functional\App;

use Override;
use Phil\ContentBundle\Application\Pipeline\DataMapper;
use Phil\ContentBundle\Application\Pipeline\Merger;
use Phil\ContentBundle\Application\Pipeline\Normalizer;
use Phil\ContentBundle\Domain\Content\DimensionContent;
use Phil\ContentExpiry\Tests\Functional\App\Entity\ArticleDimension;
use Phil\ContentExpiry\Tests\Functional\App\Entity\SectionCapable;

/**
 * The section of a content: shared by the languages of an article, one per language for a procedure.
 */
final readonly class SectionPipeline implements DataMapper, Merger, Normalizer
{
    #[Override]
    public function map(DimensionContent $unlocalized, DimensionContent $localized, array $data): void
    {
        $section = $data['section'] ?? null;
        $row = $localized instanceof ArticleDimension ? $unlocalized : $localized;

        if ($row instanceof SectionCapable && (null === $section || \is_string($section)) && \array_key_exists('section', $data)) {
            $row->setSection($section);
        }
    }

    #[Override]
    public function merge(DimensionContent $target, DimensionContent $source): void
    {
        if ($target instanceof SectionCapable && $source instanceof SectionCapable && null !== $source->getSection()) {
            $target->setSection($source->getSection());
        }
    }

    #[Override]
    public function normalize(DimensionContent $content): array
    {
        return $content instanceof SectionCapable ? ['section' => $content->getSection()] : [];
    }
}
