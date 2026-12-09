<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Exception;

use RuntimeException;

/**
 * A confirmation that does not hold. The reason is a translation key a page may show as it is: `step_up.refused` for
 * every answer that does not verify, whatever went wrong, so that a page tells nothing an attacker could use;
 * `step_up.expired` when the challenge was used, never issued, or is older than the relying party's timeout.
 */
final class Refused extends RuntimeException implements StepUpException
{
    public const string REFUSED = 'step_up.refused';

    public const string EXPIRED = 'step_up.expired';

    public function __construct(
        public readonly string $reason,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function refused(string $why): self
    {
        return new self(self::REFUSED, $why);
    }

    public static function expired(): self
    {
        return new self(self::EXPIRED, 'The confirmation was never asked for, already answered, or asked for too long ago.');
    }
}
