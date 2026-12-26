<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Tests\Unit\Application;

use Override;
use Phil\MenuBuilderUi\Application\Contract\DestinationProvider;
use Phil\MenuBuilderUi\Application\DestinationChoices;
use Phil\MenuBuilderUi\Application\Destinations;
use Phil\MenuBuilderUi\Domain\ValueObject\Destination;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Destinations::class)]
#[CoversClass(DestinationChoices::class)]
final class DestinationsTest extends TestCase
{
    public function testEveryProviderIsAskedAndTheFirstOneIsKept(): void
    {
        $destinations = new Destinations([$this->provider('a', 'b'), $this->provider('b', '12')]);
        $choices = $destinations->offer('x', 'fr', 10);

        self::assertSame(['a in x fr 11', 'b in x fr 11', '12 in x fr 11'], array_column($choices->destinations, 'title'));
        self::assertSame(range(0, 2), array_keys($choices->destinations));
        self::assertFalse($choices->hasMore);
        self::assertTrue($choices->has('12'));
        self::assertFalse($choices->has('012'));
    }

    public function testThereIsMoreOnlyPastTheLimit(): void
    {
        $destinations = new Destinations([$this->provider('a', 'b'), $this->provider('b', 'c')]);

        self::assertEquals([['a', 'b', 'c'], false], $this->offered($destinations, 3));
        self::assertEquals([['a', 'b'], true], $this->offered($destinations, 2));
        self::assertEquals([[], false], $this->offered(new Destinations(), 1));
    }

    public function testOnlyWhatWasAskedIsFound(): void
    {
        $destinations = new Destinations([$this->provider('a', 'b'), $this->provider('b', '12')]);
        $found = $destinations->find(['b', '12', 'gone'], null);
        $second = Destination::route('b', 'Second', 'app_second');
        $twice = self::createStub(DestinationProvider::class);
        $twice->method('find')->willReturn([$second]);
        self::assertSame('b of b in fr', new Destinations([$this->provider('b'), $twice])->find(['b'], 'fr')['b']->title);

        self::assertSame(['b', 12], array_keys($found));
        self::assertSame('b of b,12,gone in none', $found['b']->title);
        self::assertSame([], $destinations->find(['12'], 'fr')['b'] ?? []);
    }

    public function testNoProviderIsAskedForNothing(): void
    {
        $provider = $this->createMock(DestinationProvider::class);
        $provider->expects($this->never())->method('find');

        self::assertSame([], new Destinations([$provider])->find([], 'fr'));
    }

    public function testChoicesAreUnderTheirGroupThoseWithoutOneFirst(): void
    {
        $pages = Destination::route('a', 'A', 'app_a', group: 'Pages');
        $alone = Destination::route('b', 'B', 'app_b');
        $others = Destination::route('c', 'C', 'app_c', group: 'Pages');

        self::assertSame(['' => [$alone], 'Pages' => [$pages, $others]], new DestinationChoices([$pages, $alone, $others])->byGroup());
        self::assertSame(['Pages' => [$pages]], new DestinationChoices([$pages])->byGroup());
    }

    /**
     * @return array{list<string>, bool}
     */
    private function offered(Destinations $destinations, int $limit): array
    {
        $choices = $destinations->offer('', 'en', $limit);
        self::assertSame(array_keys(array_column($choices->destinations, 'id')), array_keys($choices->destinations));

        return [array_column($choices->destinations, 'id'), $choices->hasMore];
    }

    private function provider(string ...$ids): DestinationProvider
    {
        return new readonly class(array_values($ids)) implements DestinationProvider {
            /**
             * @param list<string> $ids
             */
            public function __construct(
                private array $ids,
            ) {
            }

            #[Override]
            public function offer(string $search, string $locale, int $limit): iterable
            {
                return array_map(static fn (string $id): Destination => Destination::route($id, \sprintf('%s in %s %s %d', $id, $search, $locale, $limit), 'app_'.$id), $this->ids);
            }

            #[Override]
            public function find(array $ids, ?string $locale): iterable
            {
                return array_map(static fn (string $id): Destination => Destination::route($id, \sprintf('%s of %s in %s', $id, implode(',', $ids), $locale ?? 'none'), 'app_'.$id), $this->ids);
            }
        };
    }
}
