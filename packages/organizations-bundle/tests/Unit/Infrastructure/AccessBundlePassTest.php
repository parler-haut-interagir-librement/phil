<?php

declare(strict_types=1);

namespace Phil\OrganizationsBundle\Tests\Unit\Infrastructure;

use Phil\OrganizationsBundle\Infrastructure\Access\MembershipTuples;
use Phil\OrganizationsBundle\Infrastructure\DependencyInjection\AccessBundlePass;
use Phil\OrganizationsBundle\PhilOrganizationsBundle;
use Phil\ResourcePermissions\RelationWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;

#[CoversClass(AccessBundlePass::class)]
#[CoversClass(PhilOrganizationsBundle::class)]
final class AccessBundlePassTest extends TestCase
{
    public function testTuplesThatNothingWritesStopTheContainer(): void
    {
        $container = new ContainerBuilder();
        $container->register(MembershipTuples::class, MembershipTuples::class);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('"phil_organizations.access.enabled" is true, but phil/access-bundle is not registered');

        new AccessBundlePass()->process($container);
    }

    #[DoesNotPerformAssertions]
    public function testTuplesThatAreWrittenAndNoTuplesPass(): void
    {
        $written = new ContainerBuilder();
        $written->register(MembershipTuples::class, MembershipTuples::class);
        $written->register(RelationWriter::class, RelationWriter::class);
        new AccessBundlePass()->process($written);

        new AccessBundlePass()->process(new ContainerBuilder());
    }

    public function testTheBundleAddsThePass(): void
    {
        $container = new ContainerBuilder();
        new PhilOrganizationsBundle()->build($container);

        $passes = array_map(static fn (object $pass): string => $pass::class, $container->getCompilerPassConfig()->getBeforeOptimizationPasses());
        self::assertContains(AccessBundlePass::class, $passes);
    }
}
