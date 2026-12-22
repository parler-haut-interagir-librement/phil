<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Tests\Unit\Fixture;

use Override;
use Phil\AccessibilityInfoBundle\Application\Contract\AccessNeedsSealer;
use Phil\AccessibilityInfoBundle\Domain\Exception\UnreadableAccessNeeds;
use SensitiveParameter;

/**
 * A sealer that hides nothing but checks the context, as an authenticated encryption would: what it seals is readable
 * in the tests, and opens only under the context it was sealed with.
 */
final class ContextSealer implements AccessNeedsSealer
{
    #[Override]
    public function seal(#[SensitiveParameter] string $plaintext, string $context): string
    {
        return base64_encode($context)."\n".$plaintext;
    }

    #[Override]
    public function open(string $sealed, string $context): string
    {
        [$sealedContext, $plaintext] = explode("\n", $sealed, 2) + ['', ''];

        if (base64_encode($context) !== $sealedContext) {
            throw UnreadableAccessNeeds::because('Another context.');
        }

        return $plaintext;
    }
}
