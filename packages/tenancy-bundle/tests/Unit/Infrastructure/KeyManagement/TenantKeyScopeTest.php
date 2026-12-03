<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Infrastructure\KeyManagement;

use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyBundle\Infrastructure\KeyManagement\TenantKeyScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TenantKeyScope::class)]
final class TenantKeyScopeTest extends TestCase
{
    public function testThePrefixHoldsTheHashOfTheTenant(): void
    {
        self::assertSame('tenant:'.hash('sha256', 'retail').':', TenantKeyScope::prefix(TenantId::fromString('retail')));
    }

    public function testTheScopeOfAColumnFollowsThePrefixOfItsTenant(): void
    {
        $tenant = TenantId::fromString('retail');

        self::assertSame(TenantKeyScope::prefix($tenant).'customer.note', TenantKeyScope::of($tenant, 'customer.note'));
    }

    public function testTwoTenantsNeverShareAScope(): void
    {
        self::assertNotSame(
            TenantKeyScope::of(TenantId::fromString('retail'), 'customer.note'),
            TenantKeyScope::of(TenantId::fromString('Retail'), 'customer.note'),
        );
    }

    public function testAScopeThatFitsTheColumnIsKept(): void
    {
        $tenant = TenantId::fromString('retail');
        $column = str_repeat('c', TenantKeyScope::MAX_LENGTH - \strlen(TenantKeyScope::prefix($tenant)));
        $scope = TenantKeyScope::of($tenant, $column);

        self::assertSame(TenantKeyScope::MAX_LENGTH, \strlen($scope));
        self::assertSame(TenantKeyScope::prefix($tenant).$column, $scope);
    }

    public function testAScopeTooLongForTheColumnIsHashed(): void
    {
        $tenant = TenantId::fromString('retail');
        $column = str_repeat('c', TenantKeyScope::MAX_LENGTH + 1 - \strlen(TenantKeyScope::prefix($tenant)));

        self::assertSame(TenantKeyScope::prefix($tenant).'#'.hash('sha256', $column), TenantKeyScope::of($tenant, $column));
    }

    public function testTheLongestTenantReferenceStillFits(): void
    {
        $tenant = TenantId::fromString(str_repeat('t', TenantId::MAX_LENGTH));

        self::assertLessThanOrEqual(TenantKeyScope::MAX_LENGTH, \strlen(TenantKeyScope::of($tenant, str_repeat('c', 500))));
    }
}
