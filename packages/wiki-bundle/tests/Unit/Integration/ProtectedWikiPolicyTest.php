<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Integration;

use DateTimeImmutable;
use Override;
use Phil\ContentAccess\Entitlement\Grant;
use Phil\ContentAccess\Entitlement\InMemoryEntitlements;
use Phil\ContentAccess\Viewer;
use Phil\PageProtection\Exception\InvalidProtection;
use Phil\PageProtection\Gesture;
use Phil\PageProtection\InMemoryProtectionStore;
use Phil\PageProtection\Level;
use Phil\PageProtection\Levels;
use Phil\PageProtection\Protection;
use Phil\PageProtection\ProtectionDecider;
use Phil\Rules\Condition\Leaf;
use Phil\WikiBundle\Application\Content;
use Phil\WikiBundle\Application\Levels as WikiLevels;
use Phil\WikiBundle\Application\Pages;
use Phil\WikiBundle\Application\WikiAccess;
use Phil\WikiBundle\Domain\Enum\WikiAction;
use Phil\WikiBundle\Domain\Exception\ActionNotAllowed;
use Phil\WikiBundle\Domain\Model\Page;
use Phil\WikiBundle\Infrastructure\Memory\InMemoryWikiRepository;
use Phil\WikiBundle\Integration\PageProtection\MemberViewers;
use Phil\WikiBundle\Integration\PageProtection\ProtectedWikiPolicy;
use Phil\WikiBundle\Integration\PageProtection\WikiViewersInterface;
use Phil\WikiBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\WikiBundle\Tests\Unit\Fixture\RulesPolicy;
use Phil\WikiBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(ProtectedWikiPolicy::class)]
#[CoversClass(MemberViewers::class)]
final class ProtectedWikiPolicyTest extends TestCase
{
    use AssertsThrown;

    private const string PAGE = '01JKP00000000000000000000A';

    private InMemoryProtectionStore $store;

    private RulesPolicy $rules;

    private ProtectedWikiPolicy $policy;

    private Page $page;

    protected function setUp(): void
    {
        $this->store = new InMemoryProtectionStore();
        $this->rules = new RulesPolicy();
        $this->policy = new ProtectedWikiPolicy($this->rules, $this->decider());
        $this->page = new Page(self::PAGE, World::WIKI, 'Algebra', new DateTimeImmutable('2026-12-01 UTC'));
    }

    public function testAPageWithoutProtectionIsTheApplicationsToDecide(): void
    {
        foreach (WikiAction::cases() as $action) {
            self::assertSame($this->rules->allows($action, 'ana', World::WIKI, $this->page), $this->policy->allows($action, 'ana', World::WIKI, $this->page), $action->value);
            self::assertSame($this->rules->allows($action, 'mod', World::WIKI, $this->page), $this->policy->allows($action, 'mod', World::WIKI, $this->page), $action->value);
            self::assertSame($this->rules->allows($action, null, World::WIKI), $this->policy->allows($action, null, World::WIKI), $action->value);
        }
    }

    public function testEachGestureHasItsOwnProtection(): void
    {
        $this->protect(self::PAGE, Gesture::Edit, 'autoconfirmed');

        self::assertFalse($this->policy->allows(WikiAction::Edit, 'ana', World::WIKI, $this->page));
        self::assertFalse($this->policy->allows(WikiAction::EditProtected, 'ana', World::WIKI, $this->page));
        self::assertTrue($this->policy->allows(WikiAction::Edit, 'trusted', World::WIKI, $this->page));
        self::assertTrue($this->policy->allows(WikiAction::Read, 'ana', World::WIKI, $this->page));
        self::assertTrue($this->policy->allows(WikiAction::Read, null, World::WIKI, $this->page));

        $this->protect(self::PAGE, Gesture::Move, 'sysop');
        self::assertFalse($this->policy->allows(WikiAction::Move, 'mod', World::WIKI, $this->page));
        self::assertTrue($this->policy->allows(WikiAction::Delete, 'mod', World::WIKI, $this->page));

        $this->protect(self::PAGE, Gesture::Delete, 'sysop');
        self::assertFalse($this->policy->allows(WikiAction::Delete, 'mod', World::WIKI, $this->page));
        self::assertTrue($this->policy->allows(WikiAction::Protect, 'mod', World::WIKI, $this->page));
    }

    public function testPassingTheProtectionStillAsksThePolicy(): void
    {
        $this->protect(self::PAGE, Gesture::Edit, 'autoconfirmed');
        $this->rules->readers[] = 'trusted';

        self::assertFalse($this->policy->allows(WikiAction::Edit, 'trusted', World::WIKI, $this->page));
    }

    public function testTheViewersGiveTheRolesTheLevelsAskFor(): void
    {
        $this->protect(self::PAGE, Gesture::Move, 'sysop');
        $viewers = new class implements WikiViewersInterface {
            #[Override]
            public function viewerOf(?string $member): Viewer
            {
                return null === $member ? Viewer::anonymous() : Viewer::member($member, 'mod' === $member ? ['admin'] : []);
            }
        };

        self::assertTrue(new ProtectedWikiPolicy($this->rules, $this->decider(), $viewers)->allows(WikiAction::Move, 'mod', World::WIKI, $this->page));
        self::assertFalse(new ProtectedWikiPolicy($this->rules, $this->decider(), $viewers)->allows(WikiAction::Move, 'ana', World::WIKI, $this->page));
        self::assertEquals(Viewer::anonymous(), new MemberViewers()->viewerOf(null));
        self::assertEquals(Viewer::member('ana'), new MemberViewers()->viewerOf('ana'));
    }

    public function testATitleKeptFromCreationRefusesThePageAboutToBeCreated(): void
    {
        $world = new World();
        $access = new WikiAccess(new InMemoryWikiRepository(), new ProtectedWikiPolicy($world->policy, $this->decider()));
        $pages = new Pages($access, new Content(), new WikiLevels(), $world->clock);
        $this->protect(ProtectedWikiPolicy::titleSubject(World::WIKI, 'algebra'), Gesture::Create, 'autoconfirmed');

        self::assertThrown(ActionNotAllowed::class, 'The policy refuses "create"', static fn (): Page => $pages->create(World::WIKI, 'ana', 'Algebra', World::doc('x')));
        self::assertSame('algebra', $pages->create(World::WIKI, 'trusted', 'Algebra', World::doc('x'))->slug());
        self::assertSame('geometry', $pages->create(World::WIKI, 'ana', 'Geometry', World::doc('x'))->slug());
        self::assertSame('algebra', $pages->create('course-2', 'ana', 'Algebra', World::doc('x'))->slug());
    }

    public function testRenamingDoesNotReachATitleKeptFromCreation(): void
    {
        $world = new World();
        $access = new WikiAccess(new InMemoryWikiRepository(), new ProtectedWikiPolicy($world->policy, $this->decider()));
        $pages = new Pages($access, new Content(), new WikiLevels(), $world->clock);
        $this->protect(ProtectedWikiPolicy::titleSubject(World::WIKI, 'algebra'), Gesture::Create, 'sysop');
        $draft = $pages->create(World::WIKI, 'ana', 'Draft', World::doc('x'));

        self::assertThrown(ActionNotAllowed::class, 'The policy refuses "create"', static fn (): Page => $pages->rename($draft->id(), 'mod', 'Algebra'));
        self::assertSame('draft', $pages->rename($draft->id(), 'mod', 'DRAFT')->slug());
        self::assertSame('geometry', $pages->rename($draft->id(), 'mod', 'Geometry')->slug());
        self::assertNull($access->repository->findBySlug(World::WIKI, 'algebra'));
    }

    public function testRenamingAPageWithinItsOwnSlugAsksNoCreation(): void
    {
        $world = new World();
        $access = new WikiAccess(new InMemoryWikiRepository(), new ProtectedWikiPolicy($world->policy, $this->decider()));
        $pages = new Pages($access, new Content(), new WikiLevels(), $world->clock);
        $algebra = $pages->create(World::WIKI, 'ana', 'Algebra', World::doc('x'));
        $this->protect(ProtectedWikiPolicy::titleSubject(World::WIKI, 'algebra'), Gesture::Create, 'sysop');

        self::assertSame('ALGEBRA', $pages->rename($algebra->id(), 'mod', 'ALGEBRA')->title());
    }

    public function testATitleSubjectHoldsTheWikiAndTheSlugOrTheirHashWhenTooLong(): void
    {
        self::assertSame('title:course-1/algebra', ProtectedWikiPolicy::titleSubject('course-1', 'algebra'));
        self::assertSame('title:a/b-c', ProtectedWikiPolicy::titleSubject('a', 'b-c'));

        $wiki = str_repeat('w', 191);
        $fits = str_repeat('s', 249 - 192);
        self::assertSame('title:'.$wiki.'/'.$fits, ProtectedWikiPolicy::titleSubject($wiki, $fits));
        self::assertSame('title:sha256:'.hash('sha256', $wiki.'/'.$fits.'s'), ProtectedWikiPolicy::titleSubject($wiki, $fits.'s'));
        self::assertThrown(InvalidProtection::class, 'control character', static fn (): string => ProtectedWikiPolicy::titleSubject('a', "b\n"));
    }

    private function decider(): ProtectionDecider
    {
        $since = new DateTimeImmutable('2026-01-01 UTC');

        return new ProtectionDecider(
            $this->store,
            new Levels(
                Level::of('autoconfirmed', new Leaf('access.feature', ['feature' => 'trust:2'])),
                Level::of('sysop', new Leaf('access.role', ['roles' => ['admin']])),
            ),
            new InMemoryEntitlements()->with('trusted', new Grant('trust:2', $since))->with('mod', new Grant('trust:2', $since)),
            new MockClock('2026-12-02 10:00:00 UTC'),
        );
    }

    private function protect(string $subject, Gesture $gesture, string $level): void
    {
        $this->store->save(new Protection($subject, $gesture, $level, 'Edit war', 'admin', new DateTimeImmutable('2026-12-01 UTC')));
    }
}
