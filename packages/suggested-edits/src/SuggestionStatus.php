<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits;

/**
 * Where a suggestion stands: waiting, accepted whole or in part, refused, or withdrawn by its author.
 */
enum SuggestionStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case PartlyAccepted = 'partly_accepted';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';

    public function isPending(): bool
    {
        return self::Pending === $this;
    }

    /**
     * Whether some of the suggestion went into the content.
     */
    public function isAccepted(): bool
    {
        return self::Accepted === $this || self::PartlyAccepted === $this;
    }
}
