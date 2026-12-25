<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Domain\Enum;

/**
 * Why an address is never mailed again. The first reason stays: an address already suppressed keeps the one it has.
 */
enum SuppressionReason: string
{
    /** A server refused a message for good. */
    case Bounced = 'bounced';
    /** The provider did not send the message: the address was already on its own suppression list. */
    case SuppressedByProvider = 'provider_bounced';
    /** Messages refused for now, as many as `bounces.soft_threshold`. */
    case SoftBounces = 'soft_bounces';
    /** The person reported a message as spam. */
    case Complained = 'complained';
}
