<?php

declare(strict_types=1);

namespace Phil\Heatmaps\Tests\Unit;

use Phil\Heatmaps\Contribution;
use Phil\Heatmaps\ContributionJson;
use Phil\Heatmaps\Exception\InvalidContribution;
use Phil\Heatmaps\Exception\InvalidHeatmapValue;
use Phil\Heatmaps\Point;
use Phil\Heatmaps\ScrollBand;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(ContributionJson::class)]
#[CoversClass(Contribution::class)]
#[CoversClass(InvalidContribution::class)]
#[CoversClass(InvalidHeatmapValue::class)]
final class ContributionJsonTest extends TestCase
{
    public function testAContributionIsReadWithItsClicksAndItsDepth(): void
    {
        $contribution = new ContributionJson()->decode('{"path":"/shop/tea","clicks":[[0.5,0.25],[1,0]],"scroll":0.8}');

        self::assertSame('/shop/tea', $contribution->path);
        self::assertEquals([Point::of(0.5, 0.25), Point::of(1.0, 0.0)], $contribution->clicks);
        self::assertSame(1.0, $contribution->clicks[1]->x);
        self::assertSame(16, $contribution->scroll?->index);
    }

    public function testClicksAndDepthAreOptional(): void
    {
        $contribution = new ContributionJson()->decode('{"path":"/","scroll":null}');

        self::assertSame([], $contribution->clicks);
        self::assertNull($contribution->scroll);
        self::assertSame(0, new ContributionJson()->decode('{"path":"/","scroll":0}')->scroll?->index);
    }

    public function testAContributionIsBoundedInBytes(): void
    {
        $json = '{"path":"/'.str_repeat('a', 9).'"}';
        self::assertSame(\strlen($json), 21);
        self::assertSame('/aaaaaaaaa', new ContributionJson(maxBytes: 21)->decode($json)->path);

        $this->expectExceptionObject(InvalidContribution::because('A contribution is at most 20 bytes; this one is 21.'));

        new ContributionJson(maxBytes: 20)->decode($json);
    }

    public function testAContributionIsBoundedInClicks(): void
    {
        self::assertCount(2, new ContributionJson(maxClicks: 2)->decode('{"path":"/","clicks":[[0,0],[1,1]]}')->clicks);

        $this->expectExceptionObject(InvalidContribution::because('A contribution has at most 1 clicks.'));

        new ContributionJson(maxClicks: 1)->decode('{"path":"/","clicks":[[0,0],[1,1]]}');
    }

    public function testThePathIsBoundedInBytes(): void
    {
        $path = '/'.str_repeat('a', 2_047);
        self::assertSame($path, new ContributionJson()->decode('{"path":"'.$path.'"}')->path);

        $this->expectExceptionObject(InvalidContribution::because('The path of a contribution is at most 2048 bytes.'));

        new ContributionJson()->decode('{"path":"'.$path.'a"}');
    }

    #[TestWith([0, 1])]
    #[TestWith([1, 0])]
    public function testTheLimitsAllowSomething(int $maxBytes, int $maxClicks): void
    {
        $this->expectExceptionObject(InvalidHeatmapValue::because('A contribution is allowed at least one byte and one click.'));

        new ContributionJson($maxBytes, $maxClicks);
    }

    public function testTheSmallestLimitsAreAllowed(): void
    {
        $this->expectExceptionObject(InvalidContribution::because('A contribution is at most 1 bytes; this one is 2.'));

        new ContributionJson(1, 1)->decode('{}');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function notContributions(): iterable
    {
        $object = 'A contribution is a JSON object.';
        $path = 'The path of a contribution is a string that starts with "/".';
        $click = 'A click is a pair of fractions from 0 to 1, [x, y].';
        $scroll = 'The scroll depth of a contribution is a fraction from 0 to 1.';

        yield 'a list' => ['[]', $object];
        yield 'a string' => ['"/"', $object];
        yield 'an unknown field' => ['{"path":"/","visitor":"abc"}', 'A contribution has no field "visitor".'];
        yield 'two unknown fields' => ['{"path":"/","a":1,"b":2}', 'A contribution has no field "a", "b".'];
        yield 'no path' => ['{}', $path];
        yield 'a relative path' => ['{"path":"shop"}', $path];
        yield 'a path that is no string' => ['{"path":1}', $path];
        yield 'clicks that are no list' => ['{"path":"/","clicks":{"a":1}}', 'The clicks of a contribution are a list.'];
        yield 'a click that is no pair' => ['{"path":"/","clicks":[[0.5]]}', $click];
        yield 'a click of three numbers' => ['{"path":"/","clicks":[[0.5,0.5,0.5]]}', $click];
        yield 'a click that is a number' => ['{"path":"/","clicks":[0.5]}', $click];
        yield 'a click past the right edge' => ['{"path":"/","clicks":[[1.5,0.5]]}', $click];
        yield 'a click past the bottom' => ['{"path":"/","clicks":[[0.5,1.5]]}', $click];
        yield 'a click of strings' => ['{"path":"/","clicks":[["0.5","0.5"]]}', $click];
        yield 'a depth past the bottom' => ['{"path":"/","scroll":1.01}', $scroll];
        yield 'a depth that is a string' => ['{"path":"/","scroll":"1"}', $scroll];
        yield 'a depth that is true' => ['{"path":"/","scroll":true}', $scroll];
    }

    #[DataProvider('notContributions')]
    public function testWhatIsNoContributionIsRefused(string $json, string $message): void
    {
        $this->expectExceptionObject(InvalidContribution::because($message));

        new ContributionJson()->decode($json);
    }

    public function testBrokenJsonIsRefused(): void
    {
        $this->expectException(InvalidContribution::class);
        $this->expectExceptionMessageMatches('/^A contribution is a JSON object nested no deeper than its clicks: Syntax error$/');

        new ContributionJson()->decode('{');
    }

    public function testJsonNestedDeeperThanItsClicksIsRefused(): void
    {
        self::assertCount(1, new ContributionJson()->decode('{"path":"/","clicks":[[0,1]]}')->clicks);

        $this->expectException(InvalidContribution::class);
        $this->expectExceptionMessageMatches('/: Maximum stack depth exceeded$/');

        new ContributionJson()->decode('{"path":"/","clicks":[[[0],1]]}');
    }

    public function testADepthIsReadIntoItsBand(): void
    {
        self::assertEquals(ScrollBand::at(20), new ContributionJson()->decode('{"path":"/","scroll":1}')->scroll);
    }
}
