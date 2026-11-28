<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle\Tests\Unit\Application;

use Closure;
use DateTimeImmutable;
use Phil\ContentAccess\Access;
use Phil\ContentAccess\AccessDecider;
use Phil\ContentAccess\AccessPolicy;
use Phil\ContentAccess\Entitlement\Grant;
use Phil\ContentAccess\Entitlement\InMemoryEntitlements;
use Phil\ContentAccess\PreviewCut;
use Phil\ContentAccess\Reason;
use Phil\ContentAccess\Viewer;
use Phil\ContentAccessBundle\Application\ContentAccess;
use Phil\ContentAccessBundle\Application\Contract\ContentFacts;
use Phil\ContentAccessBundle\Application\Contract\ProtectedContent;
use Phil\ContentAccessBundle\Application\Contract\ViewerProvider;
use Phil\ContentAccessBundle\Application\Exception\ConflictingFact;
use Phil\ContentAccessBundle\Tests\Fixtures\Article;
use Phil\ContentAccessBundle\Tests\Fixtures\Policies;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(ContentAccess::class)]
#[CoversClass(ConflictingFact::class)]
final class ContentAccessTest extends TestCase
{
    private MockClock $clock;

    /** @var list<string|null> the viewers the providers were asked about */
    private array $seen = [];

    /** How many times the viewer of the request was asked for. */
    private int $asked = 0;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-11-28 10:00:00 UTC');
    }

    public function testTheViewerOfTheRequestDecidesByDefault(): void
    {
        $access = $this->access(Viewer::member('ada'), new InMemoryEntitlements()->with('ada', new Grant('tier:gold', new DateTimeImmutable('2026-01-01 UTC'))));

        $decision = $access->decide(Policies::feature('tier:gold'));

        self::assertSame(Access::Full, $decision->access);
        self::assertSame(Reason::RulePassed, $decision->reason);
    }

    public function testAnotherViewerMayBeGiven(): void
    {
        $access = $this->access(Viewer::member('ada'), new InMemoryEntitlements()->with('ada', new Grant('tier:gold', new DateTimeImmutable('2026-01-01 UTC'))));

        self::assertSame(Access::Preview, $access->decide(Policies::feature('tier:gold'), [], Viewer::member('bob'))->access);
        self::assertSame(Access::Locked, $access->decide(Policies::feature('tier:gold', false), [], Viewer::anonymous())->access);
    }

    public function testAProtectedContentIsDecidedByItsPolicy(): void
    {
        $access = $this->access(Viewer::anonymous());

        self::assertSame(Access::Full, $access->decide(new Article('a', AccessPolicy::public()))->access);
        self::assertSame(Reason::Anonymous, $access->decide(new Article('a', AccessPolicy::members()))->reason);
    }

    public function testAContentEveryoneReadsAsksNeitherTheViewerNorTheProviders(): void
    {
        $access = $this->access(Viewer::member('ada'), providers: [$this->provider(true, ['lesson.done' => true])]);
        $early = AccessPolicy::members()->withPublicFrom(new DateTimeImmutable('2026-11-28 10:00:00 UTC'));

        self::assertSame(Reason::Public, $access->decide(new Article('a', AccessPolicy::public()))->reason);
        self::assertSame(Reason::EarlyAccessEnded, $access->decide(new Article('a', $early))->reason);
        self::assertSame(0, $this->asked);
        self::assertSame([], $this->seen);

        $this->clock->modify('2026-11-28 09:59:59 UTC');

        self::assertSame(Reason::Member, $access->decide(new Article('a', $early))->reason);
        self::assertSame(1, $this->asked);
        self::assertSame(['ada'], $this->seen);
    }

    public function testTheCallersFactsReachTheRule(): void
    {
        $access = $this->access(Viewer::member('ada'));

        self::assertSame(Access::Hidden, $access->decide(Policies::fact('lesson.done'))->access);
        self::assertSame(Access::Full, $access->decide(Policies::fact('lesson.done'), ['lesson.done' => true])->access);
        self::assertSame(Access::Full, $access->decide(new Article('a', Policies::fact('lesson.done')), ['lesson.done' => true])->access);
    }

    public function testTheProvidersThatSupportTheContentGiveTheirFacts(): void
    {
        $providers = [
            $this->provider(false, ['lesson.done' => true]),
            $this->provider(true, ['lesson.done' => static fn (): bool => true]),
        ];
        $access = $this->access(Viewer::member('ada'), providers: $providers);

        self::assertSame(Access::Full, $access->decide(new Article('a', Policies::fact('lesson.done')))->access);
        self::assertSame(['ada'], $this->seen);
    }

    public function testAPolicyAloneAsksNoProvider(): void
    {
        $access = $this->access(Viewer::member('ada'), providers: [$this->provider(true, ['lesson.done' => true])]);

        self::assertSame(Access::Hidden, $access->decide(Policies::fact('lesson.done'))->access);
        self::assertSame([], $this->seen);
    }

    public function testTheFactsOfSeveralProvidersAddUp(): void
    {
        $providers = [$this->provider(true, ['a' => 1]), $this->provider(true, ['lesson.done' => true])];
        $access = $this->access(Viewer::member('ada'), providers: $providers);

        self::assertSame(Access::Full, $access->decide(new Article('a', Policies::fact('lesson.done')), ['b' => 2])->access);
        self::assertSame(['ada', 'ada'], $this->seen);
    }

    public function testAFactGivenByTheCallerAndAProviderIsRefused(): void
    {
        $access = $this->access(Viewer::member('ada'), providers: [$this->provider(true, ['lesson.done' => true])]);

        $this->expectException(ConflictingFact::class);
        $this->expectExceptionMessageIsOrContains('The fact "lesson.done" is given twice for one decision.');

        $access->decide(new Article('a', Policies::fact('lesson.done')), ['lesson.done' => false]);
    }

    public function testAFactGivenByTwoProvidersIsRefused(): void
    {
        $providers = [$this->provider(true, ['lesson.done' => true]), $this->provider(true, ['lesson.done' => true])];

        $this->expectException(ConflictingFact::class);

        $this->access(Viewer::member('ada'), providers: $providers)->decide(new Article('a', Policies::fact('lesson.done')));
    }

    public function testTheVisibleBlocksFollowTheDecisionAndTheConfiguredCut(): void
    {
        $access = $this->access(Viewer::anonymous(), cut: new PreviewCut('paywall'));
        $blocks = [['type' => 'paragraph', 'data' => ['text' => 'Free']], ['type' => 'paywall'], ['type' => 'paragraph', 'data' => ['text' => 'Paid']]];

        self::assertSame([$blocks[0]], $access->visibleBlocks($access->decide(Policies::feature('tier:gold')), $blocks));
        self::assertSame([$blocks[0], $blocks[2]], $access->visibleBlocks($access->decide(AccessPolicy::public()), $blocks));
    }

    public function testTheStructuredDataNameTheConfiguredSelectorAtTheClocksInstant(): void
    {
        $access = $this->access(Viewer::member('ada'), selector: '.paid');
        $policy = Policies::feature('tier:gold')->withPublicFrom(new DateTimeImmutable('2026-12-01 00:00:00 UTC'));

        self::assertSame(
            ['isAccessibleForFree' => false, 'hasPart' => [['@type' => 'WebPageElement', 'isAccessibleForFree' => false, 'cssSelector' => '.paid']]],
            $access->structuredData(new Article('a', $policy)),
        );

        $this->clock->modify('2026-12-01 00:00:00 UTC');

        self::assertSame(['isAccessibleForFree' => true], $access->structuredData($policy));
    }

    public function testTheDefaultSelectorIsReserved(): void
    {
        $access = new ContentAccess(new AccessDecider(new InMemoryEntitlements(), $this->clock), $this->viewers(Viewer::anonymous()), new PreviewCut(), $this->clock);

        self::assertSame('.reserved', $access->structuredData(AccessPolicy::members())['hasPart'][0]['cssSelector'] ?? null);
        self::assertSame(Access::Locked, $access->decide(new Article('a', AccessPolicy::members()))->access);
    }

    /**
     * @param list<ContentFacts> $providers
     */
    private function access(Viewer $viewer, ?InMemoryEntitlements $entitlements = null, array $providers = [], ?PreviewCut $cut = null, string $selector = '.reserved'): ContentAccess
    {
        return new ContentAccess(
            new AccessDecider($entitlements ?? new InMemoryEntitlements(), $this->clock),
            $this->viewers($viewer),
            $cut ?? new PreviewCut(),
            $this->clock,
            $providers,
            $selector,
        );
    }

    private function viewers(Viewer $viewer): ViewerProvider
    {
        return new class($viewer, $this->asked) implements ViewerProvider {
            public function __construct(private readonly Viewer $viewer, private int &$asked)
            {
            }

            public function current(): Viewer
            {
                ++$this->asked;

                return $this->viewer;
            }
        };
    }

    /**
     * @param array<string, mixed> $facts
     */
    private function provider(bool $supports, array $facts): ContentFacts
    {
        $record = function (?string $viewer): void {
            $this->seen[] = $viewer;
        };

        return new readonly class($supports, $facts, $record) implements ContentFacts {
            /**
             * @param array<string, mixed>   $facts
             * @param Closure(?string): void $record
             */
            public function __construct(private bool $supports, private array $facts, private Closure $record)
            {
            }

            public function supports(ProtectedContent $content): bool
            {
                return $this->supports;
            }

            public function factsFor(ProtectedContent $content, Viewer $viewer): array
            {
                ($this->record)($viewer->id);

                return $this->facts;
            }
        };
    }
}
