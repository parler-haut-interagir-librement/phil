<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Domain;

/**
 * When a line of a pre-order may be delivered: as soon as it is bought, or once its release is out and billed.
 */
enum Delivery: string
{
    case OnPurchase = 'on_purchase';
    case OnRelease = 'on_release';
}
