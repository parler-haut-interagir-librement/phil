<?php

declare(strict_types=1);

namespace Phil\FraudSignals\Tests\Unit\Signal;

use Phil\FraudSignals\CountrySource;
use Phil\FraudSignals\Exception\InvalidConfiguration;
use Phil\FraudSignals\Finding;
use Phil\FraudSignals\Signal\CountryMismatch;
use Phil\FraudSignals\Submission;
use Phil\FraudSignals\Weight;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CountryMismatch::class)]
#[CoversClass(Finding::class)]
#[CoversClass(Weight::class)]
final class CountryMismatchTest extends TestCase
{
    public function testTwoCountriesThatDiffer(): void
    {
        $signal = new CountryMismatch(CountrySource::Billing, CountrySource::Shipping, 25);
        $finding = $signal->inspect(Submission::order(billingCountry: 'CA', shippingCountry: 'FR'));

        self::assertSame('country.billing-shipping', $signal->name());
        self::assertNotNull($finding);
        self::assertSame('country.billing-shipping', $finding->signal);
        self::assertSame('country.mismatch', $finding->reason);
        self::assertSame('The billing country (CA) differs from the shipping country (FR).', $finding->message);
        self::assertSame(['first' => 'billing', 'firstCountry' => 'CA', 'second' => 'shipping', 'secondCountry' => 'FR'], $finding->parameters);
        self::assertSame(25, $finding->weight);
        self::assertFalse($finding->observed);
    }

    public function testNothingWhenTheyMatchOrOneIsUnknown(): void
    {
        $signal = new CountryMismatch(CountrySource::Ip, CountrySource::Declared, 10);

        self::assertSame('country.ip-declared', $signal->name());
        self::assertNull($signal->inspect(Submission::signUp(declaredCountry: 'CA', ipCountry: 'ca')));
        self::assertNull($signal->inspect(Submission::signUp(declaredCountry: 'CA')));
        self::assertNull($signal->inspect(Submission::signUp(ipCountry: 'CA')));
        self::assertNotNull($signal->inspect(Submission::signUp(declaredCountry: 'CA', ipCountry: 'FR')));
    }

    public function testTheSourcesDifferAndTheWeightIsBounded(): void
    {
        new CountryMismatch(CountrySource::Card, CountrySource::Billing, 1);
        new CountryMismatch(CountrySource::Card, CountrySource::Billing, 100);

        try {
            new CountryMismatch(CountrySource::Card, CountrySource::Card, 10);
            self::fail('One source was accepted twice.');
        } catch (InvalidConfiguration $invalidConfiguration) {
            self::assertSame('A country mismatch compares two different sources.', $invalidConfiguration->getMessage());
        }

        foreach ([0, 101] as $weight) {
            try {
                new CountryMismatch(CountrySource::Card, CountrySource::Billing, $weight);
                self::fail('The weight was accepted.');
            } catch (InvalidConfiguration $exception) {
                self::assertSame('The weight of a signal is 1 to 100.', $exception->getMessage());
            }
        }
    }
}
