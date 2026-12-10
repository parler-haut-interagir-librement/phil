<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Infrastructure\Links;

use Override;
use Phil\BookmarksBundle\Application\Contract\TargetLinksInterface;
use Phil\BookmarksBundle\Domain\Identifier;
use Phil\BookmarksBundle\Domain\ValueObject\Target;

/**
 * The links when the application names none: an `http` or `https` address is its own target, of the type `link`, as
 * long as it fits a target identifier; every other address has none. Replace it to lead the addresses of the
 * application to its lessons, threads or pages.
 */
final readonly class LinkTargets implements TargetLinksInterface
{
    public const string TYPE = 'link';

    #[Override]
    public function targetOf(string $url): ?Target
    {
        // An address that is not UTF-8 makes the second match fail, and is refused with the spaces and controls.
        if (1 !== preg_match('~^https?://[^/?#\s]+~i', $url) || \strlen($url) > Identifier::MAX_TARGET_ID_LENGTH || 0 !== preg_match('/[\p{C}\p{Z}\s]/u', $url)) {
            return null;
        }

        return new Target(self::TYPE, $url);
    }

    #[Override]
    public function urlOf(Target $target): ?string
    {
        return self::TYPE === $target->type ? $target->id : null;
    }
}
