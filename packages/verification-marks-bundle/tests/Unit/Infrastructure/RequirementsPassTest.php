<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Tests\Unit\Infrastructure;

use Phil\VerificationMarksBundle\Infrastructure\DependencyInjection\RequirementsPass;
use Phil\VerificationMarksBundle\Infrastructure\Http\MarksGuard;
use Phil\VerificationMarksBundle\Infrastructure\WellKnown\ProofFileDocument;
use Phil\WellKnownBundle\Infrastructure\Http\WellKnownController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\LogicException;

#[CoversClass(RequirementsPass::class)]
final class RequirementsPassTest extends TestCase
{
    public function testWithoutThePagesNothingIsNeeded(): void
    {
        $container = new ContainerBuilder();

        new RequirementsPass()->process($container);

        self::assertFalse($container->has(RequirementsPass::TOKEN_MANAGER));
    }

    public function testThePagesNeedTheCsrfProtection(): void
    {
        $container = new ContainerBuilder();
        $container->register(MarksGuard::class);
        $container->register(RequirementsPass::TOKEN_STORAGE);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('"framework.csrf_protection" is false');

        new RequirementsPass()->process($container);
    }

    public function testThePagesNeedSymfonySecurity(): void
    {
        $container = new ContainerBuilder();
        $container->register(MarksGuard::class);
        $container->register(RequirementsPass::TOKEN_MANAGER);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('install symfony/security-bundle');

        new RequirementsPass()->process($container);
    }

    public function testTheProofFileNeedsTheWellKnownBundle(): void
    {
        $container = new ContainerBuilder();
        $container->register(ProofFileDocument::class);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('register PhilWellKnownBundle');

        new RequirementsPass()->process($container);
    }

    public function testTheProofFileWithTheWellKnownBundle(): void
    {
        $container = new ContainerBuilder();
        $container->register(ProofFileDocument::class);
        $container->register(WellKnownController::class);

        new RequirementsPass()->process($container);

        self::assertFalse($container->has(RequirementsPass::TOKEN_MANAGER));
    }

    public function testThePagesWithBoth(): void
    {
        $container = new ContainerBuilder();
        $container->register(MarksGuard::class);
        $container->register(RequirementsPass::TOKEN_MANAGER);
        $container->register(RequirementsPass::TOKEN_STORAGE);

        new RequirementsPass()->process($container);

        self::assertSame('security.csrf.token_manager', RequirementsPass::TOKEN_MANAGER);
        self::assertSame('security.token_storage', RequirementsPass::TOKEN_STORAGE);
        self::assertSame('security.authorization_checker', RequirementsPass::AUTHORIZATION_CHECKER);
    }
}
