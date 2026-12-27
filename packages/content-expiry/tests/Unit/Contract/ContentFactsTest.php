<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit\Contract;

use Phil\ContentExpiry\Contract\ContentFacts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ContentFacts::class)]
final class ContentFactsTest extends TestCase
{
    public function testAContentIsOnlineWithALiveVersion(): void
    {
        self::assertTrue(new ContentFacts(1, null)->isOnline());
        self::assertFalse(new ContentFacts(null, null)->isOnline());
        self::assertFalse(new ContentFacts(1, null)->hasDraft);
    }
}
