<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\LivePreviewBundle\Infrastructure\Security\SecurityPreviewAccess;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Security\Core\Authorization\AccessDecision;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

#[CoversClass(SecurityPreviewAccess::class)]
final class SecurityPreviewAccessTest extends TestCase
{
    public function testTheVotersAreAskedForTheAttributeOnTheContent(): void
    {
        $subject = new stdClass();
        $checker = new readonly class($subject) implements AuthorizationCheckerInterface {
            public function __construct(private stdClass $subject)
            {
            }

            #[Override]
            public function isGranted(mixed $attribute, mixed $subject = null, ?AccessDecision $accessDecision = null): bool
            {
                return 'EDIT' === $attribute && $this->subject === $subject;
            }
        };

        self::assertTrue(new SecurityPreviewAccess($checker, 'EDIT')->isGranted('note', $subject));
        self::assertFalse(new SecurityPreviewAccess($checker, 'VIEW')->isGranted('note', $subject));
        self::assertFalse(new SecurityPreviewAccess($checker, 'EDIT')->isGranted('note', new stdClass()));
    }

    public function testWithoutSymfonySecurityNoOneMay(): void
    {
        self::assertFalse(new SecurityPreviewAccess(null, 'EDIT')->isGranted('note', new stdClass()));
    }
}
