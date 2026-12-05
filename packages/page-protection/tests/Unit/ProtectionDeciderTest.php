<?php

declare(strict_types=1);

namespace Phil\PageProtection\Tests\Unit;

use DateTimeImmutable;
use Phil\ContentAccess\Viewer;
use Phil\PageProtection\Exception\InvalidProtection;
use Phil\PageProtection\Gesture;
use Phil\PageProtection\InMemoryInclusions;
use Phil\PageProtection\Level;
use Phil\PageProtection\LevelJudge;
use Phil\PageProtection\Levels;
use Phil\PageProtection\Protection;
use Phil\PageProtection\ProtectionDecider;
use Phil\PageProtection\ProtectionDecision;
use Phil\PageProtection\Tests\Unit\Fixture\Catalogue;
use Phil\PageProtection\Tests\Unit\Fixture\CountingCondition;
use Phil\PageProtection\Tests\Unit\Fixture\CountingEntitlements;
use Phil\PageProtection\Tests\Unit\Fixture\CountingStore;
use Phil\Rules\Condition\Leaf;
use Phil\Rules\Type\ConditionTypes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(ProtectionDecider::class)]
#[CoversClass(LevelJudge::class)]
final class ProtectionDeciderTest extends TestCase
{
    private CountingStore $store;

    private MockClock $clock;

    protected function setUp(): void
    {
        $this->store = new CountingStore();
        $this->clock = new MockClock(new DateTimeImmutable('2026-12-03 12:00:00'));
    }

    public function testAPageWithoutProtectionIsOpenToEveryone(): void
    {
        $decision = $this->decider()->decide('page:1', Gesture::Edit, Viewer::anonymous());

        self::assertEquals(new ProtectionDecision(true), $decision);
        self::assertSame([['page:1']], $this->store->reads);
    }

    public function testASemiProtectionLetsTheTrustedMembersEdit(): void
    {
        $protection = $this->protect('page:1', Gesture::Edit, 'autoconfirmed');
        $decider = $this->decider();

        $allowed = $decider->decide('page:1', Gesture::Edit, Viewer::member('trusted'));
        $denied = $decider->decide('page:1', Gesture::Edit, Viewer::member('newcomer'));

        self::assertTrue($allowed->allowed);
        self::assertSame($protection, $allowed->protection);
        self::assertSame([], $allowed->explanation);
        self::assertFalse($denied->allowed);
        self::assertSame($protection, $denied->protection);
        self::assertSame('access.feature-missing', $denied->explanation[0]->reason ?? null);
    }

    public function testAnonymousVisitorsFailEveryLevel(): void
    {
        $this->protect('page:1', Gesture::Edit, 'autoconfirmed');

        self::assertFalse($this->decider()->decide('page:1', Gesture::Edit, Viewer::anonymous())->allowed);
    }

    public function testEachGestureHasItsOwnProtection(): void
    {
        $this->protect('page:1', Gesture::Move, 'sysop');
        $decider = $this->decider();

        self::assertTrue($decider->decide('page:1', Gesture::Edit, Viewer::member('trusted'))->allowed);
        self::assertFalse($decider->decide('page:1', Gesture::Edit, Viewer::member('trusted'))->isProtected());
        self::assertFalse($decider->decide('page:1', Gesture::Move, Viewer::member('trusted'))->allowed);
        self::assertTrue($decider->decide('page:1', Gesture::Move, Viewer::member('admin', ['admin']))->allowed);
    }

    public function testATitleIsKeptFromCreation(): void
    {
        $this->protect('title:main-page', Gesture::Create, 'sysop');

        self::assertFalse($this->decider()->decide('title:main-page', Gesture::Create, Viewer::member('trusted'))->allowed);
        self::assertTrue($this->decider()->decide('title:other', Gesture::Create, Viewer::member('trusted'))->allowed);
    }

    public function testAProtectionHoldsFromItsStartToItsEnd(): void
    {
        $this->store->save(new Protection('page:1', Gesture::Edit, 'sysop', 'Edit war', 'admin', new DateTimeImmutable('2026-12-03 12:00:00'), new DateTimeImmutable('2026-12-04 12:00:00')));
        $this->store->save(new Protection('page:2', Gesture::Edit, 'sysop', 'Edit war', 'admin', new DateTimeImmutable('2026-12-03 12:00:01')));

        $decider = $this->decider();
        $viewer = Viewer::member('trusted');

        self::assertFalse($decider->decide('page:1', Gesture::Edit, $viewer)->allowed);
        self::assertTrue($decider->decide('page:2', Gesture::Edit, $viewer)->allowed);
        self::assertFalse($decider->decide('page:2', Gesture::Edit, $viewer)->isProtected());

        $this->clock->modify('2026-12-04 12:00:00');

        self::assertTrue($decider->decide('page:1', Gesture::Edit, $viewer)->allowed);
        self::assertFalse($decider->decide('page:1', Gesture::Edit, $viewer)->isProtected());
        self::assertFalse($decider->decide('page:2', Gesture::Edit, $viewer)->allowed);
    }

    public function testTheStrictestProtectionIsShownWhenTheMemberPasses(): void
    {
        $this->protect('template:a', Gesture::Edit, 'autoconfirmed', cascade: true);
        $own = $this->protect('page:1', Gesture::Edit, 'sysop');
        $decision = $this->decider(new InMemoryInclusions()->with('page:1', 'template:a'))->decide('page:1', Gesture::Edit, Viewer::member('admin', ['admin']));

        self::assertTrue($decision->allowed);
        self::assertSame($own, $decision->protection);
        self::assertNull($decision->cascadedFrom('page:1'));
    }

    public function testAnAdministratorMayFailASofterLevelThatAsksForSomethingElse(): void
    {
        $this->protect('page:1', Gesture::Edit, 'sysop');
        $supporters = $this->protect('page:1', Gesture::Move, 'supporter');
        $this->protect('template:a', Gesture::Edit, 'supporter', cascade: true);
        $decider = $this->decider(new InMemoryInclusions()->with('page:1', 'template:a'));

        $edit = $decider->decide('page:1', Gesture::Edit, Viewer::member('admin', ['admin']));

        self::assertFalse($edit->allowed);
        self::assertSame('template:a', $edit->cascadedFrom('page:1'));
        self::assertSame('supporter', $edit->protection?->level);
        self::assertFalse($decider->decide('page:1', Gesture::Move, Viewer::member('admin', ['admin']))->allowed);
        self::assertSame($supporters, $decider->decide('page:1', Gesture::Move, Viewer::member('patron'))->protection);
        self::assertTrue($decider->decide('page:1', Gesture::Edit, Viewer::member('root', ['admin']))->allowed);
    }

    public function testTheStrictestProtectionThatStopsIsShown(): void
    {
        $this->protect('template:a', Gesture::Edit, 'autoconfirmed', cascade: true);
        $strict = $this->protect('template:b', Gesture::Edit, 'sysop', cascade: true);
        $decision = $this->decider(new InMemoryInclusions()->with('page:1', 'template:a', 'template:b'))->decide('page:1', Gesture::Edit, Viewer::member('newcomer'));

        self::assertFalse($decision->allowed);
        self::assertSame($strict, $decision->protection);
        self::assertSame('access.role-missing', $decision->explanation[0]->reason ?? null);
    }

    public function testThePageOwnProtectionComesBeforeACascadeOfTheSameLevel(): void
    {
        $this->protect('template:a', Gesture::Edit, 'sysop', cascade: true);
        $own = $this->protect('page:1', Gesture::Edit, 'sysop');
        $decider = $this->decider(new InMemoryInclusions()->with('page:1', 'template:a'));

        self::assertSame($own, $decider->decide('page:1', Gesture::Edit, Viewer::member('newcomer'))->protection);
        self::assertSame($own, $decider->decide('page:1', Gesture::Edit, Viewer::member('admin', ['admin']))->protection);
    }

    public function testACascadeOfTheSameLevelComesAfterThePageOwnWhicheverIsReadFirst(): void
    {
        $own = $this->protect('page:1', Gesture::Edit, 'sysop');
        $this->protect('template:a', Gesture::Edit, 'sysop', cascade: true);
        $decider = $this->decider(new InMemoryInclusions()->with('page:1', 'template:a'));

        self::assertSame($own, $decider->decide('page:1', Gesture::Edit, Viewer::member('newcomer'))->protection);
    }

    public function testThePageOwnProtectionComesFirstWhenTheStoreGivesItLast(): void
    {
        $this->store = new CountingStore(reversed: true);
        $own = $this->protect('page:1', Gesture::Edit, 'sysop');
        $this->protect('template:a', Gesture::Edit, 'sysop', cascade: true);
        $decider = $this->decider(new InMemoryInclusions()->with('page:1', 'template:a'));

        self::assertSame($own, $decider->decide('page:1', Gesture::Edit, Viewer::member('newcomer'))->protection);
        self::assertSame($own, $decider->decide('page:1', Gesture::Edit, Viewer::member('admin', ['admin']))->protection);
    }

    public function testAProtectionWithoutCascadeStaysOnItsPage(): void
    {
        $this->protect('template:a', Gesture::Edit, 'sysop');
        $decision = $this->decider(new InMemoryInclusions()->with('page:1', 'template:a'))->decide('page:1', Gesture::Edit, Viewer::member('trusted'));

        self::assertTrue($decision->allowed);
        self::assertFalse($decision->isProtected());
    }

    public function testOnlyEditingFollowsTheInclusions(): void
    {
        $this->protect('template:a', Gesture::Edit, 'sysop', cascade: true);
        $this->protect('template:a', Gesture::Move, 'sysop');
        $decider = $this->decider(new InMemoryInclusions()->with('page:1', 'template:a'));

        self::assertTrue($decider->decide('page:1', Gesture::Move, Viewer::member('trusted'))->allowed);
        self::assertSame([['page:1']], $this->store->reads);
    }

    public function testTheCascadeIsReadInOneCallToTheStore(): void
    {
        $this->protect('page:4', Gesture::Edit, 'sysop', cascade: true);
        $inclusions = new InMemoryInclusions()->with('page:1', 'page:2', 'page:3')->with('page:2', 'page:4')->with('page:4', 'page:1');
        $decision = $this->decider($inclusions)->decide('page:1', Gesture::Edit, Viewer::member('trusted'));

        self::assertFalse($decision->allowed);
        self::assertSame('page:4', $decision->cascadedFrom('page:1'));
        self::assertSame([['page:1', 'page:2', 'page:3', 'page:4']], $this->store->reads);
    }

    public function testTheCascadeStopsAfterEightLevels(): void
    {
        $inclusions = new InMemoryInclusions();

        for ($i = 0; $i < 10; ++$i) {
            $inclusions = $inclusions->with('page:'.$i, 'page:'.($i + 1));
        }

        $this->protect('page:8', Gesture::Edit, 'sysop', cascade: true);
        $this->protect('page:9', Gesture::Edit, 'sysop', cascade: true);
        $decider = $this->decider($inclusions);

        self::assertFalse($decider->decide('page:0', Gesture::Edit, Viewer::member('trusted'))->allowed);
        self::assertSame(['page:0', 'page:1', 'page:2', 'page:3', 'page:4', 'page:5', 'page:6', 'page:7', 'page:8'], $this->store->reads[0]);
        self::assertFalse($decider->decide('page:1', Gesture::Edit, Viewer::member('trusted'))->allowed);
        self::assertContains('page:9', $this->store->reads[1]);
    }

    public function testTheCascadeStopsAtTwoHundredFiftySixPages(): void
    {
        $includers = [];

        for ($i = 1; $i <= 300; ++$i) {
            $includers[] = 'page:'.$i;
        }

        $this->protect('page:256', Gesture::Edit, 'sysop', cascade: true);
        $this->protect('page:300', Gesture::Edit, 'sysop', cascade: true);
        $decider = $this->decider(new InMemoryInclusions()->with('page:0', 'page:1', ...$includers));

        self::assertTrue($decider->decide('page:0', Gesture::Edit, Viewer::member('trusted'))->allowed);
        self::assertCount(256, $this->store->reads[0]);
        self::assertSame('page:255', $this->store->reads[0][255]);
    }

    public function testTheCascadeTakesTheLastPlaceButNoMore(): void
    {
        $includers = [];

        for ($i = 1; $i <= 255; ++$i) {
            $includers[] = 'page:'.$i;
        }

        $this->protect('page:255', Gesture::Edit, 'sysop', cascade: true);
        $decider = $this->decider(new InMemoryInclusions()->with('page:0', ...$includers)->with('page:1', 'page:256'));

        self::assertFalse($decider->decide('page:0', Gesture::Edit, Viewer::member('trusted'))->allowed);
        self::assertCount(256, $this->store->reads[0]);
    }

    public function testEachPageIsFollowedOnceInALoop(): void
    {
        $inclusions = new InMemoryInclusions()->with('page:1', 'page:2')->with('page:2', 'page:1', 'page:3')->with('page:3', 'page:2');
        $this->decider($inclusions)->decide('page:1', Gesture::Edit, Viewer::member('trusted'));

        self::assertSame([['page:1', 'page:2', 'page:3']], $this->store->reads);
    }

    public function testALevelThatLeftTheCatalogueRefusesEveryone(): void
    {
        $retired = $this->protect('page:1', Gesture::Edit, 'retired');
        $decision = $this->decider()->decide('page:1', Gesture::Edit, Viewer::member('root', ['admin']));

        self::assertFalse($decision->allowed);
        self::assertSame($retired, $decision->protection);
        self::assertSame([], $decision->explanation);
    }

    public function testALevelThatLeftTheCatalogueIsStricterThanEveryOther(): void
    {
        $this->protect('template:a', Gesture::Edit, 'sysop', cascade: true);
        $retired = $this->protect('page:1', Gesture::Edit, 'retired');
        $decision = $this->decider(new InMemoryInclusions()->with('page:1', 'template:a'))->decide('page:1', Gesture::Edit, Viewer::member('newcomer'));

        self::assertSame($retired, $decision->protection);
    }

    public function testEachLevelIsEvaluatedOncePerDecision(): void
    {
        $counted = new CountingCondition();
        $types = new ConditionTypes($counted);
        $levels = new Levels(
            Level::of('soft', new Leaf('test.counted', ['key' => 'soft']), $types),
            Level::of('hard', new Leaf('test.counted', ['key' => 'hard']), $types),
        );

        foreach (['page:1', 'page:2', 'page:3'] as $page) {
            $this->protect($page, Gesture::Edit, 'soft', cascade: true);
        }

        $this->protect('page:4', Gesture::Edit, 'hard', cascade: true);
        $decider = new ProtectionDecider($this->store, $levels, Catalogue::entitlements(), $this->clock, new InMemoryInclusions()->with('page:1', 'page:2', 'page:3', 'page:4'));

        $decision = $decider->decide('page:1', Gesture::Edit, Viewer::member('trusted'), ['passes' => ['soft', 'hard']]);

        self::assertTrue($decision->allowed);
        self::assertSame('page:4', $decision->protection?->subject);
        self::assertSame(2, $counted->evaluations);
    }

    public function testTheGrantsAreReadOnceAndOnlyWhenARuleAsks(): void
    {
        $entitlements = new CountingEntitlements(Catalogue::entitlements());
        $this->protect('page:1', Gesture::Edit, 'sysop');
        $this->protect('page:2', Gesture::Edit, 'autoconfirmed', cascade: true);
        $this->protect('page:3', Gesture::Edit, 'supporter', cascade: true);
        $decider = new ProtectionDecider($this->store, Catalogue::levels(), $entitlements, $this->clock, new InMemoryInclusions()->with('page:1', 'page:2', 'page:3'));

        self::assertFalse($decider->decide('page:1', Gesture::Edit, Viewer::member('patron'))->allowed);
        self::assertSame(0, $entitlements->reads);
        self::assertTrue($decider->decide('page:1', Gesture::Edit, Viewer::member('root', ['admin']))->allowed);
        self::assertSame(1, $entitlements->reads);
    }

    public function testTheApplicationFactsReachTheRules(): void
    {
        $levels = new Levels(Level::of('editors', new Leaf('fact.equals', ['fact' => 'team', 'value' => 'editors'])));
        $this->protect('page:1', Gesture::Edit, 'editors');
        $decider = new ProtectionDecider($this->store, $levels, Catalogue::entitlements(), $this->clock);

        self::assertTrue($decider->decide('page:1', Gesture::Edit, Viewer::member('trusted'), ['team' => 'editors'])->allowed);
        self::assertFalse($decider->decide('page:1', Gesture::Edit, Viewer::member('trusted'), ['team' => 'readers'])->allowed);
    }

    public function testWithoutInclusionsOnlyThePageIsRead(): void
    {
        $this->decider()->decide('page:1', Gesture::Edit, Viewer::member('trusted'));

        self::assertSame([['page:1']], $this->store->reads);
    }

    public function testASubjectThatIsNotAnIdentifierThrows(): void
    {
        $this->expectException(InvalidProtection::class);

        $this->decider()->decide('', Gesture::Edit, Viewer::member('trusted'));
    }

    private function decider(?InMemoryInclusions $inclusions = null): ProtectionDecider
    {
        return new ProtectionDecider($this->store, Catalogue::levels(), Catalogue::entitlements(), $this->clock, $inclusions);
    }

    private function protect(string $subject, Gesture $gesture, string $level, bool $cascade = false): Protection
    {
        $protection = new Protection($subject, $gesture, $level, 'Edit war', 'admin', new DateTimeImmutable('2026-12-01 00:00:00'), cascade: $cascade);
        $this->store->save($protection);

        return $protection;
    }
}
