<?php

declare(strict_types=1);

namespace Phil\FraudSignals\Signal;

use Phil\FraudSignals\Contract\SignalInterface;
use Phil\FraudSignals\Finding;
use Phil\FraudSignals\Submission;
use Phil\FraudSignals\Weight;

/**
 * Many card attempts on one order, as when stolen card numbers are tried one after another. Named `card.attempts`.
 */
final readonly class CardAttempts implements SignalInterface
{
    /**
     * @param int $threshold the attempts from which the signal finds something, 2 to 1 000
     */
    public function __construct(private int $threshold, private int $weight)
    {
        Weight::check($threshold, 2, Submission::MAX_CARD_ATTEMPTS, 'threshold of card attempts');
        Weight::check($weight, 1, 100, 'weight of a signal');
    }

    public function name(): string
    {
        return 'card.attempts';
    }

    public function inspect(Submission $submission): ?Finding
    {
        if ($submission->cardAttempts < $this->threshold) {
            return null;
        }

        return new Finding(
            $this->name(),
            'card.attempts',
            \sprintf('%d card attempts on this order, %d or more being suspicious.', $submission->cardAttempts, $this->threshold),
            ['attempts' => $submission->cardAttempts, 'threshold' => $this->threshold],
            $this->weight,
        );
    }
}
