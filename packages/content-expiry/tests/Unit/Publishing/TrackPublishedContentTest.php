<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit\Publishing;

use Phil\ContentExpiry\Exception\InvalidExpiry;
use Phil\ContentExpiry\Publishing\TrackPublishedContent;
use Phil\ContentExpiry\Record\ExpiryRecord;
use Phil\ContentExpiry\Rule\ExpiryRule;
use Phil\ContentExpiry\Tests\Unit\Fixture\World;
use Phil\Publishing\PagePublished;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(TrackPublishedContent::class)]
final class TrackPublishedContentTest extends TestCase
{
    public function testAPublicationIsFollowedInItsLanguage(): void
    {
        $world = new World(new ExpiryRule('page', reviewEveryDays: 10));
        $world->online('fr_CA');

        $this->listener($world)($this->published('page:1', 'fr-CA'));

        self::assertSame('2027-03-11 12:00:00', $world->delays(World::page('fr_CA'))[2]);
    }

    /**
     * A page of another package, or of a kind nobody asked to follow.
     */
    #[TestWith(['wiki/home'])]
    #[TestWith(['news:1'])]
    public function testAnotherPageIsLeftAlone(string $owner): void
    {
        $world = new World(new ExpiryRule('page', reviewEveryDays: 10));
        $world->online(kind: 'news');

        $this->listener($world)($this->published($owner, 'en'));

        self::assertSame([], $world->store->openAfter(null, 10));
        self::assertSame([], $world->logged->lines);
    }

    public function testAKindWithoutARuleIsFollowedWithARecordOfItsOwn(): void
    {
        $world = new World();
        $world->reviews->assign('ada', $page = $world->draft(), 'bob', 10);
        $world->online();

        $this->listener($world)($this->published('page:1', 'en'));

        self::assertSame('2027-03-11 12:00:00', $world->delays($page)[2]);
    }

    /**
     * The content is online by then: an error would tell its author that it is not.
     */
    public function testAPublicationThatCannotBeFollowedIsLogged(): void
    {
        $world = new World(new ExpiryRule('page', expiresAfterDays: 10, action: 'archive'));
        $world->online();

        $this->listener($world)($this->published('page:1', 'en'));

        self::assertCount(1, $world->logged->lines);
        [$level, $message, $context] = $world->logged->lines[0];
        self::assertSame(['error', 'A published content is not followed.', 'page:1', 'en'], [$level, $message, $context['content'] ?? null, $context['locale'] ?? null]);
        self::assertInstanceOf(InvalidExpiry::class, $context['exception'] ?? null);
        new TrackPublishedContent($world->planner, $world->rules, $world->store)($this->published('page:1', 'en'));
    }

    public function testAnotherRequestThatFollowsItIsNoError(): void
    {
        $world = new World(new ExpiryRule('page', reviewEveryDays: 10));
        $page = $world->online();
        $world->site->meanwhile = static fn (): ExpiryRecord => $world->store->save(new ExpiryRecord($page));

        $this->listener($world)($this->published('page:1', 'en'));

        self::assertSame([], $world->logged->lines);
        self::assertSame(1, $world->record()?->revision);
    }

    private function listener(World $world): TrackPublishedContent
    {
        return new TrackPublishedContent($world->planner, $world->rules, $world->store, $world->logged);
    }

    private function published(string $owner, string $locale): PagePublished
    {
        return new PagePublished(Url::fromString('https://example.org/page'), $locale, true, $owner);
    }
}
