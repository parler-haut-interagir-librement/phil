<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Functional;

use Override;
use Phil\TenancyBundle\Infrastructure\Messenger\TenantMiddleware;
use Phil\TenancyBundle\Infrastructure\Messenger\TenantStampMiddleware;
use Phil\TenancyBundle\Tests\Functional\DbalBus\DbalBusKernel;
use Phil\TenancyBundle\Tests\Functional\DbalBus\RecordBusMiddleware;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * A bus that lists only the Doctrine middleware of a DBAL connection: the tenant middleware runs before each of them,
 * so that the connection they ping, close or open a transaction on is the tenant's, and `debug:messenger --middleware`
 * shows that order.
 */
#[CoversClass(TenantMiddleware::class)]
#[CoversClass(TenantStampMiddleware::class)]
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

    public function testTheStampMiddlewareRunsBeforeTheMessagesAreHeldBack(): void
    {
        self::bootKernel();
        $middleware = self::getContainer()->getParameter(RecordBusMiddleware::PARAMETER);
        self::assertIsArray($middleware);

        $stamp = array_search(TenantStampMiddleware::class, $middleware, true);
        $heldBack = array_search('messenger.middleware.dispatch_after_current_bus', $middleware, true);
        self::assertIsInt($stamp, 'The stamp middleware is on the bus.');
        self::assertIsInt($heldBack, '"dispatch_after_current_bus" is on the bus.');
        self::assertLessThan($heldBack, $stamp);
    }

    public function testTheDebugCommandShowsTheTenantMiddlewareBeforeTheDbalMiddleware(): void
    {
        $kernel = self::bootKernel();
        self::assertInstanceOf(KernelInterface::class, $kernel);
        $application = new Application($kernel);
        $application->setAutoExit(false);

        $tester = new ApplicationTester($application);

        self::assertSame(0, $tester->run(['command' => 'debug:messenger', '--middleware' => true]));
        $display = $tester->getDisplay(true);

        $tenant = strpos($display, TenantMiddleware::class);
        self::assertIsInt($tenant, 'The command lists the tenant middleware.');

        foreach (DbalBusKernel::DBAL_MIDDLEWARE as $name) {
            $position = strpos($display, 'messenger.bus.default.middleware.'.$name);
            self::assertIsInt($position, \sprintf('The command lists "%s".', $name));
            self::assertLessThan($position, $tenant, \sprintf('The command lists the tenant middleware before "%s".', $name));
        }
    }
}
