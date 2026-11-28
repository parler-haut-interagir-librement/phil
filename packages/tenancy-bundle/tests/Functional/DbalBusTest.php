<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Functional;

use Override;
use Phil\TenancyBundle\Infrastructure\Messenger\TenantMiddleware;
use Phil\TenancyBundle\Tests\Functional\DbalBus\DbalBusKernel;
use Phil\TenancyBundle\Tests\Functional\DbalBus\RecordBusMiddleware;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A bus that lists only the Doctrine middleware of a DBAL connection: the tenant middleware runs before each of them,
 * so that the connection they ping, close or open a transaction on is the tenant's.
 */
#[CoversClass(TenantMiddleware::class)]
final class DbalBusTest extends KernelTestCase
{
    #[Override]
    protected static function getKernelClass(): string
    {
        return DbalBusKernel::class;
    }

    public function testTheTenantMiddlewareRunsBeforeTheDbalMiddleware(): void
    {
        self::bootKernel();
        $middleware = self::getContainer()->getParameter(RecordBusMiddleware::PARAMETER);
        self::assertIsArray($middleware);

        $tenant = array_search(TenantMiddleware::class, $middleware, true);
        self::assertIsInt($tenant, 'The tenant middleware is on the bus.');

        foreach (DbalBusKernel::DBAL_MIDDLEWARE as $name) {
            $position = array_search('messenger.bus.default.middleware.'.$name, $middleware, true);
            self::assertIsInt($position, \sprintf('"%s" is on the bus.', $name));
            self::assertLessThan($position, $tenant, \sprintf('The tenant middleware runs before "%s".', $name));
        }
    }
}
