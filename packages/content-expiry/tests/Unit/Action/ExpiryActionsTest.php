<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit\Action;

use Phil\ContentExpiry\Action\ExpiryActions;
use Phil\ContentExpiry\Action\MarkExpired;
use Phil\ContentExpiry\Exception\InvalidExpiry;
use Phil\ContentExpiry\Tests\Unit\Fixture\Doing;
use Phil\ContentExpiry\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExpiryActions::class)]
#[CoversClass(MarkExpired::class)]
final class ExpiryActionsTest extends TestCase
{
    public function testMarkIsAlwaysOffered(): void
    {
        $actions = new ExpiryActions();
        $mark = $actions->get('mark');

        self::assertSame(['mark'], $actions->names());
        self::assertSame(['mark', false], [$mark->name(), $mark->hides()]);
        self::assertFalse($actions->hides('mark'));
        self::assertTrue($actions->hides('gone'));
        $mark->apply(World::page(), null);
    }

    public function testTheApplicationOffersItsOwn(): void
    {
        $mark = new MarkExpired();
        $actions = new ExpiryActions([$mark, $move = new Doing('move', false), new Doing('archive')]);

        self::assertSame(['mark', 'move', 'archive'], $actions->names());
        self::assertSame([$mark, $move], [$actions->get('mark'), $actions->get('move')]);
        self::assertSame([false, true], [$actions->hides('move'), $actions->hides('archive')]);
    }

    #[TestWith(['move'])]
    #[TestWith(['mark'])]
    public function testTwoActionsNeverShareAName(string $name): void
    {
        $this->expectExceptionObject(InvalidExpiry::because('Two actions are named "'.$name.'".'));

        new ExpiryActions([new Doing('move'), new Doing($name)]);
    }

    public function testAnActionThatIsNotOfferedIsRefused(): void
    {
        $this->expectExceptionObject(InvalidExpiry::because('The application offers no such action at an expiry date.'));

        new ExpiryActions()->get('gone');
    }

    public function testAnActionHasAName(): void
    {
        $this->expectExceptionMessageIsOrContains('An action is 1 to 64');

        new ExpiryActions([new Doing('A move')]);
    }
}
