<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Domain;

enum PayoutMethod: string
{
    /** Store credit, raised by the credit bonus and granted through phil/commerce-stored-value-bundle. */
    case Credit = 'credit';

    /** Cash, handed over by the shop and only to a seller whose identity was checked. */
    case Cash = 'cash';
}
