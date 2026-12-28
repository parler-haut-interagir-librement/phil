<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Infrastructure\Security;

use Override;
use Phil\LivePreviewBundle\Application\Contract\PreviewAccess;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Asks the voters of the application whether the person may edit the content. Without Symfony Security, no one may.
 */
final readonly class SecurityPreviewAccess implements PreviewAccess
{
    /**
     * @param string $attribute the attribute the voters know the right by: to edit, or to read when the application chose so
     */
    public function __construct(
        private ?AuthorizationCheckerInterface $checker,
        private string $attribute,
    ) {
    }

    #[Override]
    public function isGranted(string $target, object $subject): bool
    {
        return $this->checker?->isGranted($this->attribute, $subject) ?? false;
    }
}
