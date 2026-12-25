<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Tests\Unit\Application;

use Phil\ElectionsBundle\Application\ElectionMaintenance;
use Phil\ElectionsBundle\Domain\Exception\InvalidElection;
use Phil\ElectionsBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\ElectionsBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ElectionMaintenance::class)]
final class ElectionMaintenanceTest extends TestCase
{
    use AssertsThrown;

    public function testAnErasedMemberIsForgotten(): void
    {
        $world = new World();
        $election = $world->nominating();
        $candidacy = $world->candidacies->stand('ann', $election->id(), 'Ann', 'My statement.');
        $world->candidacies->answer('ann', $candidacy->id(), ['To help.']);

        self::assertSame(1, $world->maintenance->forget('ann'));
        self::assertSame(1, $world->maintenance->forget('boss'));
        self::assertSame(0, $world->maintenance->forget('nobody'));

        $forgotten = $world->store->candidacy($candidacy->id());

        self::assertSame('deleted-member-'.$candidacy->id(), $forgotten?->member());
        self::assertSame('Former member', $forgotten->name());
        self::assertNull($forgotten->statement());
        self::assertSame([], $forgotten->answers());
        self::assertSame('deleted-member', $world->store->find($election->id())?->createdBy());
    }

    public function testTheStandInIsConfigured(): void
    {
        $world = new World();
        $election = $world->nominating();
        $candidacy = $world->candidacies->stand('ann', $election->id(), 'Ann');

        new ElectionMaintenance($world->desk, 'ghost', 'A ghost')->forget('ann');

        $forgotten = $world->store->candidacy($candidacy->id());

        self::assertSame('ghost-'.$candidacy->id(), $forgotten?->member());
        self::assertSame('A ghost', $forgotten->name());
        self::assertThrown(InvalidElection::class, null, static fn (): int => new ElectionMaintenance($world->desk, 'a@b')->forget('ann'));
        self::assertThrown(InvalidElection::class, null, static fn (): int => new ElectionMaintenance($world->desk, 'ghost', '')->forget('ann'));
        self::assertThrown(InvalidElection::class, null, static fn (): int => $world->maintenance->forget(''));
    }
}
