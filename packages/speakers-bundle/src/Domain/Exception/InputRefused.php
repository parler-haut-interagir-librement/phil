<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\Exception;

use InvalidArgumentException;
use Phil\SpeakersBundle\Domain\Enum\Refusal;

/**
 * A value or a request breaks a rule. Its `refusal` names the rule, and its translation key; its message is for the
 * logs and never repeats what was typed.
 */
final class InputRefused extends InvalidArgumentException implements SpeakersException
{
    /**
     * @param array<string, int|string> $parameters the parameters of the translated sentence
     */
    public function __construct(
        public readonly Refusal $refusal,
        public readonly array $parameters = [],
    ) {
        parent::__construct(\sprintf('Refused: %s.', $refusal->value));
    }

    /**
     * @param array<string, int|string> $parameters
     */
    public static function because(Refusal $refusal, array $parameters = []): self
    {
        return new self($refusal, $parameters);
    }
}
