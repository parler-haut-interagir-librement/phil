<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Domain\Exception;

use InvalidArgumentException;
use Phil\EditorialCalendarBundle\Domain\Enum\Refusal;
use Throwable;

/**
 * A value or a request breaks a rule. Its `refusal` names the rule, and its translation key; its message is for the
 * logs and never repeats what was typed.
 */
final class InputRefused extends InvalidArgumentException implements EditorialCalendarBundleException
{
    /**
     * @param array<string, int|string> $parameters the parameters of the translated sentence
     */
    public function __construct(
        public readonly Refusal $refusal,
        public readonly array $parameters = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct(\sprintf('Refused: %s.', $refusal->value), 0, $previous);
    }

    /**
     * @param array<string, int|string> $parameters
     */
    public static function because(Refusal $refusal, array $parameters = [], ?Throwable $previous = null): self
    {
        return new self($refusal, $parameters, $previous);
    }
}
