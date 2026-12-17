<?php

declare(strict_types=1);

namespace Phil\McpBundle\Tests\Unit\Domain;

use Phil\McpBundle\Domain\Caller;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Caller::class)]
final class CallerTest extends TestCase
{
    public function testTheScopesItHolds(): void
    {
        $caller = new Caller('api_token:t1', ['mcp', 'events:read']);

        self::assertSame('api_token:t1', $caller->id);
        self::assertTrue($caller->holds('events:read'));
        self::assertFalse($caller->holds('events:write'));
        self::assertFalse($caller->holds('EVENTS:READ'));
        self::assertNull($caller->owner);
    }

    public function testTheAccountItActsFor(): void
    {
        self::assertSame('ana', new Caller('oauth:ana', ['mcp'], 'ana')->owner);
    }
}
