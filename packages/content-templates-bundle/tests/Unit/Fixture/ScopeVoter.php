<?php

declare(strict_types=1);

namespace Phil\ContentTemplatesBundle\Tests\Unit\Fixture;

use Override;
use Phil\ContentTemplates\Scope;
use Symfony\Component\Security\Core\Authorization\AccessDecision;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The application's rule: only the attribute of the page that picks a template, and only in the scopes a test opens.
 */
final class ScopeVoter implements AuthorizationCheckerInterface
{
    /** @var list<string> */
    public array $open = ['*', 'committee:board'];

    #[Override]
    public function isGranted(mixed $attribute, mixed $subject = null, ?AccessDecision $accessDecision = null): bool
    {
        return 'PHIL_CONTENT_TEMPLATES_CHOOSE' === $attribute
            && $subject instanceof Scope
            && \in_array($subject->key(), $this->open, true);
    }
}
