<?php

declare(strict_types=1);

namespace Phil\UserBlocks\Tests\Unit;

use DateTimeImmutable;
use Phil\UserBlocks\Content;
use Phil\UserBlocks\Context;
use Phil\UserBlocks\FilterAction;
use Phil\UserBlocks\FilterDefinition;
use Phil\UserBlocks\HiddenBecause;
use Phil\UserBlocks\Keyword;
use Phil\UserBlocks\KeywordFilter;
use Phil\UserBlocks\Restriction;
use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\Target;
use Phil\UserBlocks\Verdict;
use Phil\UserBlocks\ViewerFilter;
use Phil\UserBlocks\Visibility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(ViewerFilter::class)]
#[CoversClass(Verdict::class)]
final class ViewerFilterTest extends TestCase
{
    private const string NOW = '2026-12-02 10:00:00';

    public function testNoMeasureShowsEverything(): void
    {
        $filter = $this->compile([], []);

        self::assertTrue($filter->isEmpty());
        self::assertSame('ada', $filter->viewer);
        self::assertTrue($filter->decide(new Content('bob', 'anything'), Context::Feed)->isShown());
        self::assertTrue($filter->notifies(new Content('bob', 'anything')));
    }

    #[TestWith([RestrictionLevel::Mute, Visibility::Show, false])]
    #[TestWith([RestrictionLevel::Ignore, Visibility::Hide, false])]
    #[TestWith([RestrictionLevel::Block, Visibility::Hide, false])]
    public function testAMeasureOnTheAuthor(RestrictionLevel $level, Visibility $visibility, bool $notified): void
    {
        $filter = $this->compile([$this->restriction(Target::member('bob'), $level)], []);
        $content = new Content('bob', 'hello');
        $verdict = $filter->decide($content, Context::Discussion);

        self::assertFalse($filter->isEmpty());
        self::assertSame($visibility, $verdict->visibility);
        self::assertSame(Visibility::Hide === $visibility ? HiddenBecause::Member : null, $verdict->because);
        self::assertSame([], $verdict->filters);
        self::assertSame($notified, $filter->notifies($content));
        self::assertTrue($filter->decide(new Content('cyd', 'hello'), Context::Discussion)->isShown());
        self::assertTrue($filter->notifies(new Content('cyd', 'hello')));
    }

    #[TestWith([RestrictionLevel::Mute, Visibility::Show])]
    #[TestWith([RestrictionLevel::Ignore, Visibility::Hide])]
    public function testAMeasureOnAGroupOfTheContent(RestrictionLevel $level, Visibility $visibility): void
    {
        $filter = $this->compile([$this->restriction(Target::group('memes'), $level)], []);
        $content = new Content('bob', 'hello', ['general', 'memes']);
        $verdict = $filter->decide($content, Context::Feed);

        self::assertFalse($filter->isEmpty());
        self::assertSame($visibility, $verdict->visibility);
        self::assertSame(Visibility::Hide === $visibility ? HiddenBecause::Group : null, $verdict->because);
        self::assertFalse($filter->notifies($content));
        self::assertTrue($filter->notifies(new Content('bob', 'hello', ['general'])));
    }

    /**
     * @return iterable<string, array{string, list<string>, bool}>
     */
    public static function domains(): iterable
    {
        yield 'the domain itself' => ['example.com', ['example.com'], true];
        yield 'a host under it' => ['example.com', ['news.example.com'], true];
        yield 'a host two labels under it' => ['example.com', ['a.b.example.com'], true];
        yield 'a domain that ends the same' => ['example.com', ['badexample.com'], false];
        yield 'the domain above it' => ['news.example.com', ['example.com'], false];
        yield 'a top-level domain' => ['zip', ['files.example.zip'], true];
        yield 'the second domain of the content' => ['example.com', ['other.org', 'cdn.example.com'], true];
        yield 'no domain' => ['example.com', [], false];
    }

    /**
     * @param list<string> $domains
     */
    #[DataProvider('domains')]
    public function testADomainCountsForEveryHostUnderIt(string $ignored, array $domains, bool $hidden): void
    {
        $filter = $this->compile([$this->restriction(Target::domain($ignored), RestrictionLevel::Ignore)], []);
        $content = new Content('bob', 'see this', [], $domains);
        $verdict = $filter->decide($content, Context::Feed);

        self::assertSame($hidden, $verdict->isHidden());
        self::assertSame($hidden ? HiddenBecause::Domain : null, $verdict->because);
        self::assertSame(!$hidden, $filter->notifies($content));
    }

    public function testAMutedDomainSilencesWithoutHiding(): void
    {
        $filter = $this->compile([$this->restriction(Target::domain('example.com'), RestrictionLevel::Mute)], []);
        $content = new Content('bob', 'see this', [], ['news.example.com']);

        self::assertTrue($filter->decide($content, Context::Feed)->isShown());
        self::assertFalse($filter->notifies($content));
    }

    public function testTheAuthorIsJudgedBeforeTheGroupAndTheGroupBeforeTheDomain(): void
    {
        $filter = $this->compile([
            $this->restriction(Target::domain('example.com'), RestrictionLevel::Ignore),
            $this->restriction(Target::group('memes'), RestrictionLevel::Ignore),
            $this->restriction(Target::member('bob'), RestrictionLevel::Ignore),
        ], [$this->filter('Spoilers', FilterAction::Hide, [Context::Feed])]);

        self::assertSame(HiddenBecause::Member, $filter->decide(new Content('bob', 'spoiler', ['memes'], ['example.com']), Context::Feed)->because);
        self::assertSame(HiddenBecause::Group, $filter->decide(new Content('cyd', 'spoiler', ['memes'], ['example.com']), Context::Feed)->because);
        self::assertSame(HiddenBecause::Domain, $filter->decide(new Content('cyd', 'spoiler', [], ['example.com']), Context::Feed)->because);
        self::assertSame(HiddenBecause::Keyword, $filter->decide(new Content('cyd', 'spoiler'), Context::Feed)->because);
    }

    public function testAMutedAuthorStillPassesTheHidingMeasuresOnItsGroup(): void
    {
        $filter = $this->compile([
            $this->restriction(Target::member('bob'), RestrictionLevel::Mute),
            $this->restriction(Target::group('memes'), RestrictionLevel::Ignore),
            $this->restriction(Target::domain('example.com'), RestrictionLevel::Ignore),
        ], []);

        self::assertSame(HiddenBecause::Group, $filter->decide(new Content('bob', 'x', ['general', 'memes']), Context::Feed)->because);
        self::assertSame(HiddenBecause::Domain, $filter->decide(new Content('bob', 'x', [], ['example.com']), Context::Feed)->because);
    }

    public function testAMutedGroupStillPassesAHidingMeasureOnAnotherGroupOrADomain(): void
    {
        $filter = $this->compile([
            $this->restriction(Target::group('general'), RestrictionLevel::Mute),
            $this->restriction(Target::domain('example.com'), RestrictionLevel::Mute),
            $this->restriction(Target::domain('example.org'), RestrictionLevel::Ignore),
        ], []);

        self::assertTrue($filter->decide(new Content('bob', 'x', ['general'], ['news.example.com']), Context::Feed)->isShown());
        self::assertSame(HiddenBecause::Domain, $filter->decide(new Content('bob', 'x', ['general'], ['example.com', 'example.org']), Context::Feed)->because);
    }

    public function testTheViewersOwnContentAlwaysShows(): void
    {
        $filter = $this->compile([$this->restriction(Target::group('memes'), RestrictionLevel::Ignore)], [$this->filter('Spoilers', FilterAction::Hide, [Context::Feed])]);

        self::assertTrue($filter->decide(new Content('ada', 'spoiler', ['memes']), Context::Feed)->isShown());
    }

    public function testAHidingFilterHidesInItsContextsOnly(): void
    {
        $filter = $this->compile([], [$this->filter('Spoilers', FilterAction::Hide, [Context::Feed, Context::Profiles])]);
        $content = new Content('bob', 'Huge SPOILER inside');

        self::assertFalse($filter->isEmpty());
        self::assertEquals(Verdict::hide(HiddenBecause::Keyword, 'Spoilers'), $filter->decide($content, Context::Feed));
        self::assertTrue($filter->decide($content, Context::Profiles)->isHidden());
        self::assertTrue($filter->decide($content, Context::Discussion)->isShown());
        self::assertTrue($filter->decide(new Content('bob', 'nothing to see'), Context::Feed)->isShown());
        self::assertTrue($filter->notifies($content), 'A filter outside the notifications does not silence them.');
    }

    public function testWarningFiltersAreAllNamed(): void
    {
        $filter = $this->compile([], [
            $this->filter('Spoilers', FilterAction::Warn, [Context::Discussion]),
            $this->filter('Politics', FilterAction::Warn, [Context::Discussion], 'election'),
            $this->filter('Sports', FilterAction::Warn, [Context::Discussion], 'hockey'),
        ]);

        self::assertEquals(Verdict::warn(['Spoilers', 'Politics']), $filter->decide(new Content('bob', 'spoiler: the election results'), Context::Discussion));
        self::assertEquals(Verdict::warn(['Sports']), $filter->decide(new Content('bob', 'hockey tonight'), Context::Discussion));
    }

    public function testAHidingFilterWinsOverTheWarningsBeforeIt(): void
    {
        $filter = $this->compile([], [
            $this->filter('Politics', FilterAction::Warn, [Context::Feed], 'election'),
            $this->filter('Spoilers', FilterAction::Hide, [Context::Feed]),
            $this->filter('Late', FilterAction::Hide, [Context::Feed], 'election'),
        ]);

        self::assertEquals(Verdict::hide(HiddenBecause::Keyword, 'Spoilers'), $filter->decide(new Content('bob', 'election spoiler'), Context::Feed));
    }

    public function testInTheNotificationsOnlyAHidingFilterSilences(): void
    {
        $filter = $this->compile([], [
            $this->filter('Politics', FilterAction::Warn, [Context::Notifications], 'election'),
            $this->filter('Spoilers', FilterAction::Hide, [Context::Notifications]),
            $this->filter('Feed only', FilterAction::Hide, [Context::Feed], 'hockey'),
        ]);

        self::assertTrue($filter->notifies(new Content('bob', 'the election')));
        self::assertFalse($filter->notifies(new Content('bob', 'a spoiler')));
        self::assertTrue($filter->notifies(new Content('bob', 'hockey')));
        self::assertTrue($filter->notifies(new Content('bob', 'nothing')));
    }

    public function testMeasuresAndFiltersOfOthersOrThatEndedAreLeftOut(): void
    {
        $now = new DateTimeImmutable(self::NOW);
        $filter = ViewerFilter::compile('ada', [
            new Restriction('cyd', Target::member('bob'), RestrictionLevel::Ignore, $now),
            new Restriction('ada', Target::member('bob'), RestrictionLevel::Ignore, $now->modify('-1 day'), $now),
            new Restriction('ada', Target::member('dan'), RestrictionLevel::Ignore, $now, $now->modify('+1 second')),
        ], [
            new KeywordFilter('1', 'cyd', $this->definition(FilterAction::Hide, [Context::Feed], 'spoiler'), $now),
            new KeywordFilter('2', 'ada', $this->definition(FilterAction::Hide, [Context::Feed], 'ended'), $now->modify('-1 day'), $now),
            new KeywordFilter('3', 'ada', $this->definition(FilterAction::Hide, [Context::Feed], 'later'), $now, $now->modify('+1 second')),
        ], $now);

        self::assertTrue($filter->decide(new Content('bob', 'spoiler ended'), Context::Feed)->isShown());
        self::assertTrue($filter->decide(new Content('dan', 'x'), Context::Feed)->isHidden());
        self::assertTrue($filter->decide(new Content('bob', 'later'), Context::Feed)->isHidden());
    }

    public function testOnlyEndedMeasuresLeaveTheFilterEmpty(): void
    {
        $now = new DateTimeImmutable(self::NOW);

        self::assertTrue(ViewerFilter::compile('ada', [new Restriction('ada', Target::group('g'), RestrictionLevel::Ignore, $now, $now)], [], $now)->isEmpty());
        self::assertFalse(ViewerFilter::compile('ada', [new Restriction('ada', Target::domain('example.com'), RestrictionLevel::Mute, $now)], [], $now)->isEmpty());
    }

    public function testTheViewerIsChecked(): void
    {
        $this->expectExceptionMessageIsOrContains('A member is a stable identifier');

        ViewerFilter::compile('ada@example.org', [], [], new DateTimeImmutable(self::NOW));
    }

    /**
     * @param list<Restriction>   $restrictions
     * @param list<KeywordFilter> $filters
     */
    private function compile(array $restrictions, array $filters): ViewerFilter
    {
        return ViewerFilter::compile('ada', $restrictions, $filters, new DateTimeImmutable(self::NOW));
    }

    private function restriction(Target $target, RestrictionLevel $level): Restriction
    {
        return new Restriction('ada', $target, $level, new DateTimeImmutable('2026-12-01'));
    }

    /**
     * @param list<Context> $contexts
     */
    private function filter(string $title, FilterAction $action, array $contexts, string $keyword = 'spoiler'): KeywordFilter
    {
        return new KeywordFilter(bin2hex(random_bytes(4)), 'ada', $this->definition($action, $contexts, $keyword, $title), new DateTimeImmutable('2026-12-01'));
    }

    /**
     * @param list<Context> $contexts
     */
    private function definition(FilterAction $action, array $contexts, string $keyword, string $title = 'T'): FilterDefinition
    {
        return new FilterDefinition($title, [new Keyword($keyword)], $contexts, $action);
    }
}
