<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Domain\ValueObject;

use Phil\ProfilesBundle\Domain\Identifier;

/**
 * Who looks at a profile: a visitor who is not signed in, a member, or a member who moderates. The application builds
 * it from its own security; the package never decides who moderates.
 */
final readonly class Viewer
{
    private function __construct(
        public ?string $member,
        public bool $moderator,
    ) {
    }

    public static function visitor(): self
    {
        return new self(null, false);
    }

    public static function member(string $member): self
    {
        return new self(Identifier::member($member), false);
    }

    public static function moderator(string $member): self
    {
        return new self(Identifier::member($member), true);
    }

    public function isSignedIn(): bool
    {
        return null !== $this->member;
    }

    /**
     * Whether the viewer is the member given.
     */
    public function is(string $member): bool
    {
        return $member === $this->member;
    }
}
