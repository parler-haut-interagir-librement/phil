<?php

declare(strict_types=1);

namespace Phil\FraudSignals\Signal;

use Phil\FraudSignals\Contract\CounterStoreInterface;
use Phil\FraudSignals\Contract\SignalInterface;
use Phil\FraudSignals\Digester;
use Phil\FraudSignals\Finding;
use Phil\FraudSignals\Submission;
use Phil\FraudSignals\VelocityKey;
use Phil\FraudSignals\Weight;

/**
 * Too many submissions sharing one fact within a window: orders shipped to one address, sign-ups from one network,
 * payments with one card. Named `velocity.<key>`, such as `velocity.shipping-address`.
 *
 * Every submission that holds the fact is counted, found or not, under its keyed digest: the store never sees the fact.
 */
final readonly class Velocity implements SignalInterface
{
    public const int MAX_WINDOW_SECONDS = 30 * 86_400;

    public const int MAX_LIMIT = 10_000;

    /**
     * @param int $limit         the submissions a window allows; the next ones are found, 1 to 10 000
     * @param int $windowSeconds the length of a window, 1 second to 30 days
     */
    public function __construct(
        private VelocityKey $key,
        private Digester $digester,
        private CounterStoreInterface $store,
        private int $limit,
        private int $windowSeconds,
        private int $weight,
    ) {
        Weight::check($limit, 1, self::MAX_LIMIT, 'limit of a velocity');
        Weight::check($windowSeconds, 1, self::MAX_WINDOW_SECONDS, 'window of a velocity, in seconds,');
        Weight::check($weight, 1, 100, 'weight of a signal');
    }

    public function name(): string
    {
        return 'velocity.'.$this->key->value;
    }

    /**
     * Counts the submission, then finds it when its window holds more than the limit.
     *
     * @phpstan-impure
     */
    public function inspect(Submission $submission): ?Finding
    {
        $digest = $this->digester->digest($this->key, $submission);

        if (null === $digest) {
            return null;
        }

        $count = $this->store->hit($this->name().':'.$digest, $this->windowSeconds);

        if ($count <= $this->limit) {
            return null;
        }

        return new Finding(
            $this->name(),
            'velocity.exceeded',
            \sprintf('%d submissions with the same %s within %d seconds, above %d.', $count, str_replace('-', ' ', $this->key->value), $this->windowSeconds, $this->limit),
            ['key' => $this->key->value, 'count' => $count, 'limit' => $this->limit, 'windowSeconds' => $this->windowSeconds],
            $this->weight,
        );
    }
}
