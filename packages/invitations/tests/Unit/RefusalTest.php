<?php

declare(strict_types=1);

namespace Phil\Invitations\Tests\Unit;

use Phil\Invitations\Refusal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Refusal::class)]
final class RefusalTest extends TestCase
{
    public function testEveryRefusalExplainsItself(): void
    {
        $explanations = array_map(static fn (Refusal $refusal): string => $refusal->explanation(), Refusal::cases());

        self::assertSame([
            'This invitation no longer opens.',
            'This invitation has been used as many times as it allows.',
            'This invitation asks for a verified email address.',
            'This invitation was sent to another email address.',
            'This invitation is for email addresses of other domains.',
            'An inviter does not accept their own invitation.',
        ], $explanations);
    }
}
