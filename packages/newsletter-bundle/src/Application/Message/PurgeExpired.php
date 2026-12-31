<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Application\Message;

/**
 * Asks a worker to delete what the newsletter has kept long enough.
 */
final readonly class PurgeExpired
{
}
