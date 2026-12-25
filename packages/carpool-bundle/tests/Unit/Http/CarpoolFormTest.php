<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Unit\Http;

use DateTimeZone;
use Phil\CarpoolBundle\Domain\Enum\Direction;
use Phil\CarpoolBundle\Domain\Enum\Refusal;
use Phil\CarpoolBundle\Domain\Enum\RideFeature;
use Phil\CarpoolBundle\Domain\Model\Area;
use Phil\CarpoolBundle\Domain\Model\Ride;
use Phil\CarpoolBundle\Domain\ValueObject\RideOffer;
use Phil\CarpoolBundle\Infrastructure\Http\CarpoolForm;
use Phil\CarpoolBundle\Tests\Unit\Fixture\AssertsRefusal;
use Phil\CarpoolBundle\Tests\Unit\Fixture\World;
use Phil\Money\Currency;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\InputBag;

#[CoversClass(CarpoolForm::class)]
final class CarpoolFormTest extends TestCase
{
    use AssertsRefusal;

    private const array TYPED = ['departs_at' => '2027-04-10T06:30', 'meeting_point' => 'Here', 'seats' => '3', 'kilometers' => '140', 'contribution' => '10'];

    /**
     * @param array<string, mixed> $fields
     */
    private static function read(array $fields, bool $back = false, string $timezone = 'America/Toronto', string $currency = 'CAD'): RideOffer
    {
        return CarpoolForm::offer(new InputBag($fields + self::TYPED), new Area('Rosemont'), new DateTimeZone($timezone), Currency::of($currency), $back);
    }

    public function testTheTimeIsThatOfTheEvent(): void
    {
        self::assertSame('2027-04-10 06:30 -04:00', self::read([])->departsAt->format('Y-m-d H:i P'));
        self::assertSame('2027-04-10 06:30 +02:00', self::read([], timezone: 'Europe/Paris')->departsAt->format('Y-m-d H:i P'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedMoments(): iterable
    {
        yield 'nothing' => [''];
        yield 'a day alone' => ['2027-04-10'];
        yield 'a day that does not exist' => ['2027-02-30T06:30'];
        yield 'an hour the clocks skip' => ['2027-03-14T02:30'];
        yield 'seconds' => ['2027-04-10T06:30:15'];
        yield 'a null byte' => ["2027-04-10T06:3\0"];
        yield 'a word' => ['tomorrow'];
    }

    #[DataProvider('refusedMoments')]
    public function testAMomentIsRefused(string $typed): void
    {
        self::assertRefused(Refusal::Moment, static fn (): RideOffer => self::read(['departs_at' => $typed]));
    }

    public function testAnHourThatHappensTwiceIsTheFirst(): void
    {
        self::assertSame('2027-11-07 01:30 -04:00', self::read(['departs_at' => '2027-11-07T01:30'])->departsAt->format('Y-m-d H:i P'));
    }

    public function testTheAmountIsTypedWithAPointOrAComma(): void
    {
        foreach (['7.5' => '7.50', ' 7,50 ' => '7.50', '' => '0.00', '  ' => '0.00', '0' => '0.00', '000000007.50' => '7.50'] as $typed => $amount) {
            self::assertSame($amount, self::read(['contribution' => (string) $typed])->contribution->toDecimal());
        }

        foreach (['7.505', '1e3', 'ten', '-1', '0000000007.50'] as $typed) {
            self::assertRefused(Refusal::Amount, static fn (): RideOffer => self::read(['contribution' => $typed]));
        }

        self::assertRefused(Refusal::Amount, static fn (): RideOffer => self::read(['contribution' => '7.5'], currency: 'JPY'));
    }

    public function testANumberIsWhole(): void
    {
        self::assertSame([3, 7, 999999], [CarpoolForm::number(' 3 '), CarpoolForm::number('007'), CarpoolForm::number('999999')]);

        foreach (['', '3.0', '-3', '+3', 'three', '1234567', '3a', "3\n4"] as $typed) {
            self::assertRefused(Refusal::Number, static fn (): int => CarpoolForm::number($typed));
        }
    }

    public function testADirection(): void
    {
        self::assertSame(Direction::FromEvent, CarpoolForm::direction('from_event'));
        self::assertRefused(Refusal::Choice, static fn (): Direction => CarpoolForm::direction('both'));
    }

    public function testTheWayBackHasItsOwnTimeAndMeetingPoint(): void
    {
        $back = self::read(['return_departs_at' => '2027-04-11T18:30', 'return_meeting_point' => 'There'], back: true);

        self::assertSame(['2027-04-11 18:30', 'There', 3, 140], [$back->departsAt->format('Y-m-d H:i'), $back->meetingPoint, $back->seats, $back->kilometers]);
    }

    public function testAFeatureInventedIsLeftOut(): void
    {
        self::assertSame([RideFeature::Pets, RideFeature::SmokeFree], self::read(['features' => ['rocket', 'pets', ['nested'], 'smoke_free']])->features);
        self::assertSame(['pets'], CarpoolForm::posted(new InputBag(['features' => ['rocket', 'pets']]))['features']);
    }

    public function testWhatWasTypedFillsTheFormAgain(): void
    {
        self::assertSame(
            ['way' => 'both', 'departs_at' => 'soon', 'area' => ' <b> ', 'meeting_point' => '', 'seats' => 'x', 'kilometers' => '', 'contribution' => '', 'return_departs_at' => '', 'return_meeting_point' => '', 'direction' => '', 'features' => []],
            CarpoolForm::posted(new InputBag(['way' => 'both', 'departs_at' => 'soon', 'area' => ' <b> ', 'seats' => 'x', 'other' => 'left out'])),
        );
    }

    public function testARideFillsItsForm(): void
    {
        $ride = static fn (string $contribution): Ride => new Ride('01963a1e-0000-7000-8000-000000000001', 'spring', Direction::ToEvent, 'driver', new RideOffer(World::at('2027-04-10 06:30'), new Area('Rosemont'), 'Here', 3, 140, World::dollars($contribution), [RideFeature::Pets]), World::at('2027-03-20'));
        $toronto = new DateTimeZone('America/Toronto');

        self::assertSame(['departs_at' => '2027-04-10T06:30', 'area' => 'Rosemont', 'meeting_point' => 'Here', 'seats' => '3', 'kilometers' => '140', 'contribution' => '10.00', 'features' => ['pets']], CarpoolForm::of($ride('10'), $toronto));
        self::assertSame('', CarpoolForm::of($ride('0'), $toronto)['contribution']);
    }
}
