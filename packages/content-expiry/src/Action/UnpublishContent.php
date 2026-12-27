<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Action;

use Override;
use Phil\ContentBundle\Application\ContentManager;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentExpiry\Contract\ContentInspector;
use Phil\ContentExpiry\Contract\ExpiryAction;

/**
 * Takes the content offline in this language; its draft stays.
 */
final readonly class UnpublishContent implements ExpiryAction
{
    public const string NAME = 'unpublish';

    public function __construct(
        private ContentManager $contents,
        private ContentInspector $inspector,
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
        return true;
    }

    #[Override]
    public function apply(Publication $publication, ?string $target): void
    {
        if (true === $this->inspector->inspect($publication)?->isOnline()) {
            $this->contents->unpublish($publication->reference, $publication->locale);
        }
    }
}
