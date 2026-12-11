<?php

declare(strict_types=1);

namespace Phil\CommerceReturnsBundle\Tests\Functional;

use LogicException;
use Override;
use Phil\CommerceReturnsBundle\Application\ShopReasons;
use Phil\CommerceReturnsBundle\Domain\Rma\ReturnReason;
use Phil\CommerceReturnsBundle\PhilCommerceReturnsBundle;
use Phil\CommerceReturnsBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * The module registered in an application beside the core of commerce, and refused without it.
 */
#[CoversClass(PhilCommerceReturnsBundle::class)]
final class BundleRegistrationTest extends KernelTestCase
{
    /**
     * Symfony's `ServicesBundle` wires the event dispatcher only when `ContainerBuilder::willBeAvailable()` says
     * so, and it does not when `symfony/event-dispatcher` is installed for development only while
     * `symfony/dependency-injection` is not — the bundle installed on its own. No kernel boots there, so the suite
     * runs from an application that requires an HTTP kernel, such as a monorepo root.
     */
    #[Override]
    protected function setUp(): void
    {
        if (!ContainerBuilder::willBeAvailable('symfony/event-dispatcher', EventDispatcher::class, ['symfony/dependency-injection'])) {
            self::markTestSkipped('The event dispatcher is installed for development only: no kernel can boot.');
        }
    }

    public function testTheKernelBootsWithTheModuleBesideTheCore(): void
    {
        $kernel = new TestKernel('test', true);
        $kernel->boot();

        $bundle = $kernel->getBundle('PhilCommerceReturnsBundle');

        self::assertSame('Phil\\CommerceReturnsBundle', $bundle->getNamespace());
        self::assertSame('phil_commerce_returns', $bundle->getContainerExtension()?->getAlias());
        self::assertSame('phil_commerce', $kernel->getBundle('PhilCommerceBundle')->getContainerExtension()?->getAlias());
        $reasons = $kernel->getContainer()->get(ShopReasons::class);
        self::assertInstanceOf(ShopReasons::class, $reasons);
        self::assertSame(ReturnReason::Damaged, $reasons->get('scratched_disc')->category);

        $kernel->shutdown();
    }

    public function testTheModuleWithoutTheCoreFailsTheContainerBuild(): void
    {
        $kernel = new TestKernel('test', true, withCore: false);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('register PhilCommerceBundle, from phil/commerce-bundle, too.');

        $kernel->boot();
    }
}
