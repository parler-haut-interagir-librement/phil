<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Tests\Unit\Infrastructure;

use Phil\OwnershipTransfer\Contract\OwnerRegistryInterface;
use Phil\OwnershipTransfer\InMemoryOwnerRegistry;
use Phil\OwnershipTransferBundle\Infrastructure\DependencyInjection\RequirementsPass;
use Phil\OwnershipTransferBundle\Infrastructure\Http\TransferGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\LogicException;

#[CoversClass(RequirementsPass::class)]
final class RequirementsPassTest extends TestCase
{
    public function testAnApplicationWithoutAnOwnerRegistryIsTold(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('set "phil_ownership_transfer.owners" to the service implementing Phil\OwnershipTransfer\Contract\OwnerRegistryInterface');

        new RequirementsPass()->process(new ContainerBuilder());
    }

    public function testWithoutThePagesTheRegistryIsEnough(): void
    {
        $container = $this->container();

        new RequirementsPass()->process($container);

        self::assertFalse($container->has(RequirementsPass::TOKEN_MANAGER));
    }

    public function testThePagesNeedTheCsrfProtection(): void
    {
        $container = $this->container();
        $container->register(TransferGuard::class);
        $container->register(RequirementsPass::AUTHORIZATION);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('"framework.csrf_protection" is false');

        new RequirementsPass()->process($container);
    }

    public function testThePagesNeedSymfonySecurity(): void
    {
        $container = $this->container();
        $container->register(TransferGuard::class);
        $container->register(RequirementsPass::TOKEN_MANAGER);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('install symfony/security-bundle');

        new RequirementsPass()->process($container);
    }

    public function testThePagesWithBoth(): void
    {
        $container = $this->container();
        $container->register(TransferGuard::class);
        $container->register(RequirementsPass::TOKEN_MANAGER);
        $container->register(RequirementsPass::AUTHORIZATION);

        new RequirementsPass()->process($container);

        self::assertSame('security.csrf.token_manager', RequirementsPass::TOKEN_MANAGER);
        self::assertSame('security.authorization_checker', RequirementsPass::AUTHORIZATION);
    }

    public function testAnAliasIsARegistry(): void
    {
        $container = new ContainerBuilder();
        $container->register('app.owners', InMemoryOwnerRegistry::class);
        $container->setAlias(OwnerRegistryInterface::class, 'app.owners');

        new RequirementsPass()->process($container);

        self::assertTrue($container->has(OwnerRegistryInterface::class));
    }

    private function container(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->register(OwnerRegistryInterface::class, InMemoryOwnerRegistry::class);

        return $container;
    }
}
