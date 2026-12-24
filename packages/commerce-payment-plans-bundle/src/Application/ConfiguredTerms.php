<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Application;

use DateTimeImmutable;
use Exception;
use Phil\CommercePaymentPlansBundle\Domain\Exception\PaymentPlanRefused;
use Phil\CommercePaymentPlansBundle\Domain\PlanTerms;
use Phil\Money\Currency;
use Phil\Money\Exception\MoneyException;
use Phil\Money\Money;

/**
 * The terms of `phil_commerce_payment_plans.plans`, read once: a term the configuration gets wrong stops the container
 * from building.
 *
 * @phpstan-type TermsConfig array{instalments: int, interval: string, currency: string, minimum: string, deadline: ?string, grace_days: int}
 */
final readonly class ConfiguredTerms
{
    /** @var array<array-key, PlanTerms> */
    private array $terms;

    /**
     * @param array<array-key, TermsConfig> $config the terms by name
     *
     * @throws PaymentPlanRefused when a term is not valid
     */
    public function __construct(array $config)
    {
        $terms = [];

        foreach ($config as $name => $term) {
            $terms[$name] = $this->read((string) $name, $term);
        }

        $this->terms = $terms;
    }

    /**
     * @throws PaymentPlanRefused when no terms have this name
     */
    public function get(string $name): PlanTerms
    {
        return $this->terms[$name] ?? throw PaymentPlanRefused::because(\sprintf('No payment plan terms are named "%s".', PaymentPlanRefused::excerpt($name)));
    }

    /**
     * @return list<PlanTerms> the terms that offer a plan for this total at this moment, in the order of the configuration
     */
    public function offeredFor(Money $total, DateTimeImmutable $at): array
    {
        return array_values(array_filter($this->terms, static fn (PlanTerms $terms): bool => $terms->offers($total, $at)));
    }

    /**
     * @param TermsConfig $term
     */
    private function read(string $name, array $term): PlanTerms
    {
        try {
            $minimum = Money::ofDecimal($term['minimum'], Currency::of($term['currency']));
        } catch (MoneyException $moneyException) {
            throw PaymentPlanRefused::because(\sprintf('The minimum of the terms "%s" is not an amount: %s', PaymentPlanRefused::excerpt($name), $moneyException->getMessage()));
        }

        return new PlanTerms($name, $term['instalments'], $term['interval'], $minimum, $this->deadline($name, $term['deadline']), $term['grace_days']);
    }

    /**
     * A date alone is the end of that day: its last instalment may fall any time on it.
     */
    private function deadline(string $name, ?string $deadline): ?DateTimeImmutable
    {
        if (null === $deadline) {
            return null;
        }

        try {
            $moment = new DateTimeImmutable($deadline);
        } catch (Exception) {
            throw PaymentPlanRefused::because(\sprintf('The deadline of the terms "%s" is not a date: "%s".', PaymentPlanRefused::excerpt($name), PaymentPlanRefused::excerpt($deadline)));
        }

        return $moment->format('Y-m-d') === $deadline ? $moment->setTime(23, 59, 59) : $moment;
    }
}
