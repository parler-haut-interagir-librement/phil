<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Infrastructure\Security;

use Override;
use Phil\MenuBuilderUi\Application\Contract\MenuAccess;
use Phil\MenuBuilderUi\Application\StoredMenu;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Asks the security of the application for an attribute, a role or a voter's, on the `StoredMenu`. Without Symfony's
 * security, nobody may edit.
 */
final readonly class SecurityMenuAccess implements MenuAccess
{
    public function __construct(
        private ?AuthorizationCheckerInterface $authorization = null,
        private string $attribute = 'ROLE_ADMIN',
    ) {
    }

    #[Override]
    public function canEdit(StoredMenu $menu): bool
    {
        return $this->authorization instanceof AuthorizationCheckerInterface && $this->authorization->isGranted($this->attribute, $menu);
    }
}
