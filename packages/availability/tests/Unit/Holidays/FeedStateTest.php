<?php

declare(strict_types=1);

namespace Phil\Availability\Tests\Unit\Holidays;

use Phil\Availability\Exception\InvalidFeed;
use Phil\Availability\Holidays\FeedState;
use Phil\Availability\Holidays\Holiday;
use Phil\Availability\Holidays\HolidayFeed;
use Phil\Availability\Tests\Support\Time;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(FeedState::class)]
#[CoversClass(HolidayFeed::class)]
#[CoversClass(InvalidFeed::class)]
final class FeedStateTest extends TestCase
{
    private function state(): FeedState
    {
        return FeedState::of(new HolidayFeed('holidays-ca', 'https://example.com/private-token/holidays.ics'));
    }

    public function testAFeedNeverReadHasNothing(): void
    {
        self::assertSame(
            ['feed' => 'holidays-ca', 'holidays' => [], 'checkedAt' => null, 'succeededAt' => null, 'failure' => null, 'failures' => 0],
            $this->state()->toArray(),
        );
        self::assertFalse($this->state()->isFailing());
    }

    public function testAFailureKeepsTheHolidaysAndASuccessClearsIt(): void
    {
        $holiday = new Holiday('h', 'Holiday', '2027-07-01');
        $read = Time::at('2027-02-01 04:30');
        $failed = $this->state()->succeeded([$holiday], $read)->failed('One.', Time::at('2027-02-02 04:30'))->failed('Two.', Time::at('2027-02-02 05:30'));

        self::assertTrue($failed->isFailing());
        self::assertSame([$holiday], $failed->holidays);
        self::assertSame($read, $failed->succeededAt);
        self::assertEquals(Time::at('2027-02-02 05:30'), $failed->checkedAt);
        self::assertSame('Two.', $failed->failure);
        self::assertSame(2, $failed->failures);

        $again = $failed->succeeded([], Time::at('2027-02-02 06:30'));

        self::assertFalse($again->isFailing());
        self::assertNull($again->failure);
        self::assertSame(0, $again->failures);
        self::assertSame([], $again->holidays);
        self::assertEquals(Time::at('2027-02-02 06:30'), $again->succeededAt);
    }

    public function testAFailureIsKeptAsOneLineOf500Characters(): void
    {
        $state = $this->state()->failed("The\nfeed ".str_repeat('é', 600), Time::at('2027-02-01 04:30'));

        self::assertSame('The feed '.str_repeat('é', 491), $state->failure);
    }

    public function testAStateIsReadBackFromJson(): void
    {
        $state = $this->state()
            ->succeeded([new Holiday('h', 'Fête nationale', '2027-06-24', 2)], Time::at('2027-02-01 04:30'))
            ->failed('Unreachable.', Time::at('2027-02-02 04:30'));
        $json = json_encode($state->toArray(), \JSON_THROW_ON_ERROR);
        $data = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        $back = FeedState::fromArray($data);

        self::assertSame($state->toArray(), $back->toArray());
        self::assertEquals($state->holidays, $back->holidays);
        self::assertEquals($state->checkedAt, $back->checkedAt);
        self::assertStringNotContainsString('private-token', $json);
    }

    public function testTheMostHolidaysAreReadBackInAList(): void
    {
        $holiday = ['key' => 'h', 'name' => 'Holiday', 'day' => '2027-07-01', 'days' => 1];
        $kept = FeedState::fromArray([...$this->state()->toArray(), 'holidays' => array_fill(1, 5000, $holiday)]);

        self::assertCount(5000, $kept->holidays);
        self::assertTrue(array_is_list($kept->holidays));
        self::assertFalse($kept->isFailing());
    }

    /**
     * @param array<string, mixed> $changes
     */
    #[DataProvider('broken')]
    public function testAStateThatDoesNotHoldTogetherIsRefused(array $changes): void
    {
        $data = [...$this->state()->succeeded([new Holiday('h', 'Holiday', '2027-07-01')], Time::at('2027-02-01 04:30'))->toArray(), ...$changes];

        $this->expectException(InvalidFeed::class);
        $this->expectExceptionMessageIsOrContains('The kept state of a feed cannot be read.');

        FeedState::fromArray($data);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function broken(): iterable
    {
        $holiday = ['key' => 'h', 'name' => 'Holiday', 'day' => '2027-07-01', 'days' => 1];

        yield 'no feed' => [['feed' => null]];
        yield 'a feed without a name' => [['feed' => '']];
        yield 'no holidays' => [['holidays' => null]];
        yield 'too many holidays' => [['holidays' => array_fill(0, 5001, $holiday)]];
        yield 'a holiday that is none' => [['holidays' => ['h']]];
        yield 'a holiday without a key' => [['holidays' => [[...$holiday, 'key' => null]]]];
        yield 'a holiday without a name' => [['holidays' => [[...$holiday, 'name' => null]]]];
        yield 'a holiday without a day' => [['holidays' => [[...$holiday, 'day' => null]]]];
        yield 'a holiday with a blank name' => [['holidays' => [[...$holiday, 'name' => '']]]];
        yield 'a day that does not exist' => [['holidays' => [[...$holiday, 'day' => '2027-02-29']]]];
        yield 'a NUL byte in a day' => [['holidays' => [[...$holiday, 'day' => "2027-07-01\0"]]]];
        yield 'days as text' => [['holidays' => [[...$holiday, 'days' => '1']]]];
        yield 'a moment as text' => [['checkedAt' => '2027-02-01']];
        yield 'a last success as text' => [['succeededAt' => '1']];
        yield 'a failure that is no text' => [['failure' => 1]];
        yield 'no number of failures' => [['failures' => null]];
        yield 'fewer failures than none' => [['failures' => -1]];
    }

    public function testAnEmptyArrayIsNoState(): void
    {
        $this->expectException(InvalidFeed::class);

        FeedState::fromArray([]);
    }

    #[DataProvider('feeds')]
    public function testAFeedOutOfBoundsIsRefusedWithoutItsAddress(string $id, string $address): void
    {
        try {
            new HolidayFeed($id, $address);
            self::fail('That feed cannot be.');
        } catch (InvalidFeed $invalidFeed) {
            self::assertStringNotContainsString('private-token', $invalidFeed->getMessage());
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function feeds(): iterable
    {
        yield 'no identifier' => ['', 'https://example.com/private-token'];
        yield 'no address' => ['feed', ''];
        yield 'an address on two lines' => ['feed', "https://example.com/private-token\nHost: other"];
        yield 'an address of 2049 characters' => ['feed', str_pad('https://example.com/private-token', 2049, 'a')];
    }

    public function testAnAddressIs2048CharactersAtMost(): void
    {
        $address = str_pad('https://example.com/', 2048, 'a');

        self::assertSame($address, new HolidayFeed('feed', $address)->address);
    }
}
