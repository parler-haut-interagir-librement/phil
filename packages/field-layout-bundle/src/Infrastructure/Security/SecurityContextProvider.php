<?php

declare(strict_types=1);

namespace Phil\FieldLayoutBundle\Infrastructure\Security;

use Override;
use Phil\FieldLayoutBundle\Application\Contract\ContextProviderInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The context variables of the configuration's `permissions`: each one true when Symfony Security grants its attribute
 * to the person, false otherwise, and false for all of them without Security.
 */
final readonly class SecurityContextProvider implements ContextProviderInterface
{
    /**
     * @param array<string, string> $permissions the attribute of each context variable, by name
     */
    public function __construct(
        private array $permissions,
        private ?AuthorizationCheckerInterface $authorization = null,
    ) {
    }

    #[Override]
    public function values(array $names): array
    {
        $values = [];

        foreach ($names as $name) {
            if (isset($this->permissions[$name])) {
                $values[$name] = $this->authorization instanceof AuthorizationCheckerInterface && $this->authorization->isGranted($this->permissions[$name]);
            }
        }

        return $values;
    }
}
