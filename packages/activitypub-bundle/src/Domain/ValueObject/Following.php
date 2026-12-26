<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain\ValueObject;

/**
 * An actor of another server that an actor of the site follows, or asked to follow.
 */
final readonly class Following
{
    /**
     * @param Address $follow   the id of the Follow sent, which the answer names
     * @param Address $inbox    where the Follow went, and its undoing goes
     * @param bool    $accepted whether the followed actor accepted
     */
    public function __construct(
        public Address $follow,
        public Address $local,
        public Address $remote,
        public Address $inbox,
        public bool $accepted = false,
    ) {
    }

    public function accept(): self
    {
        return new self($this->follow, $this->local, $this->remote, $this->inbox, true);
    }
}
