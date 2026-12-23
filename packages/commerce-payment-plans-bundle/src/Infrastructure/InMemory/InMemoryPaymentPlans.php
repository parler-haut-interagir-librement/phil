<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Infrastructure\InMemory;

use DateTimeImmutable;
use Override;
use Phil\CommercePaymentPlansBundle\Domain\Contract\PaymentPlanRepository;
use Phil\CommercePaymentPlansBundle\Domain\Exception\PaymentPlanChanged;
use Phil\CommercePaymentPlansBundle\Domain\Exception\PaymentPlanRefused;
use Phil\CommercePaymentPlansBundle\Domain\PaymentPlan;

/**
 * The payment plans in memory, for the tests and the store `memory`; `reset()` empties it between requests. It gives and keeps
 * copies, as a database does.
 */
final class InMemoryPaymentPlans implements PaymentPlanRepository
{
    /** @var array<string, PaymentPlan> */
    private array $plans = [];

    #[Override]
    public function find(string $orderNumber): ?PaymentPlan
    {
        return isset($this->plans[$orderNumber]) ? clone $this->plans[$orderNumber] : null;
    }

    #[Override]
    public function add(PaymentPlan $plan): void
    {
        if (isset($this->plans[$plan->orderNumber])) {
            throw PaymentPlanRefused::alreadyOpen($plan->orderNumber);
        }

        $this->plans[$plan->orderNumber] = clone $plan;
    }

    #[Override]
    public function update(PaymentPlan $plan): void
    {
        if (($this->plans[$plan->orderNumber] ?? null)?->version() !== $plan->version()) {
            throw PaymentPlanChanged::since($plan->orderNumber);
        }

        $plan->stored($plan->version() + 1);
        $this->plans[$plan->orderNumber] = clone $plan;
    }

    #[Override]
    public function due(DateTimeImmutable $at, int $limit): array
    {
        return $this->select(
            static fn (PaymentPlan $plan): ?DateTimeImmutable => $plan->nextInstalment()?->dueAt,
            static fn (DateTimeImmutable $moment): bool => $moment <= $at,
            $limit,
        );
    }

    #[Override]
    public function pastCorrection(DateTimeImmutable $at, int $limit): array
    {
        return $this->select(
            static fn (PaymentPlan $plan): ?DateTimeImmutable => $plan->correctBy(),
            static fn (DateTimeImmutable $moment): bool => $moment < $at,
            $limit,
        );
    }

    public function reset(): void
    {
        $this->plans = [];
    }

    /**
     * The active plans whose moment matches, the earliest first, then by order number.
     *
     * @param callable(PaymentPlan): ?DateTimeImmutable $moment
     * @param callable(DateTimeImmutable): bool         $matches
     *
     * @return list<PaymentPlan>
     */
    private function select(callable $moment, callable $matches, int $limit): array
    {
        $selected = [];

        foreach ($this->plans as $plan) {
            $at = $plan->status()->isClosed() ? null : $moment($plan);

            if ($at instanceof DateTimeImmutable && $matches($at)) {
                $selected[] = [$at, clone $plan];
            }
        }

        usort($selected, static fn (array $one, array $other): int => [$one[0], $one[1]->orderNumber] <=> [$other[0], $other[1]->orderNumber]);

        return \array_slice(array_map(static fn (array $entry): PaymentPlan => $entry[1], $selected), 0, max(0, $limit));
    }
}
