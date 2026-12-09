<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Domain;

/**
 * What a provider reported of a text sent, as symfony/remote-event names it.
 */
enum DeliveryStatus: string
{
    case Delivered = 'delivered';
    case Failed = 'failed';
    case Clicked = 'clicked';
}
