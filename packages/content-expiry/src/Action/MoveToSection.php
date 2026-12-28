<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Action;

use Override;
use Phil\ContentBundle\Application\ContentManager;
use Phil\ContentBundle\Application\Pipeline\ContentAggregator;
use Phil\ContentBundle\Application\Pipeline\ContentNormalizer;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Domain\Content\ContentRoot;
use Phil\ContentBundle\Domain\Dimension\DimensionKey;
use Phil\ContentBundle\Domain\Dimension\Stage;
use Phil\ContentBundle\Domain\Exception\ContentNotFound;
use Phil\ContentBundle\Domain\Repository\ContentRootRepository;
use Phil\ContentExpiry\Contract\ContentInspector;
use Phil\ContentExpiry\Contract\ExpiryAction;
use Phil\ContentExpiry\Exception\ActionRefused;
use Phil\ContentExpiry\Exception\ContentGone;
use Phil\ContentExpiry\Internal\Text;
use Phil\LocaleDimensions\Version;

/**
 * Writes the target in the field that holds the section — the archives, for one —, and publishes the change. A content
 * whose draft holds any other change is refused: publishing it would put unfinished work online.
 */
final readonly class MoveToSection implements ExpiryAction
{
    public const string NAME = 'move';

    /**
     * @param string $field the key of the section in the normalized content
     */
    public function __construct(
        private ContentManager $contents,
        private ContentInspector $inspector,
        private ContentRootRepository $roots,
        private ContentAggregator $aggregator,
        private ContentNormalizer $normalizer,
        private string $field = 'section',
    ) {
    }

    #[Override]
    public function name(): string
    {
        return self::NAME;
    }

    #[Override]
    public function hides(): bool
    {
        return false;
    }

    #[Override]
    public function apply(Publication $publication, ?string $target): void
    {
        if (null === $target) {
            throw ActionRefused::because('A move needs the section to move to.');
        }

        $liveVersion = ($this->inspector->inspect($publication) ?? throw ContentGone::named(Text::name($publication)))->liveVersion;

        if (null !== $liveVersion && $target === ($this->contents->live($publication->reference, $publication->locale)[$this->field] ?? null)) {
            return;
        }

        $draft = $this->contents->draft($publication->reference, $publication->locale);

        if (null !== $liveVersion && $this->withoutSection($draft) !== $this->withoutSection($this->published($publication, $liveVersion))) {
            throw ActionRefused::because('The content has a draft in progress, which the move would publish.');
        }

        // Already written when the languages share the field and another one moved first: it is still to be published here.
        if ($target !== ($draft[$this->field] ?? null)) {
            $this->contents->edit($publication->reference, $publication->locale, [$this->field => $target]);
        }

        if (null !== $liveVersion) {
            $this->contents->publish($publication->reference, $publication->locale);
        }
    }

    /**
     * The draft the live version was published from. The place of a draft does not tell unfinished work: an edit of one
     * language puts every other in `draft`.
     *
     * @return array<string, mixed>
     */
    private function published(Publication $publication, int $version): array
    {
        $root = $this->roots->find($publication->reference);

        try {
            return $root instanceof ContentRoot
                ? $this->normalizer->normalize($this->aggregator->aggregate($root, DimensionKey::localized($publication->locale, Stage::Draft, Version::of($version))))
                : [];
        } catch (ContentNotFound) {
            // Without it, nothing says what the draft changed.
            return [];
        }
    }

    /**
     * @param array<string, mixed> $content
     *
     * @return array<string, mixed>
     */
    private function withoutSection(array $content): array
    {
        return array_diff_key($content, array_flip([$this->field, 'workflowPlace', 'workflowPublished']));
    }
}
