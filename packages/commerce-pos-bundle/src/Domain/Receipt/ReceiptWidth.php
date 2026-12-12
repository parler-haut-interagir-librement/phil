<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Domain\Receipt;

/**
 * The characters a thermal printer fits on one line in its standard font: 32 on a 58 mm roll, 48 on an 80 mm one.
 */
enum ReceiptWidth: int
{
    case Narrow = 32;
    case Wide = 48;
}
