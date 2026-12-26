<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application\Delivery;

enum DeliveryOutcome
{
    case Delivered;

    /** The server is down, slow or busy: the queue tries again later. */
    case Retry;

    /** The server refused the activity: trying again would get the same answer. */
    case Abandoned;

    /** The site no longer has the actor that signs: nothing was sent. */
    case SignerGone;
}
