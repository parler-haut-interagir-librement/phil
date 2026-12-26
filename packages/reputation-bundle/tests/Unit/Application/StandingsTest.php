<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Tests\Unit\Application;

use DateTimeZone;
use Phil\Reputation\Exception\InvalidReputation;
use Phil\Reputation\RecognitionKind;
use Phil\Reputation\ReputationRules;
use Phil\ReputationBundle\Application\Standings;
use Phil\ReputationBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Standings::class)]
final class StandingsTest extends TestCase
{
    public function testAStandingIsKeptUntilItIsForgottenOrOld(): void
    {
        $world = new World();
        self::assertSame(1, $world->standings->of('ada')->points);

        // The library's own service tells the cache nothing here.
        $world->reputation->recognize('helpful', 'bob', 'ada', 'answer:1');
        self::assertSame(1, $world->standings->of('ada')->points);
        $world->clock->sleep(299);
        self::assertSame(1, $world->standings->of('ada')->points);
        $world->clock->sleep(1);
        self::assertSame(11, $world->standings->of('ada')->points);

        $world->reputation->recognize('helpful', 'cleo', 'ada', 'answer:1');
        $world->standings->forget('bob');
        self::assertSame(11, $world->standings->of('ada')->points);
        $world->standings->forget('ada');
        self::assertSame(21, $world->standings->of('ada')->points);
    }

    /**
     * Midnight in Toronto is five in the morning in UTC, in December.
     */
    public function testWhatIsLeftTodayStartsAgainAtMidnightInTheTimeZoneOfTheRules(): void
    {
        $world = new World(rules: new ReputationRules([new RecognitionKind('helpful', 10)], dailyCap: 30, timezone: new DateTimeZone('America/Toronto')));
        $world->clock->modify('2026-12-27 04:59:00 UTC');
        $world->recognitions->recognize('helpful', 'bob', 'ada', 'answer:1');
        self::assertSame([10, 20], [$world->standings->of('ada')->earnedToday, $world->standings->of('ada')->leftToday]);

        $world->clock->sleep(60);
        self::assertSame([0, 30], [$world->standings->of('ada')->earnedToday, $world->standings->of('ada')->leftToday]);
    }

    public function testNoIdentifierReachesTheKeysOfTheCache(): void
    {
        $world = new World();
        $world->standings->of('ada');

        $keys = array_keys($world->cache->getValues());

        self::assertSame(['phil_reputation.'.hash('sha256', "2026-12-26\0ada")], $keys);
    }

    public function testWithoutACacheTheLedgerIsReadEachTime(): void
    {
        $world = new World();
        $standings = new Standings($world->reputation, $world->clock);
        self::assertSame(1, $standings->of('ada')->points);
        $world->reputation->recognize('helpful', 'bob', 'ada', 'answer:1');
        $standings->forget('ada');
        self::assertSame(11, $standings->of('ada')->points);
    }

    public function testAnAddressIsNoMember(): void
    {
        $this->expectException(InvalidReputation::class);
        new World()->standings->of('ada@example.org');
    }
}
