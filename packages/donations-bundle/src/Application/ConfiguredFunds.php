<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Application;

use Override;
use Phil\DonationsBundle\Domain\Contract\FundRepository;
use Phil\DonationsBundle\Domain\Exception\DonationRefused;
use Phil\DonationsBundle\Domain\Fund\Fund;
use Phil\DonationsBundle\Domain\Fund\FundingGoal;
use Phil\DonationsBundle\Domain\Fund\GoalBasis;
use Phil\DonationsBundle\Domain\Fund\TipPolicy;
use Phil\Money\Currency;
use Phil\Money\Exception\MoneyException;
use Phil\Money\Money;

/**
 * The funds of the configuration, `phil_donations.funds`, read once: amounts are decimals of the fund's currency, as
 * a person writes them.
 *
 * @phpstan-type GoalConfig array{basis: string, starting: string, steps: array<array-key, string>}
 * @phpstan-type FundConfig array{title: string, currency: string, minimum: string, maximum: string, suggested: list<string>, monthly: bool, tips: list<int>, goal: ?GoalConfig}
 */
final readonly class ConfiguredFunds implements FundRepository
{
    /** @var array<string, Fund> */
    private array $funds;

    /**
     * @param array<array-key, FundConfig> $funds the funds by identifier; PHP turns an identifier of digits into an integer
     *
     * @throws DonationRefused when a fund, an amount, a currency or a goal is refused
     */
    public function __construct(array $funds)
    {
        $read = [];

        foreach ($funds as $id => $fund) {
            try {
                $made = $this->fund((string) $id, $fund);
                $read[$made->id] = $made;
            } catch (MoneyException $refused) {
                throw DonationRefused::because(\sprintf('The fund "%s": %s', $id, $refused->getMessage()));
            }
        }

        $this->funds = $read;
    }

    #[Override]
    public function find(string $id): ?Fund
    {
        return $this->funds[$id] ?? null;
    }

    #[Override]
    public function all(): array
    {
        return array_values($this->funds);
    }

    /**
     * @param FundConfig $config
     */
    private function fund(string $id, array $config): Fund
    {
        $currency = Currency::of($config['currency']);
        $goal = null;

        if (null !== $config['goal']) {
            $goal = new FundingGoal(
                $id,
                GoalBasis::tryFrom($config['goal']['basis']) ?? throw DonationRefused::because(\sprintf('The goal of the fund "%s" measures a "balance" or an "annual_budget", not "%s".', $id, $config['goal']['basis'])),
                Money::ofDecimal($config['goal']['starting'], $currency),
                array_map(static fn (string $amount): Money => Money::ofDecimal($amount, $currency), $config['goal']['steps']),
            );
        }

        return new Fund(
            $id,
            $config['title'],
            Money::ofDecimal($config['minimum'], $currency),
            Money::ofDecimal($config['maximum'], $currency),
            array_map(static fn (string $amount): Money => Money::ofDecimal($amount, $currency), $config['suggested']),
            $config['monthly'],
            [] === $config['tips'] ? TipPolicy::none() : TipPolicy::suggesting($config['tips']),
            $goal,
        );
    }
}
