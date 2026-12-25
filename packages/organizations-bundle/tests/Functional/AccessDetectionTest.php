<?php

declare(strict_types=1);

namespace Phil\OrganizationsBundle\Tests\Functional;

use Override;
use Phil\OrganizationsBundle\Application\Organizations;
use Phil\OrganizationsBundle\Domain\ValueObject\MemberId;
use Phil\OrganizationsBundle\Infrastructure\Access\MembershipTuples;
use Phil\OrganizationsBundle\Infrastructure\DependencyInjection\AccessBundlePass;
use Phil\OrganizationsBundle\Infrastructure\DependencyInjection\OrganizationsServices;
use Phil\OrganizationsBundle\PhilOrganizationsBundle;
use Phil\OrganizationsBundle\Tests\Functional\App\AccessKernel;
use Phil\Resource\ResourceReference;
use Phil\ResourcePermissions\Contract\RelationCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * `access.enabled` left to `null` in a kernel that registers phil/access-bundle: the owner of an organization holds the
 * relation `owner` on it, whichever of the two bundles comes first.
 */
#[CoversClass(AccessBundlePass::class)]
#[CoversClass(OrganizationsServices::class)]
#[CoversClass(PhilOrganizationsBundle::class)]
final class AccessDetectionTest extends KernelTestCase
{
    private static ?AccessKernel $application = null;

    /**
     * @param array<array-key, mixed> $options
     */
    #[Override]
    protected static function createKernel(array $options = []): KernelInterface
    {
        return self::$application ?? new AccessKernel();
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function orders(): iterable
    {
        yield 'access-bundle first' => [true];
        yield 'access-bundle last' => [false];
    }

    #[DataProvider('orders')]
    public function testTheOwnerHoldsTheirRelationOnTheOrganization(bool $accessFirst): void
    {
        self::$application = new AccessKernel($accessFirst);
        self::bootKernel();
        $organization = $this->service(Organizations::class)->create('Guild', MemberId::fromString('ada'));

        $check = $this->service(RelationCheck::class);
        $object = ResourceReference::of('organization', $organization->id->value);
        self::assertTrue($check->check(ResourceReference::of('member', 'ada'), 'owner', $object));
        self::assertFalse($check->check(ResourceReference::of('member', 'bob'), 'owner', $object));
    }

    public function testNothingIsPublishedWithoutAccessBundle(): void
    {
        self::$application = new AccessKernel();
        self::bootKernel();

        self::assertFalse(self::getContainer()->has(MembershipTuples::class));
    }

    public function testAskingForTheRelationsWithoutAccessBundleStopsTheContainer(): void
    {
        $kernel = new AccessKernel(access: ['enabled' => true]);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('"phil_organizations.access.enabled" is true, but phil/access-bundle is not registered');

        $kernel->boot();
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $class): object
    {
        $service = self::getContainer()->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }
}
