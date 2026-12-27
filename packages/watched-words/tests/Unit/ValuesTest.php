<?php

declare(strict_types=1);

namespace Phil\WatchedWords\Tests\Unit;

use Phil\WatchedWords\Action;
use Phil\WatchedWords\Evasion;
use Phil\WatchedWords\Hit;
use Phil\WatchedWords\Outcome;
use Phil\WatchedWords\PatternKind;
use Phil\WatchedWords\Segment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Action::class)]
#[CoversClass(Evasion::class)]
#[CoversClass(Hit::class)]
#[CoversClass(Segment::class)]
#[CoversClass(Outcome::class)]
#[CoversClass(PatternKind::class)]
final class ValuesTest extends TestCase
{
    public function testTheActionsSayWhetherTheyTakeAnArgumentAndRewrite(): void
    {
        $takes = [];
        $rewrites = [];

        foreach (Action::cases() as $action) {
            $takes[$action->value] = $action->takesArgument();
            $rewrites[$action->value] = $action->rewrites();
        }

        self::assertSame(['block' => false, 'hold' => false, 'flag' => false, 'censor' => false, 'replace' => true, 'link' => true, 'tag' => true], $takes);
        self::assertSame(['block' => false, 'hold' => false, 'flag' => false, 'censor' => true, 'replace' => true, 'link' => true, 'tag' => false], $rewrites);
    }

    public function testTheStoredValuesAreStable(): void
    {
        self::assertSame(['words', 'regex'], array_map(static fn (PatternKind $kind): string => $kind->value, PatternKind::cases()));
        self::assertSame(['publish', 'hold', 'block'], array_map(static fn (Outcome $outcome): string => $outcome->value, Outcome::cases()));
    }

    public function testEvasionSeesThroughEveryTrickByDefault(): void
    {
        self::assertEquals(new Evasion(true, true, true), new Evasion());
        self::assertEquals(new Evasion(), Evasion::all());

        self::assertFalse(new Evasion()->spacedLetters);

        $none = Evasion::none();
        self::assertFalse($none->leetspeak);
        self::assertFalse($none->repeats);
        self::assertFalse($none->lookalikes);
        self::assertFalse($none->spacedLetters);
    }

    public function testAHitEndsAfterItsBytes(): void
    {
        $hit = new Hit('e', Action::Replace, 'x', 3, 4, 'word');

        self::assertSame(7, $hit->end());
        self::assertSame('e', $hit->entry);
        self::assertSame('x', $hit->argument);
        self::assertSame('word', $hit->text);
    }

    public function testASegmentIsPlainUnlessItLinks(): void
    {
        self::assertNull(new Segment('text')->link);
        self::assertSame('https://example.com/', new Segment('text', 'https://example.com/')->link);
    }
}
