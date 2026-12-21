<?php

declare(strict_types=1);

namespace Phil\DelegatedAccountsBundle\Tests\Unit;

use Phil\DelegatedAccountsBundle\Infrastructure\Listener\SwitchListeners;
use Phil\DelegatedAccountsBundle\Tests\Fixtures\RecordingSwitchListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SwitchListeners::class)]
final class SwitchListenersTest extends TestCase
{
    public function testEveryListenerIsToldInTurn(): void
    {
        $first = new RecordingSwitchListener();
        $second = new RecordingSwitchListener();

        new SwitchListeners([$first, $second])->switched('session-1', 'parent', 'child');

        self::assertSame([['session-1', 'parent', 'child']], $first->switches);
        self::assertSame([['session-1', 'parent', 'child']], $second->switches);
    }
}
