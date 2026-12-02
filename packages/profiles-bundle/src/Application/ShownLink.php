<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Application;

use DateTimeImmutable;

/**
 * A link of a profile as a viewer sees it: the address, and when its page was last found to link back to the profile,
 * or null when it was not.
 */
final readonly class ShownLink
{
    public function __construct(
        public string $url,
        public ?DateTimeImmutable $verifiedAt,
    ) {
    }

    /**
     * Whether the page links back to the profile: the application may then mark the link `rel="me"`.
     */
    public function isVerified(): bool
    {
        return $this->verifiedAt instanceof DateTimeImmutable;
    }
}
