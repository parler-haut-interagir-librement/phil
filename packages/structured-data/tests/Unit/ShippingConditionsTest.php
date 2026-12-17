<?php

declare(strict_types=1);

namespace Phil\StructuredData\Tests\Unit;

use Phil\StructuredData\Exception\InvalidStructuredData;
use Phil\StructuredData\Graph;
use Phil\StructuredData\Node;
use Phil\StructuredData\Type\MonetaryAmount;
use Phil\StructuredData\Type\ShippingConditions;
use Phil\StructuredData\Validation\Issue;
use Phil\StructuredData\Validation\Validator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ShippingConditions::class)]
#[CoversClass(MonetaryAmount::class)]
final class ShippingConditionsTest extends TestCase
{
    private const string GOOGLE = 'https://developers.google.com/search/docs/appearance/structured-data/shipping-policy';

    public function testFreeShippingFromAThresholdSplitsTheOrdersAtIt(): void
    {
        $destination = Node::of('DefinedRegion', ['addressCountry' => 'CA']);
        [$below, $from] = ShippingConditions::freeFrom('75', 'CAD', '9.99', $destination);

        self::assertSame([
            '@type' => 'ShippingConditions',
            'shippingDestination' => ['@type' => 'DefinedRegion', 'addressCountry' => 'CA'],
            'shippingRate' => ['@type' => 'MonetaryAmount', 'currency' => 'CAD', 'value' => '9.99'],
            'orderValue' => ['@type' => 'MonetaryAmount', 'currency' => 'CAD', 'minValue' => '0.00', 'maxValue' => '74.99'],
        ], $below->toArray());
        self::assertSame([
            '@type' => 'ShippingConditions',
            'shippingDestination' => ['@type' => 'DefinedRegion', 'addressCountry' => 'CA'],
            'shippingRate' => ['@type' => 'MonetaryAmount', 'currency' => 'CAD', 'value' => '0.00'],
            'orderValue' => ['@type' => 'MonetaryAmount', 'currency' => 'CAD', 'minValue' => '75.00'],
        ], $from->toArray());

        // An order of 74.99 pays the rate and one of 75.00 ships free, as the checkout reads the threshold.
        self::assertSame('9.99', $this->rateAt([$below, $from], '74.99'));
        self::assertSame('0.00', $this->rateAt([$below, $from], '75.00'));
        self::assertSame('0.00', $this->rateAt([$below, $from], '75.01'));
        self::assertSame('9.99', $this->rateAt([$below, $from], '0.00'));
    }

    public function testTheSmallestUnitFollowsTheCurrency(): void
    {
        [$below, $from] = ShippingConditions::freeFrom('5000', 'JPY', '500', fractionDigits: 0);
        $orderValue = $below->get('orderValue');
        $free = $from->get('orderValue');

        self::assertInstanceOf(Node::class, $orderValue);
        self::assertInstanceOf(Node::class, $free);
        self::assertSame(['0', '4999', '5000'], [$orderValue->get('minValue'), $orderValue->get('maxValue'), $free->get('minValue')]);

        [$below] = ShippingConditions::freeFrom('0.5', 'TND', '1.25', fractionDigits: 3);
        $orderValue = $below->get('orderValue');
        self::assertInstanceOf(Node::class, $orderValue);
        self::assertSame(['0.000', '0.499'], [$orderValue->get('minValue'), $orderValue->get('maxValue')]);

        [$below] = ShippingConditions::freeFrom('0.01', 'CAD', '1');
        $orderValue = $below->get('orderValue');
        self::assertInstanceOf(Node::class, $orderValue);
        self::assertSame(['0.00', '0.00'], [$orderValue->get('minValue'), $orderValue->get('maxValue')]);
        self::assertCount(2, ShippingConditions::freeFrom('1', 'XXX', '1', fractionDigits: 4));
    }

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function refused(): iterable
    {
        yield 'a threshold of zero' => ['0.00', '9.99', 2];
        yield 'more digits than the currency' => ['75.001', '9.99', 2];
        yield 'a comma' => ['75,00', '9.99', 2];
        yield 'a sign' => ['-75', '9.99', 2];
        yield 'a space' => [' 75', '9.99', 2];
        yield 'a trailing dot' => ['75.', '9.99', 2];
        yield 'a trailing line break' => ["75\n", '9.99', 2];
        yield 'too many digits' => ['1234567890123', '9.99', 2];
        yield 'a rate with more digits than the currency' => ['75', '9.999', 2];
        yield 'a rate that is no number' => ['75', 'free', 2];
        yield 'negative fraction digits' => ['75', '9', -1];
        yield 'too many fraction digits' => ['75', '9', 5];
    }

    #[DataProvider('refused')]
    public function testAnAmountNobodyReadsIsRefused(string $threshold, string $rate, int $fractionDigits): void
    {
        $this->expectException(InvalidStructuredData::class);

        ShippingConditions::freeFrom($threshold, 'CAD', $rate, fractionDigits: $fractionDigits);
    }

    public function testAConditionCanRefuseToShip(): void
    {
        self::assertSame(['@type' => 'ShippingConditions', 'shippingDestination' => ['@id' => 'urn:nunavut'], 'doesNotShip' => true], ShippingConditions::of(Node::of('DefinedRegion', id: 'urn:nunavut')->reference(), doesNotShip: true)->toArray());
        self::assertSame(['@type' => 'ShippingConditions', 'name' => 'Partout'], ShippingConditions::of(properties: ['name' => 'Partout'])->toArray());
        self::assertSame(['@type' => 'MonetaryAmount', 'name' => 'Frais', 'currency' => 'CAD', 'value' => 5], MonetaryAmount::of('CAD', 5, properties: ['name' => 'Frais'])->toArray());
    }

    public function testAShippingServiceIsCheckedByGooglesRules(): void
    {
        $service = Node::of('ShippingService', ['name' => 'Poste', 'fulfillmentType' => 'x', 'handlingTime' => 'y', 'shippingConditions' => ShippingConditions::freeFrom('75', 'CAD', '9.99', Node::of('DefinedRegion', ['addressCountry' => 'CA']))]);
        $validator = new Validator();

        self::assertSame(['ShippingService @graph[0] › shippingConditions[0] should have transitTime.', 'ShippingService @graph[0] › shippingConditions[1] should have transitTime.'], array_map(static fn (Issue $issue): string => $issue->message, $validator->validate(Graph::of($service))->issues));

        $report = $validator->validate(Graph::of(Node::of('ShippingService', ['name' => 'Poste', 'fulfillmentType' => 'x', 'handlingTime' => 'y', 'shippingConditions' => Node::of('ShippingConditions', ['transitTime' => 'z', 'shippingDestination' => 'CA', 'doesNotShip' => true, 'orderValue' => Node::of('MonetaryAmount', ['currency' => 'cad', 'minValue' => '75.00', 'maxValue' => '74.99'])])]), Node::of('ShippingService')));

        self::assertSame([
            ['invalid-range', 'ShippingService @graph[0] › shippingConditions › orderValue', 'minValue', null],
            ['invalid-currency', 'ShippingService @graph[0] › shippingConditions › orderValue', 'currency', null],
            ['missing-property', 'ShippingService @graph[1]', 'shippingConditions', self::GOOGLE],
            ['missing-recommended', 'ShippingService @graph[1]', 'name', self::GOOGLE],
            ['missing-recommended', 'ShippingService @graph[1]', 'fulfillmentType', self::GOOGLE],
            ['missing-recommended', 'ShippingService @graph[1]', 'handlingTime', self::GOOGLE],
        ], array_map(static fn (Issue $issue): array => [$issue->code, $issue->node, $issue->property, $issue->documentation], $report->issues));
        self::assertSame('ShippingService @graph[0] › shippingConditions › orderValue has a minValue of 75.00 above its maxValue of 74.99.', $report->issues[0]->message);
        self::assertSame(['MonetaryAmount @graph[0] needs currency.', 'MonetaryAmount @graph[0] needs one of value, minValue, maxValue.'], array_map(static fn (Issue $issue): string => $issue->message, $validator->validate(Graph::of(Node::of('MonetaryAmount')))->issues));
        self::assertSame([], $validator->validate(Graph::of(Node::of('MonetaryAmount', ['currency' => 'CAD', 'minValue' => '75', 'maxValue' => '75'])))->issues);
        self::assertSame([], $validator->validate(Graph::of(Node::of('MonetaryAmount', ['currency' => 'CAD', 'minValue' => 'x', 'maxValue' => '1'])))->issues);
        self::assertSame([], $validator->validate(Graph::of(Node::of('MonetaryAmount', ['currency' => 'CAD', 'minValue' => '2'])))->issues);
        self::assertSame([], $validator->validate(Graph::of(Node::of('MonetaryAmount', ['currency' => 'CAD', 'minValue' => '9', 'maxValue' => '10'])))->issues, 'The bounds compare as numbers, not as texts.');
    }

    /**
     * The rate of the one condition whose range holds the order, as a checkout reads it: both bounds included.
     *
     * @param list<Node> $conditions
     */
    private function rateAt(array $conditions, string $order): string
    {
        $rates = [];

        foreach ($conditions as $condition) {
            $range = $condition->get('orderValue');
            $rate = $condition->get('shippingRate');
            self::assertInstanceOf(Node::class, $range);
            self::assertInstanceOf(Node::class, $rate);

            $min = $range->get('minValue');
            $max = $range->get('maxValue') ?? \PHP_FLOAT_MAX;
            $value = $rate->get('value');
            self::assertIsNumeric($min);
            self::assertIsNumeric($max);
            self::assertIsString($value);

            if ((float) $order >= (float) $min && (float) $order <= (float) $max) {
                $rates[] = $value;
            }
        }

        self::assertCount(1, $rates, 'The ranges neither overlap nor leave a gap.');

        return $rates[0];
    }
}
