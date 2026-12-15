<?php

declare(strict_types=1);

namespace Phil\FeedBundle\Tests\Fixtures\Content;

use Override;
use Phil\ContentBundle\Application\Publication\PublishedContent;
use Phil\FeedBundle\Infrastructure\Content\Contract\SyndicationPolicy;
use Phil\FeedBundle\Infrastructure\Content\Syndication;

/**
 * A decision for each reference, `Summary` for the others. It records the references it is asked about.
 */
final class SyndicationByReference implements SyndicationPolicy
{
    /** @var list<string> */
    public array $asked = [];

    /**
     * @param array<string, Syndication> $decisions
     */
    public function __construct(
        private readonly array $decisions,
    ) {
    }

    #[Override]
    public function syndication(PublishedContent $content): Syndication
    {
        $reference = $content->reference->toString();
        $this->asked[] = $reference;

        return $this->decisions[$reference] ?? Syndication::Summary;
    }
}
