<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Domain\Enum;

/**
 * Why a value or a request is refused.
 */
enum Refusal: string
{
    case Identifier = 'identifier';
    case Line = 'line';
    case Language = 'language';
    case Author = 'author';
    case Section = 'section';
    case Content = 'content';
    case Moment = 'moment';
    case MomentRequired = 'moment_required';
    case NoContent = 'no_content';
    case Transition = 'transition';
    case InBatch = 'in_batch';
    case InOtherBatch = 'in_other_batch';
    case NotPending = 'not_pending';
    case BatchFull = 'batch_full';
    case BatchDone = 'batch_done';
    case BatchItem = 'batch_item';
    case Publisher = 'publisher';
    case Stale = 'stale';
    case Confirmation = 'confirmation';
    case Csrf = 'csrf';

    public function translationKey(): string
    {
        return 'refusal.'.$this->value;
    }
}
