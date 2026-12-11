<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Domain;

/**
 * The state of a used item, from new to poor. The buylist prices each item per condition, and an inspection may find an
 * item in another condition than the seller said.
 */
enum Condition: string
{
    case New = 'new';
    case LikeNew = 'like_new';
    case Good = 'good';
    case Fair = 'fair';
    case Poor = 'poor';
}
