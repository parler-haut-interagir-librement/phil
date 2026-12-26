<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Repository\OrderRepository;
use Phil\CommerceBundle\Domain\ValueObject\LineConfiguration;
use Phil\CommerceBundle\Domain\ValueObject\OptionDefinition;
use Phil\CommerceBundle\Domain\ValueObject\OptionSet;
use Phil\CommerceBundle\Domain\ValueObject\OptionValue;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\DonationsBundle\Application\ConfiguredFunds;
use Phil\DonationsBundle\Domain\Contract\PledgeRepository;
use Phil\DonationsBundle\Infrastructure\Commerce\DonationSellables;
use Phil\DonationsBundle\Infrastructure\Doctrine\DbalPledges;
use Phil\Money\Currency;
use Phil\Money\Money;
use RuntimeException;

/**
 * The funds, the sellables and the orders the tests of the commerce integration share.
 */
final class CommerceFixture implements OrderRepository
{
    public readonly ConfiguredFunds $funds;

    public readonly PledgeRepository $pledges;

    public readonly DonationSellables $sellables;

    /** @var array<string, Order> */
    private array $orders = [];

    public function __construct(string $locale = 'en')
    {
        $fund = [
            'title' => 'General fund',
            'currency' => 'CAD',
            'minimum' => '5',
            'maximum' => '1000',
            'suggested' => [],
            'monthly' => true,
            'tips' => [10],
            'goal' => null,
        ];
        $this->funds = new ConfiguredFunds([
            'general' => $fund,
            'drive' => ['title' => 'Spring drive', 'monthly' => false, 'tips' => []] + $fund,
        ]);
        $this->pledges = new DbalPledges(SqliteConnection::withTables());
        $this->sellables = new DonationSellables($this->funds, $this->pledges, 'donation', 'platform_tip', Catalogues::translator($locale));
    }

    #[Override]
    public function find(string $number): ?Order
    {
        return $this->orders[$number] ?? null;
    }

    #[Override]
    public function add(Order $order): void
    {
        $this->orders[$order->number] = $order;
    }

    /**
     * An order stored here, with a line per reference and its option values.
     *
     * @param array<string, array<string, string>> $lines the option values by reference value
     */
    public function order(string $number, array $lines, ?string $customer = null, int $quantity = 1): Order
    {
        $order = Order::open($number, Currency::of('CAD'));
        $order->assignCustomer($customer);

        foreach ($lines as $value => $options) {
            $order->add($this->sellable($value), $quantity, Money::zero(Currency::of('CAD')), LineConfiguration::of(array_map(OptionValue::chosen(...), $options)));
        }

        $this->add($order);

        return $order;
    }

    /**
     * An order whose line no catalogue of this bundle sold.
     *
     * @param array<string, string> $options
     */
    public function foreign(string $number, string $reference, array $options): Order
    {
        $free = Money::zero(Currency::of('CAD'));
        $known = $this->sellables->optionsOf(SellableReference::of('donation', 'general:one_time'), $free->currency);
        $declared = OptionSet::of(...array_map(static fn (string $code): OptionDefinition => $known->option($code) ?? throw new RuntimeException($code.' is no option.'), array_keys($options)));
        $order = Order::open($number, $free->currency);
        $order->add(Sellable::of(SellableReference::fromValue($reference), 'Something else', $free, 'standard', $declared), 1, $free, LineConfiguration::of(array_map(OptionValue::chosen(...), $options)));
        $this->add($order);

        return $order;
    }

    private function sellable(string $value): Sellable
    {
        $reference = SellableReference::fromValue($value);
        $sellable = $this->sellables->resolve($reference) ?? throw new RuntimeException($value.' is nothing sold.');

        return $sellable->withOptions($this->sellables->optionsOf($reference, Currency::of('CAD')));
    }
}
