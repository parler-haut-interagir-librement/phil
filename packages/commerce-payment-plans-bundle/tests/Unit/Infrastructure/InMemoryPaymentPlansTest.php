<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Override;
use Phil\CommercePaymentPlansBundle\Domain\Contract\PaymentPlanRepository;
use Phil\CommercePaymentPlansBundle\Domain\PaymentPlan;
use Phil\CommercePaymentPlansBundle\Domain\PlanTerms;
use Phil\CommercePaymentPlansBundle\Infrastructure\InMemory\InMemoryPaymentPlans;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryPaymentPlans::class)]
final class InMemoryPaymentPlansTest extends PaymentPlanRepositoryContract
{
    public function testResetEmptiesTheStore(): void
    {
        $store = new InMemoryPaymentPlans();
        $store->add(PaymentPlan::open('A-1', Money::of(1_000, Currency::of('CAD')), new PlanTerms('t', 2, 'P1M', Money::of(0, Currency::of('CAD'))), new DateTimeImmutable('2026-12-01'))[0]);

        $store->reset();

        self::assertNull($store->find('A-1'));
    }

    #[Override]
    protected function repository(): PaymentPlanRepository
    {
        return new InMemoryPaymentPlans();
    }
}
