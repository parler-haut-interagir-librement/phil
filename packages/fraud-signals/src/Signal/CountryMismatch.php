<?php

declare(strict_types=1);

namespace Phil\FraudSignals\Signal;

use Phil\FraudSignals\Contract\SignalInterface;
use Phil\FraudSignals\CountrySource;
use Phil\FraudSignals\Exception\InvalidConfiguration;
use Phil\FraudSignals\Finding;
use Phil\FraudSignals\Submission;
use Phil\FraudSignals\Weight;

/**
 * Two countries of a submission that differ: the billing and shipping addresses, the card and the billing address, the
 * IP address and the declared country. Named `country.<first>-<second>`, such as `country.billing-shipping`. Nothing is
 * found when either country is unknown.
 */
final readonly class CountryMismatch implements SignalInterface
{
    public function __construct(private CountrySource $first, private CountrySource $second, private int $weight)
    {
        if ($first === $second) {
            throw new InvalidConfiguration('A country mismatch compares two different sources.');
        }

        Weight::check($weight, 1, 100, 'weight of a signal');
    }

    public function name(): string
    {
        return 'country.'.$this->first->value.'-'.$this->second->value;
    }

    public function inspect(Submission $submission): ?Finding
    {
        $first = $submission->country($this->first);
        $second = $submission->country($this->second);

        if (null === $first || null === $second || $first === $second) {
            return null;
        }

        return new Finding(
            $this->name(),
            'country.mismatch',
            \sprintf('The %s country (%s) differs from the %s country (%s).', $this->first->value, $first, $this->second->value, $second),
            ['first' => $this->first->value, 'firstCountry' => $first, 'second' => $this->second->value, 'secondCountry' => $second],
            $this->weight,
        );
    }
}
