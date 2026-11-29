<?php

declare(strict_types=1);

namespace Phil\CustomFieldsBundle\Infrastructure\Security;

use Override;
use Phil\CustomFields\PermissionCheckerInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The permissions of restricted fields and of the staff audience, asked of Symfony Security: a role, or an attribute
 * one of the application's voters decides. Without Security, nobody holds any permission.
 */
final readonly class SecurityPermissions implements PermissionCheckerInterface
{
    public function __construct(
        private ?AuthorizationCheckerInterface $authorization = null,
    ) {
    }

    #[Override]
    public function isGranted(string $permission): bool
    {
        return $this->authorization instanceof AuthorizationCheckerInterface && $this->authorization->isGranted($permission);
    }
}
