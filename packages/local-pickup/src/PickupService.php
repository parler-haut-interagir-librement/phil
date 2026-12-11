<?php

declare(strict_types=1);

namespace Phil\LocalPickup;

/**
 * How an order is handed over at a point: at the counter, or brought out to the customer's car.
 */
enum PickupService: string
{
    case Counter = 'counter';
    case Curbside = 'curbside';
}
