<?php

declare(strict_types=1);

namespace Phil\PageProtection\Tests\Unit;

use DateTimeImmutable;
use Phil\PageProtection\Exception\InvalidProtection;
use Phil\PageProtection\Gesture;
use Phil\PageProtection\Protection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Protection::class)]
#[CoversClass(InvalidProtection::class)]
final class ProtectionTest extends TestCase
{
    public function testAProtectionKeepsWhatItIsGiven(): void
    {
        $since = new DateTimeImmutable('2026-12-01 10:00:00');
        $until = new DateTimeImmutable('2026-12-08 10:00:00');
        $protection = new Protection('page:1', Gesture::Edit, 'sysop', "  Edit war \n", 'admin', $since, $until, true);

        self::assertSame('page:1', $protection->subject);
        self::assertSame(Gesture::Edit, $protection->gesture);
        self::assertSame('sysop', $protection->level);
        self::assertSame('Edit war', $protection->reason);
        self::assertSame('admin', $protection->protectedBy);
        self::assertSame($since, $protection->since);
        self::assertSame($until, $protection->until);
        self::assertTrue($protection->cascade);
    }

    public function testItHoldsFromItsStartIncludedToItsEndExcluded(): void
    {
        $protection = new Protection('page:1', Gesture::Move, 'sysop', 'Vandalism', 'admin', new DateTimeImmutable('2026-12-01 10:00:00'), new DateTimeImmutable('2026-12-02 10:00:00'));

        self::assertFalse($protection->holdsAt(new DateTimeImmutable('2026-12-01 09:59:59')));
        self::assertTrue($protection->holdsAt(new DateTimeImmutable('2026-12-01 10:00:00')));
        self::assertTrue($protection->holdsAt(new DateTimeImmutable('2026-12-02 09:59:59')));
        self::assertFalse($protection->holdsAt(new DateTimeImmutable('2026-12-02 10:00:00')));
        self::assertFalse($protection->hasExpiredAt(new DateTimeImmutable('2026-12-02 09:59:59')));
        self::assertTrue($protection->hasExpiredAt(new DateTimeImmutable('2026-12-02 10:00:00')));
        self::assertTrue($protection->hasExpiredAt(new DateTimeImmutable('2026-12-03 10:00:00')));
    }

    public function testWithoutEndItHoldsForever(): void
    {
        $protection = new Protection('page:1', Gesture::Delete, 'sysop', 'Main page', 'admin', new DateTimeImmutable('2026-12-01 10:00:00'));

        self::assertNull($protection->until);
        self::assertFalse($protection->cascade);
        self::assertTrue($protection->holdsAt(new DateTimeImmutable('2126-12-01 10:00:00')));
        self::assertFalse($protection->hasExpiredAt(new DateTimeImmutable('2126-12-01 10:00:00')));
    }

    public function testAnotherProtectorKeepsTheRest(): void
    {
        $protection = new Protection('page:1', Gesture::Edit, 'sysop', 'Edit war', 'admin', new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-08'), true);
        $kept = $protection->withProtector('erased-1');

        self::assertSame('erased-1', $kept->protectedBy);
        self::assertSame('admin', $protection->protectedBy);
        self::assertEquals(new Protection('page:1', Gesture::Edit, 'sysop', 'Edit war', 'erased-1', new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-08'), true), $kept);
    }

    public function testAnEndAtTheStartThrows(): void
    {
        $this->expectException(InvalidProtection::class);
        $this->expectExceptionMessageIsOrContains('The end of a protection must follow its start.');

        new Protection('page:1', Gesture::Edit, 'sysop', 'Edit war', 'admin', new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-01'));
    }

    public function testAnEndJustAfterTheStartIsAccepted(): void
    {
        $protection = new Protection('page:1', Gesture::Edit, 'sysop', 'Edit war', 'admin', new DateTimeImmutable('2026-12-01 10:00:00'), new DateTimeImmutable('2026-12-01 10:00:01'));

        self::assertTrue($protection->holdsAt(new DateTimeImmutable('2026-12-01 10:00:00')));
    }

    /**
     * @return iterable<string, array{Gesture}>
     */
    public static function notCascading(): iterable
    {
        yield 'move' => [Gesture::Move];
        yield 'delete' => [Gesture::Delete];
        yield 'create' => [Gesture::Create];
    }

    #[DataProvider('notCascading')]
    public function testOnlyEditingCascades(Gesture $gesture): void
    {
        $this->expectException(InvalidProtection::class);
        $this->expectExceptionMessageIsOrContains('Only a protection of editing cascades to the included pages.');

        new Protection('page:1', $gesture, 'sysop', 'Edit war', 'admin', new DateTimeImmutable('2026-12-01'), cascade: true);
    }

    public function testASubjectThatIsNotAnIdentifierThrows(): void
    {
        $this->expectException(InvalidProtection::class);

        new Protection('', Gesture::Edit, 'sysop', 'Edit war', 'admin', new DateTimeImmutable('2026-12-01'));
    }

    public function testAnActorThatIsNotAnIdentifierThrows(): void
    {
        $this->expectException(InvalidProtection::class);

        new Protection('page:1', Gesture::Edit, 'sysop', 'Edit war', '', new DateTimeImmutable('2026-12-01'));
    }

    public function testAReasonIsTrimmed(): void
    {
        self::assertSame('Vandalisme répété', Protection::reason("\t Vandalisme répété \n"));
        self::assertSame(str_repeat('é', 500), Protection::reason(str_repeat('é', 500)));
        self::assertSame('a', Protection::reason(' a '));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function reasons(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => [" \t\n "];
        yield 'too long' => [str_repeat('é', 501)];
        yield 'not UTF-8' => ["Edit \xFF war"];
    }

    #[DataProvider('reasons')]
    public function testARefusedReasonThrows(string $reason): void
    {
        $this->expectException(InvalidProtection::class);
        $this->expectExceptionMessageIsOrContains('The reason must hold between 1 and 500 characters of UTF-8.');

        Protection::reason($reason);
    }

    public function testAnActorIsKeptUnchanged(): void
    {
        self::assertSame('member-1', Protection::actor('member-1'));
        self::assertSame(str_repeat('m', 255), Protection::actor(str_repeat('m', 255)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function actors(): iterable
    {
        yield 'empty' => [''];
        yield 'too long' => [str_repeat('m', 256)];
        yield 'control' => ["member\x01"];
        yield 'delete' => ["member\x7F"];
        yield 'new line at the end' => ["member\n"];
    }

    #[DataProvider('actors')]
    public function testARefusedActorThrows(string $actor): void
    {
        $this->expectException(InvalidProtection::class);
        $this->expectExceptionMessageIsOrContains('A member identifier is empty, longer than 255 bytes or holds a control character.');

        Protection::actor($actor);
    }
}
