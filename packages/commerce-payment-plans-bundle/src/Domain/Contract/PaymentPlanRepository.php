<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Domain\Contract;

use DateTimeImmutable;
use Phil\CommercePaymentPlansBundle\Domain\Exception\PaymentPlanChanged;
use Phil\CommercePaymentPlansBundle\Domain\Exception\PaymentPlanRefused;
use Phil\CommercePaymentPlansBundle\Domain\PaymentPlan;

/**
 * Where the payment plans are kept, one per order.
 */
interface PaymentPlanRepository
{
    public function find(string $orderNumber): ?PaymentPlan;

    /**
     * Stores a new plan.
     *
     * @throws PaymentPlanRefused when the order already has one
     */
    public function add(PaymentPlan $plan): void;

    /**
     * Stores what changed of a plan read or added before, its schedule aside, which never changes. The plan's version
     * moves on.
     *
     * @throws PaymentPlanChanged when the stored plan is no longer of the version this one was read at
     */
    public function update(PaymentPlan $plan): void;

    /**
     * @return list<PaymentPlan> up to `$limit` active plans whose next instalment is due at `$at`, the longest due first
     */
    public function due(DateTimeImmutable $at, int $limit): array;

    /**
     * @return list<PaymentPlan> up to `$limit` active plans whose correction period ended before `$at`, the earliest first
     */
    public function pastCorrection(DateTimeImmutable $at, int $limit): array;
}
