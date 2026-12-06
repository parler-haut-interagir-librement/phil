<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Tests\Unit\Infrastructure;

use Phil\BookmarksBundle\Domain\ValueObject\Target;
use Phil\BookmarksBundle\Infrastructure\Policy\OpenTargetPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(OpenTargetPolicy::class)]
final class OpenTargetPolicyTest extends TestCase
{
    public function testEveryTargetIsOpenToEveryone(): void
    {
        $policy = new OpenTargetPolicy();
        $target = new Target('lesson', '1');

        self::assertTrue($policy->canBookmark('ana', $target));
        self::assertTrue($policy->canSee('bob', $target));
        self::assertTrue($policy->canSee(null, $target));
    }
}
