<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Domain\Enum;

/**
 * The public status of an idea. An idea is considered while it is open, under review, planned or in progress: its
 * supports count against the budgets then. A done or declined idea keeps its count but gives its supports back; a
 * merged idea points to the idea it duplicates, and only a merge gives that status.
 */
enum IdeaStatus: string
{
    case Open = 'open';
    case UnderReview = 'under_review';
    case Planned = 'planned';
    case InProgress = 'in_progress';
    case Done = 'done';
    case Declined = 'declined';
    case Merged = 'merged';

    /**
     * The statuses of the roadmap: what is planned and what is in progress.
     *
     * @return list<self>
     */
    public static function roadmap(): array
    {
        return [self::Planned, self::InProgress];
    }

    /**
     * Whether the idea is still considered: its supports count against the budgets, and it takes new ones.
     */
    public function isConsidered(): bool
    {
        return match ($this) {
            self::Open, self::UnderReview, self::Planned, self::InProgress => true,
            self::Done, self::Declined, self::Merged => false,
        };
    }
}
