<?php

declare(strict_types=1);

namespace Phil\FraudSignals;

/**
 * What one signal found, and why it counts: a stable reason code and its parameters, for the application to translate,
 * and an English sentence for a log or a review screen. Neither ever holds an email address, a postal address or an IP
 * address.
 */
final readonly class Finding
{
    /**
     * @param string                    $signal     the name of the signal that found it
     * @param string                    $reason     the stable code of the reason, such as `country.mismatch`
     * @param string                    $message    the reason in an English sentence
     * @param array<string, int|string> $parameters the values the sentence names, by name, for a translation
     * @param int                       $weight     what it adds to the score, 1 to 100
     * @param bool                      $observed   whether it is reported without counting in the decision
     */
    public function __construct(
        public string $signal,
        public string $reason,
        public string $message,
        public array $parameters,
        public int $weight,
        public bool $observed = false,
    ) {
    }

    /**
     * The same finding, reported without counting in the decision.
     */
    public function asObserved(): self
    {
        return new self($this->signal, $this->reason, $this->message, $this->parameters, $this->weight, true);
    }
}
