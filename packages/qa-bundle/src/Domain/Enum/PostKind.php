<?php

declare(strict_types=1);

namespace Phil\QaBundle\Domain\Enum;

/**
 * What a vote is cast on.
 */
enum PostKind: string
{
    case Question = 'question';

    case Answer = 'answer';
}
