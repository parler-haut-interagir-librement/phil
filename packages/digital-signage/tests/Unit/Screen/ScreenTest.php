<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Tests\Unit\Screen;

use DateTimeZone;
use Phil\DigitalSignage\Exception\InvalidSignage;
use Phil\DigitalSignage\Screen\Screen;
use Phil\DigitalSignage\Screen\Zone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Screen::class)]
#[CoversClass(Zone::class)]
final class ScreenTest extends TestCase
{
    public function testAScreen(): void
    {
        $screen = new Screen('hall', 'Hall', [Zone::Programme, Zone::Clock], ['A', 'B'], 'America/Toronto', 90);

        self::assertSame('America/Toronto', $screen->timeZone->getName());
        self::assertTrue($screen->shows(Zone::Clock));
        self::assertFalse($screen->shows(Zone::OnDuty));
        self::assertSame(60, new Screen('hall', 'Hall', [Zone::Clock])->lookAheadMinutes);
        self::assertSame('UTC', new Screen('hall', 'Hall', [Zone::Clock])->timeZone->getName());
        self::assertSame('Europe/Paris', new Screen('hall', 'Hall', [Zone::Clock], [], new DateTimeZone('Europe/Paris'))->timeZone->getName());
    }

    public function testAnIdentifierIsCheckedOnItsOwn(): void
    {
        Screen::assertId('room-a');

        $this->expectExceptionObject(InvalidSignage::because('A screen identifier has 1 to 64 lowercase letters, digits and dashes, such as hall.'));

        Screen::assertId('Room A');
    }

    public function testTheBoundsOfAScreen(): void
    {
        $id = 'a'.str_repeat('-', 62).'9';
        $screen = new Screen($id, str_repeat('t', 200), Zone::cases(), array_map(static fn (int $i): string => 'Room '.$i, range(1, 50)), 'UTC', 720);

        self::assertSame($id, $screen->id);
        self::assertSame(0, new Screen('0', 'T', [Zone::Clock], [], 'UTC', 0)->lookAheadMinutes);
    }

    /**
     * @return iterable<string, array{callable(): Screen, string}>
     */
    public static function invalidScreens(): iterable
    {
        $id = 'A screen identifier has 1 to 64 lowercase letters, digits and dashes, such as hall.';
        $zones = 'A screen has at least one zone, each once.';
        $rooms = 'A screen follows 50 rooms at most, each named once.';
        $lookAhead = 'A screen looks from 0 to 720 minutes ahead.';

        yield 'no identifier' => [static fn (): Screen => new Screen('', 'T', [Zone::Clock]), $id];
        yield 'an uppercase identifier' => [static fn (): Screen => new Screen('Hall', 'T', [Zone::Clock]), $id];
        yield 'a dash first' => [static fn (): Screen => new Screen('-hall', 'T', [Zone::Clock]), $id];
        yield 'a slash' => [static fn (): Screen => new Screen('hall/a', 'T', [Zone::Clock]), $id];
        yield 'a line end' => [static fn (): Screen => new Screen("hall\n", 'T', [Zone::Clock]), $id];
        yield 'a long identifier' => [static fn (): Screen => new Screen(str_repeat('a', 65), 'T', [Zone::Clock]), $id];
        yield 'no title' => [static fn (): Screen => new Screen('hall', ' ', [Zone::Clock]), 'A screen has a title of 200 characters at most.'];
        yield 'a long title' => [static fn (): Screen => new Screen('hall', str_repeat('t', 201), [Zone::Clock]), 'A screen has a title of 200 characters at most.'];
        yield 'no zone' => [static fn (): Screen => new Screen('hall', 'T', []), $zones];
        yield 'a zone twice' => [static fn (): Screen => new Screen('hall', 'T', [Zone::Clock, Zone::Programme, Zone::Clock]), $zones];
        yield 'too many rooms' => [static fn (): Screen => new Screen('hall', 'T', [Zone::Clock], array_map(static fn (int $i): string => 'Room '.$i, range(0, 50))), $rooms];
        yield 'a room twice' => [static fn (): Screen => new Screen('hall', 'T', [Zone::Clock], ['A', 'A']), $rooms];
        yield 'a room without name' => [static fn (): Screen => new Screen('hall', 'T', [Zone::Clock], ['']), $rooms];
        yield 'looking back' => [static fn (): Screen => new Screen('hall', 'T', [Zone::Clock], [], 'UTC', -1), $lookAhead];
        yield 'looking too far' => [static fn (): Screen => new Screen('hall', 'T', [Zone::Clock], [], 'UTC', 721), $lookAhead];
        yield 'a time zone that is not one' => [static fn (): Screen => new Screen('hall', 'T', [Zone::Clock], [], 'Mars/Olympus'), 'The time zone of a screen is a time zone name, such as America/Toronto.'];
    }

    /**
     * @param callable(): Screen $screen
     */
    #[DataProvider('invalidScreens')]
    public function testAnInvalidScreenIsRefused(callable $screen, string $reason): void
    {
        $this->expectExceptionObject(InvalidSignage::because($reason));

        $screen();
    }
}
