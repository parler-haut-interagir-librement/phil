<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit\Action;

use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Domain\Repository\ContentRootRepository;
use Phil\ContentExpiry\Action\TrashContent;
use Phil\ContentExpiry\Contract\ContentFacts;
use Phil\ContentExpiry\Exception\ActionRefused;
use Phil\ContentExpiry\Internal\Text;
use Phil\ContentExpiry\Record\ExpiryRecord;
use Phil\ContentExpiry\Store\InMemoryExpiryStore;
use Phil\ContentExpiry\Tests\Functional\ExpiryTestCase;
use Phil\ContentExpiry\Tests\Unit\Fixture\Site;
use Phil\ContentExpiry\Tests\Unit\Fixture\World;
use Phil\TrashBundle\Application\Trash;
use Phil\TrashBundle\Domain\Model\TrashItem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\MockClock;

#[CoversClass(TrashContent::class)]
final class TrashContentTest extends ExpiryTestCase
{
    public function testAContentGoesToTheTrashOnce(): void
    {
        $article = $this->online('article', 'en');
        $trash = $this->service(TrashContent::class);
        $trash->apply(Publication::of($article, 'en'), null);
        $trash->apply(Publication::of($article, 'en'), null);

        self::assertFalse($this->contents()->exists($article));
        self::assertCount(1, $this->entityManager()->getRepository(TrashItem::class)->findAll());
        self::assertSame(['trash', true], [$trash->name(), $trash->hides()]);
    }

    /**
     * The trash takes every language: one still read, or announced, is not taken away with another.
     */
    #[DataProvider('languages')]
    public function testALanguageStillNeededKeepsTheContent(?ExpiryRecord $french, bool $online, bool $kept): void
    {
        $article = $this->written('article', 'en', 'fr');
        $this->contents()->publish($article, 'en');

        if ($online) {
            $this->contents()->publish($article, 'fr');
        }

        if ($french instanceof ExpiryRecord) {
            $this->keep(new ExpiryRecord(Publication::of($article, 'fr'), visibleFrom: $french->visibleFrom, expiresAt: $french->expiresAt, action: $french->action));
        }

        try {
            $this->service(TrashContent::class)->apply(Publication::of($article, 'en'), null);
            self::assertFalse($kept);
        } catch (ActionRefused $actionRefused) {
            self::assertTrue($kept);
            self::assertSame(Text::name(Publication::of($article, 'fr')).' is still online, under embargo or has a draft, and the trash would take it too.', $actionRefused->getMessage());
        }

        self::assertSame($kept, $this->contents()->exists($article));
    }

    /**
     * @return iterable<string, array{ExpiryRecord|null, bool, bool}>
     */
    public static function languages(): iterable
    {
        $record = new ExpiryRecord(World::page('fr'));
        $now = World::at('2027-03-01 12:00:00');
        $later = World::at('2027-03-01 12:00:01');

        yield 'a draft' => [null, false, true];

        yield 'online' => [null, true, true];

        yield 'under embargo' => [$record->embargoedUntil($later), false, true];

        yield 'a draft whose embargo is over' => [$record->embargoedUntil($now), false, true];
        yield 'a draft due for the trash too' => [$record->expiring($now, 'trash', null), false, false];

        yield 'due for the trash too, under embargo' => [$record->embargoedUntil($later)->expiring($now, 'trash', null), false, true];

        yield 'due for the trash too, its embargo over' => [$record->embargoedUntil($now)->expiring($now, 'trash', null), false, false];

        yield 'due for the trash too' => [$record->expiring($now, 'trash', null), true, false];

        yield 'going to the trash later' => [$record->expiring($later, 'trash', null), true, true];

        yield 'due for another action' => [$record->expiring($now, 'unpublish', null), true, true];
    }

    #[DataProvider('states')]
    public function testOnlyALanguageOnlineOrWithADraftIsKept(?ContentFacts $french, bool $kept): void
    {
        $article = $this->written('article', 'en');
        $site = new Site();

        foreach (['en', 'fr', 'es'] as $locale) {
            $site->put(Publication::of($article, $locale), new ContentFacts(null, null));
        }

        if ($french instanceof ContentFacts) {
            $site->put(Publication::of($article, 'fr'), $french);
        } else {
            // Gone while its languages are read: the last one has no facts any more.
            $site->meanwhile = static fn () => $site->delete(Publication::of($article, 'fr'));
        }

        $action = new TrashContent($this->service(Trash::class), $this->service(ContentRootRepository::class), $site, new InMemoryExpiryStore(), new MockClock());

        try {
            $action->apply(Publication::of($article, 'en'), null);
            self::assertFalse($kept);
        } catch (ActionRefused) {
            self::assertTrue($kept);
        }

        self::assertSame($kept, $this->contents()->exists($article));
    }

    /**
     * @return iterable<string, array{ContentFacts|null, bool}>
     */
    public static function states(): iterable
    {
        yield 'nothing written' => [new ContentFacts(null, null), false];

        yield 'gone' => [null, false];

        yield 'online' => [new ContentFacts(1, World::at('2027-01-01')), true];

        yield 'online, with a draft' => [new ContentFacts(1, World::at('2027-01-01'), true), true];
    }

    public function testAKindWithoutATrashIsRefused(): void
    {
        $procedure = $this->online('procedure', 'en');

        try {
            $this->service(TrashContent::class)->apply(Publication::of($procedure, 'en'), null);
            self::fail('The procedures have no trash.');
        } catch (ActionRefused $actionRefused) {
            self::assertStringContainsString('Procedure', $actionRefused->getMessage());
            self::assertTrue($this->contents()->exists($procedure));
        }
    }
}
