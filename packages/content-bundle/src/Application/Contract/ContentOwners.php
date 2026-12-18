<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Application\Contract;

use Phil\ContentBundle\Domain\ValueObject\ContentReference;

/**
 * Who owns a content, by the user identifier of their security token: the right `others` of
 * `phil_content.permissions` is asked of anyone else. The application implements it from its own record of authors;
 * without an implementation, or for a content it answers `null` for, every content is someone else's.
 */
interface ContentOwners
{
    public function ownerOf(ContentReference $content): ?string;
}
