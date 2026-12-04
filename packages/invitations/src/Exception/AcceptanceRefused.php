<?php

declare(strict_types=1);

namespace Phil\Invitations\Exception;

use Phil\Invitations\Refusal;
use RuntimeException;

/**
 * An invitation the person cannot accept, with the reason the page may show.
 */
final class AcceptanceRefused extends RuntimeException implements InvitationsExceptionInterface
{
    public function __construct(public readonly Refusal $reason)
    {
        parent::__construct($reason->explanation());
    }

    public static function because(Refusal $reason): self
    {
        return new self($reason);
    }
}
