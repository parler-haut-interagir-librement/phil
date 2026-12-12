<?php

declare(strict_types=1);

namespace Phil\Heatmaps\Tests\Unit;

use Phil\Heatmaps\Exception\InvalidHeatmapValue;
use Phil\Heatmaps\ExcludedArea;
use Phil\Heatmaps\HeatmapPlan;
use Phil\Heatmaps\Period\PeriodGranularity;
use Phil\Heatmaps\Point;
use Phil\Heatmaps\SmallNumberThreshold;
use Phil\Heatmaps\Tests\Support\Plans;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Route;

#[CoversClass(HeatmapPlan::class)]
#[CoversClass(InvalidHeatmapValue::class)]
final class HeatmapPlanTest extends TestCase
{
    public function testAPlanMapsMonthlyOnA32By32GridByDefault(): void
    {
        $plan = new HeatmapPlan(Plans::routes(), SmallNumberThreshold::of(5));

        self::assertSame(5, $plan->finestLevel);
        self::assertSame(PeriodGranularity::Month, $plan->granularity);
        self::assertSame([], $plan->excludedAreas);
        self::assertSame(5, $plan->threshold->value);
    }

    #[TestWith([1])]
    #[TestWith([8])]
    public function testTheFinestLevelIsFromOneToEight(int $level): void
    {
        self::assertSame($level, Plans::plan(finestLevel: $level)->finestLevel);
    }

    #[TestWith([0])]
    #[TestWith([9])]
    public function testAFinestLevelOutsideTheGridIsRefused(int $level): void
    {
        $this->expectExceptionObject(InvalidHeatmapValue::because(\sprintf('The finest level of a map is from 1 to 8; %d was given.', $level)));

        Plans::plan(finestLevel: $level);
    }

    public function testAnAreaIsExcludedOnADeclaredRouteOnly(): void
    {
        $this->expectExceptionObject(InvalidHeatmapValue::because('An area is excluded on "cart", which is no declared route.'));

        Plans::plan(excludedAreas: ['home' => [], 'cart' => [ExcludedArea::between(Point::of(0, 0), Point::of(1, 1))]]);
    }

    public function testAPathIsMappedUnderTheNameOfTheDeclaredRouteItMatchesOnly(): void
    {
        $routes = Plans::routes();
        $routes->add('checkout', new Route('/checkout', methods: ['POST']));

        $plan = new HeatmapPlan($routes, SmallNumberThreshold::of(2));

        self::assertSame('home', $plan->routeOf('/'));
        self::assertSame('home', $plan->routeOf('/?utm_source=mail'));
        self::assertSame('home', $plan->routeOf('/#top'));
        self::assertSame('product', $plan->routeOf('/shop/tea'));
        self::assertSame('product', $plan->routeOf('/shop/tea?token=secret#reset'));
        self::assertSame('product', $plan->routeOf('/shop/t%C3%A9'));
        self::assertNull($plan->routeOf('/shop/tea/'));
        self::assertNull($plan->routeOf('/account/alice'));
        self::assertNull($plan->routeOf('/checkout'));
    }

    public function testAClickIsExcludedInAnyAreaOfItsRouteOnly(): void
    {
        $plan = Plans::plan(excludedAreas: ['product' => [
            ExcludedArea::between(Point::of(0, 0), Point::of(0.2, 0.2)),
            ExcludedArea::between(Point::of(0.8, 0.8), Point::of(1, 1)),
        ]]);

        self::assertTrue($plan->excludes('product', Point::of(0.1, 0.1)));
        self::assertTrue($plan->excludes('product', Point::of(0.9, 0.9)));
        self::assertFalse($plan->excludes('product', Point::of(0.5, 0.5)));
        self::assertFalse($plan->excludes('home', Point::of(0.1, 0.1)));
    }
}
