<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Domain\Enum;

/**
 * Who sees a group. A public group shows its page and its content to everyone and is listed in the directory; an
 * unlisted one does the same for whoever has its address, and is not listed; a private one is listed and shows its
 * card to everyone, its content to its members only; a secret one shows nothing to whoever is neither a member nor
 * invited, not even that it exists.
 */
enum Visibility: string
{
    case Public = 'public';
    case Unlisted = 'unlisted';
    case Private = 'private';
    case Secret = 'secret';

    /** Whether the directory lists it. */
    public function isListed(): bool
    {
        return self::Public === $this || self::Private === $this;
    }

    /** Whether someone who is neither a member nor invited sees its card: name, description, how to join. */
    public function showsCardToOutsiders(): bool
    {
        return self::Secret !== $this;
    }

    /** Whether someone who is not an active member sees its content. */
    public function showsContentToOutsiders(): bool
    {
        return self::Public === $this || self::Unlisted === $this;
    }
}
