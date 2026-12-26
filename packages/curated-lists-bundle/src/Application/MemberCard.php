<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Application;

use InvalidArgumentException;

/**
 * A member as the pages show them: their name, and the address of their profile when they have one.
 */
final readonly class MemberCard
{
    public ?string $url;

    /**
     * @throws InvalidArgumentException when the name is empty, or the address is no path of the site nor an http(s) one
     */
    public function __construct(
        public string $name,
        ?string $url = null,
    ) {
        if ('' === trim($name)) {
            throw new InvalidArgumentException('The name of a member is not empty.');
        }

        $this->url = null === $url ? null : Link::check($url);
    }
}
