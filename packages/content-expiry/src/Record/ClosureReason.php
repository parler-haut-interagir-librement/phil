<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Record;

/**
 * Why nothing more is planned for a content.
 */
enum ClosureReason: string
{
    case ContentDeleted = 'content_deleted';

    public function translationKey(): string
    {
        return 'closure.'.$this->value;
    }
}
