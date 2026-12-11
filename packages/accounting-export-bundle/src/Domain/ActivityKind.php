<?php

declare(strict_types=1);

namespace Phil\AccountingExportBundle\Domain;

/**
 * What moved money through the processor: a sale, a refund, a fee it kept, a gift card sold.
 */
enum ActivityKind: string
{
    case Sale = 'sale';
    case Refund = 'refund';
    case Fee = 'fee';
    case GiftCardSold = 'gift_card_sold';
}
