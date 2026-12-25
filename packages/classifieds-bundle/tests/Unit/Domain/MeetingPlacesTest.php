<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Unit\Domain;

use Phil\ClassifiedsBundle\Domain\Exception\AdProblem;
use Phil\ClassifiedsBundle\Domain\Exception\InvalidMeetingPlace;
use Phil\ClassifiedsBundle\Domain\Place\MeetingPlace;
use Phil\ClassifiedsBundle\Domain\Place\MeetingPlaces;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\AssertsRefusal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @phpstan-import-type PlaceConfig from MeetingPlaces
 */
#[CoversClass(MeetingPlace::class)]
#[CoversClass(MeetingPlaces::class)]
#[CoversClass(InvalidMeetingPlace::class)]
final class MeetingPlacesTest extends TestCase
{
    use AssertsRefusal;

    public function testAPlaceAtItsBounds(): void
    {
        $place = MeetingPlace::of(str_repeat('a', 40), str_repeat('é', 120), str_repeat('é', 200), true, str_repeat('é', 500), 'https://city.example/zone');

        self::assertSame(
            [str_repeat('a', 40), 120, 200, true, 500, 'https://city.example/zone'],
            [$place->key, mb_strlen($place->label), mb_strlen($place->address), $place->neutralZone, mb_strlen((string) $place->note), $place->link],
        );
        self::assertSame([false, null, null], [MeetingPlace::of('a', 'A', 'B')->neutralZone, MeetingPlace::of('a', 'A', 'B')->note, MeetingPlace::of('a', 'A', 'B')->link]);
    }

    /**
     * @param array{string, string, string, 3?: string|null, 4?: string|null} $place
     */
    #[DataProvider('refused')]
    public function testAPlaceOutOfBoundsIsRefused(array $place): void
    {
        $this->expectException(InvalidMeetingPlace::class);

        MeetingPlace::of($place[0], $place[1], $place[2], false, $place[3] ?? null, $place[4] ?? null);
    }

    /**
     * @return iterable<string, array{array{string, string, string, 3?: string|null, 4?: string|null}}>
     */
    public static function refused(): iterable
    {
        yield 'a long key' => [[str_repeat('a', 41), 'Label', 'Address']];

        yield 'a key with a capital' => [['Library', 'Label', 'Address']];

        yield 'an empty label' => [['library', ' ', 'Address']];

        yield 'a long label' => [['library', str_repeat('a', 121), 'Address']];

        yield 'an empty address' => [['library', 'Label', '']];

        yield 'a long address' => [['library', 'Label', str_repeat('a', 201)]];

        yield 'an address read from right to left' => [['library', 'Label', "1 Main\u{202E} Street"]];

        yield 'an empty note' => [['library', 'Label', 'Address', '']];

        yield 'a long note' => [['library', 'Label', 'Address', str_repeat('a', 501)]];

        yield 'a link that is not https' => [['library', 'Label', 'Address', null, 'http://city.example/']];

        yield 'a script' => [['library', 'Label', 'Address', null, 'javascript:alert(1)']];

        yield 'a link without host' => [['library', 'Label', 'Address', null, 'https://']];
    }

    public function testTheSiteProposesAtMostOneHundredPlaces(): void
    {
        $config = [];

        foreach (range(1, 101) as $number) {
            $config['p'.$number] = $this->config();
        }

        self::assertCount(100, MeetingPlaces::create(\array_slice($config, 0, 100))->all());
        $this->expectException(InvalidMeetingPlace::class);
        MeetingPlaces::create($config);
    }

    public function testThePlacesOfTheConfiguration(): void
    {
        $places = MeetingPlaces::create([
            'station' => ['label' => 'Police station', 'address' => '1 Main Street', 'neutral_zone' => true, 'note' => 'Open day and night', 'link' => 'https://city.example/zone'],
            'library' => $this->config(),
        ]);

        self::assertEquals([
            MeetingPlace::of('station', 'Police station', '1 Main Street', true, 'Open day and night', 'https://city.example/zone'),
            MeetingPlace::of('library', 'library', 'Address'),
        ], $places->all());
        $this->expectException(InvalidMeetingPlace::class);
        MeetingPlaces::create([3 => $this->config()]);
    }

    public function testAnAuthorChoosesUpToFivePlaces(): void
    {
        $places = MeetingPlaces::create(array_fill_keys(['a', 'b', 'c', 'd', 'e', 'f'], $this->config()));

        self::assertSame([], $places->choose([]));
        self::assertSame(['a', 'c', 'e'], $places->choose(['e', 'a', 'c', 'a']));
        self::assertSame(['a', 'b', 'c', 'd', 'e'], $places->choose(['e', 'd', 'c', 'b', 'a']));
        self::assertProblem(AdProblem::InvalidMeetingPlace, static fn (): array => $places->choose(['a', 'b', 'c', 'd', 'e', 'f']));
        self::assertProblem(AdProblem::InvalidMeetingPlace, static fn (): array => $places->choose(['a', 'gone']));
    }

    public function testAPlaceTheSiteNoLongerProposesIsLeftOut(): void
    {
        $places = MeetingPlaces::create(array_fill_keys(['a', 'b'], $this->config()));

        self::assertSame(['a', 'b'], array_map(static fn (MeetingPlace $place): string => $place->key, $places->among(['b', 'gone', 'a'])));
        self::assertSame(['b'], array_map(static fn (MeetingPlace $place): string => $place->key, $places->among(['b'])));
    }

    /**
     * @return PlaceConfig
     */
    private function config(): array
    {
        return ['label' => null, 'address' => 'Address', 'neutral_zone' => false, 'note' => null, 'link' => null];
    }
}
