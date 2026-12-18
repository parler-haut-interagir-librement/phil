<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Tests\Functional\App;

use Override;
use Phil\ContentBundle\Application\Contract\ContentOwners;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;

/**
 * The owners the tests set, by reference; any other content is nobody's.
 */
final class ContentOwnersByName implements ContentOwners
{
    /**
     * @var array<string, string>
     */
    public array $owners = [];

    #[Override]
    public function ownerOf(ContentReference $content): ?string
    {
        return $this->owners[$content->toString()] ?? null;
    }
}
