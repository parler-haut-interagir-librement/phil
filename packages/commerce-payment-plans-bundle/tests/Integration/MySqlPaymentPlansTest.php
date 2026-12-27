<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Tests\Integration;

use Override;
use Phil\CommercePaymentPlansBundle\Infrastructure\Doctrine\DbalPaymentPlans;
use Phil\CommercePaymentPlansBundle\Infrastructure\Doctrine\PaymentPlanTables;
use Phil\CommercePaymentPlansBundle\Infrastructure\Doctrine\SchemaListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The payment plans on MySQL 8.4, at `PHIL_TEST_MYSQL_URL`.
 */
#[CoversClass(DbalPaymentPlans::class)]
#[CoversClass(PaymentPlanTables::class)]
#[CoversClass(SchemaListener::class)]
#[Group('mysql')]
final class MySqlPaymentPlansTest extends ServerPaymentPlansTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
