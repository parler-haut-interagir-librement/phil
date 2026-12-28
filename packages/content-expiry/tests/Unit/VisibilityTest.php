<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit;

use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentExpiry\Record\ExpiryRecord;
use Phil\ContentExpiry\State\Audience;
use Phil\ContentExpiry\State\VisibilityMoment;
use Phil\ContentExpiry\Tests\Unit\Fixture\World;
use Phil\ContentExpiry\Visibility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Visibility::class)]
#[CoversClass(VisibilityMoment::class)]
final class VisibilityTest extends TestCase
{
    public function testAnEmbargoHoldsToTheSecondForThePublicOnly(): void
    {
        $world = new World();
        $page = World::page();
        $world->store->save(new ExpiryRecord($page, visibleFrom: World::at('2027-03-01 12:00:01')));

        self::assertFalse($world->visibility->isVisible($page));
        self::assertTrue($world->visibility->isVisible($page, Audience::Drafts));
        $world->clock->sleep(0.75);
        self::assertTrue($world->visibility->isVisible($page));
        self::assertFalse($world->visibility->isVisible($page, at: World::at('2027-03-01 12:00:00')));
        self::assertTrue($world->visibility->isVisible(World::page('fr')));
    }

    /**
     * An action the application took away hides what someone meant to take away, instead of failing on the page.
     */
    #[TestWith(['mark', true])]
    #[TestWith(['move', true])]
    #[TestWith(['unpublish', false])]
    #[TestWith(['no_longer_offered', false])]
    public function testAnExpiryHidesAsItsActionDoes(string $action, bool $visible): void
    {
        $world = new World();
        $page = World::page();
        $world->store->save(new ExpiryRecord($page, expiresAt: World::at('2027-03-01 12:00:00'), action: $action));

        self::assertSame($visible, $world->visibility->isVisible($page));
        self::assertTrue($world->visibility->isVisible($page, at: World::at('2027-03-01 11:59:59')));
        self::assertTrue($world->visibility->isVisible($page, Audience::Drafts));
    }

    public function testAnExpiryWithoutAnActionHidesNothing(): void
    {
        $world = new World();
        $world->store->save(new ExpiryRecord(World::page(), expiresAt: World::at('2027-03-01 12:00:00')));

        self::assertTrue($world->visibility->isVisible(World::page()));
    }

    public function testEachDateIsPreviewedASecondBeforeAndAtTheDate(): void
    {
        $world = new World();
        $page = World::page();
        self::assertSame([], $world->visibility->preview($page));

        $record = $world->store->save(new ExpiryRecord($page));
        self::assertSame([], $world->visibility->preview($page));

        $record = $world->store->save($record->embargoedUntil(World::at('2027-04-01')));
        self::assertSame([
            ['preview.embargo_before', '2027-03-31 23:59:59', false],
            ['preview.embargo_after', '2027-04-01 00:00:00', true],
        ], $this->preview($world, $page));

        $world->store->save($record->expiring(World::at('2027-05-01'), 'unpublish', null));
        self::assertSame([
            ['preview.embargo_before', '2027-03-31 23:59:59', false],
            ['preview.embargo_after', '2027-04-01 00:00:00', true],
            ['preview.expiry_before', '2027-04-30 23:59:59', true],
            ['preview.expiry_after', '2027-05-01 00:00:00', false],
        ], $this->preview($world, $page));
    }

    /**
     * @return list<array{string, string, bool}>
     */
    private function preview(World $world, Publication $page): array
    {
        return array_map(static fn (VisibilityMoment $moment): array => [$moment->translationKey(), $moment->at->format('Y-m-d H:i:s'), $moment->isVisible], $world->visibility->preview($page));
    }
}
