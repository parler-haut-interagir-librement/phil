<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Application;

use Override;
use Phil\Url\Exception\UrlException;
use Phil\Url\Url;
use Phil\WebmentionBundle\Application\Contract\MentionSubjects;

/**
 * Reads the subject of a request as the address of their site; any other subject, as the identifier of a member, has
 * none.
 */
final readonly class AddressSubjects implements MentionSubjects
{
    #[Override]
    public function addressesOf(string $subject): array
    {
        try {
            return [Url::fromString($subject)];
        } catch (UrlException) {
            return [];
        }
    }
}
