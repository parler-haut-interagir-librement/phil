<?php

declare(strict_types=1);

namespace Phil\FieldLayoutBundle\Tests\Unit\Infrastructure;

use Phil\FieldLayoutBundle\Infrastructure\Security\SecurityContextProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authorization\AccessDecision;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

#[CoversClass(SecurityContextProvider::class)]
final class SecurityContextProviderTest extends TestCase
{
    public function testEachPermissionAskedOfSecurity(): void
    {
        $checker = new class implements AuthorizationCheckerInterface {
            /** @var list<mixed> */
            public array $asked = [];

            public function isGranted(mixed $attribute, mixed $subject = null, ?AccessDecision $accessDecision = null): bool
            {
                $this->asked[] = $attribute;

                return 'ROLE_ADMIN' === $attribute;
            }
        };
        $provider = new SecurityContextProvider(['is_staff' => 'ROLE_ADMIN', 'is_editor' => 'ROLE_EDITOR', 'unasked' => 'ROLE_X'], $checker);

        self::assertSame(['is_staff' => true, 'is_editor' => false], $provider->values(['is_staff', 'plan', 'is_editor']));
        self::assertSame(['ROLE_ADMIN', 'ROLE_EDITOR'], $checker->asked);
    }

    public function testWithoutSecurityNoPermissionIsGranted(): void
    {
        self::assertSame(['is_staff' => false], new SecurityContextProvider(['is_staff' => 'ROLE_ADMIN'])->values(['is_staff', 'plan']));
    }
}
