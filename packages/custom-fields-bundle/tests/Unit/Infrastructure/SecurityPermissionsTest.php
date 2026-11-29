<?php

declare(strict_types=1);

namespace Phil\CustomFieldsBundle\Tests\Unit\Infrastructure;

use Phil\CustomFieldsBundle\Infrastructure\Security\SecurityPermissions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authorization\AccessDecision;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

#[CoversClass(SecurityPermissions::class)]
final class SecurityPermissionsTest extends TestCase
{
    public function testThePermissionIsAskedOfSecurity(): void
    {
        $authorization = new class implements AuthorizationCheckerInterface {
            public function isGranted(mixed $attribute, mixed $subject = null, ?AccessDecision $accessDecision = null): bool
            {
                return 'ROLE_GRADER' === $attribute && null === $subject;
            }
        };

        self::assertTrue(new SecurityPermissions($authorization)->isGranted('ROLE_GRADER'));
        self::assertFalse(new SecurityPermissions($authorization)->isGranted('ROLE_ADMIN'));
    }

    public function testWithoutSecurityNobodyHoldsAPermission(): void
    {
        self::assertFalse(new SecurityPermissions()->isGranted('ROLE_ADMIN'));
    }
}
