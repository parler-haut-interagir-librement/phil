<?php

declare(strict_types=1);

namespace Phil\ReactionsBundle\Tests\Functional;

use Override;
use Phil\ReactionsBundle\Application\Contract\ReactionAccess;
use Phil\ReactionsBundle\Infrastructure\DependencyInjection\ReactionsServices;
use Phil\ReactionsBundle\Infrastructure\Security\AuthorizationCheckerAccess;
use Phil\ReactionsBundle\PhilReactionsBundle;
use Phil\ReactionsBundle\Tests\Functional\App\SecuredKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * `access` left to `null` in a kernel that registers SecurityBundle: reacting asks its voters, whichever of the two bundles
 * comes first.
 */
#[CoversClass(PhilReactionsBundle::class)]
#[CoversClass(ReactionsServices::class)]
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

        self::assertInstanceOf(AuthorizationCheckerAccess::class, self::getContainer()->get(ReactionAccess::class));
    }
}
