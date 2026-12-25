<?php

declare(strict_types=1);

namespace Phil\DataTableBundle\Tests\Functional;

use Override;
use Phil\DataTableBundle\Application\Contract\TableAccess;
use Phil\DataTableBundle\Infrastructure\Security\AuthorizationCheckerAccess;
use Phil\DataTableBundle\PhilDataTableBundle;
use Phil\DataTableBundle\Tests\Functional\App\SecuredKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * `access` left to `null` in a kernel that registers SecurityBundle: the actions and the editable columns ask its voters,
 * whichever of the two bundles comes first.
 */
#[CoversClass(PhilDataTableBundle::class)]
final class SecurityDetectionTest extends KernelTestCase
{
    private static bool $securityFirst = true;

    /**
     * @param array<array-key, mixed> $options
     */
    #[Override]
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new SecuredKernel(self::$securityFirst);
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function orders(): iterable
    {
        yield 'SecurityBundle first' => [true];
        yield 'SecurityBundle last' => [false];
    }

    #[DataProvider('orders')]
    public function testTheVotersAreAskedByDefault(bool $securityFirst): void
    {
        self::$securityFirst = $securityFirst;
        self::bootKernel();

        self::assertInstanceOf(AuthorizationCheckerAccess::class, self::getContainer()->get(TableAccess::class));
    }
}
