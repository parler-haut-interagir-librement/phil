<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\AuditBundle\Application\AuditTrail;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\TextDiff\Ujo\DocumentDiff;
use Phil\WikiBundle\Application\Levels;
use Phil\WikiBundle\Application\Pages;
use Phil\WikiBundle\Application\Revisions;
use Phil\WikiBundle\Application\WikiAccess;
use Phil\WikiBundle\Domain\Event\PageRevisionErased;
use Phil\WikiBundle\Domain\Exception\ActionNotAllowed;
use Phil\WikiBundle\Domain\Exception\InvalidWiki;
use Phil\WikiBundle\Domain\Exception\RevisionErased;
use Phil\WikiBundle\Domain\Exception\RevisionNotFound;
use Phil\WikiBundle\Domain\Identifier;
use Phil\WikiBundle\Domain\Model\Page;
use Phil\WikiBundle\Domain\Model\Revision;
use Phil\WikiBundle\Integration\Audit\AuditRevisionErasures;
use Phil\WikiBundle\Integration\Privacy\WikiPrivacy;
use Phil\WikiBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\WikiBundle\Tests\Unit\Fixture\AuditRows;
use Phil\WikiBundle\Tests\Unit\Fixture\JsonFields;
use Phil\WikiBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionParameter;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Pages::class)]
#[CoversClass(Revisions::class)]
#[CoversClass(Revision::class)]
#[CoversClass(RevisionErased::class)]
#[CoversClass(PageRevisionErased::class)]
#[CoversClass(Identifier::class)]
#[CoversClass(AuditRevisionErasures::class)]
#[CoversClass(WikiPrivacy::class)]
final class RevisionErasureTest extends TestCase
{
    use AssertsThrown;

    private const string SECRET = 'Call Ada at 514-555-0199';

    public function testTheErasedRevisionIsReadNeitherInTheHistoryNorInADiff(): void
    {
        [$world, $page] = $this->threeRevisions();
        $world->clock->modify('+1 hour');

        $erased = $world->pages->eraseRevision($page->id(), 'mod', 2, 'erasure-01');

        self::assertTrue($erased->isErased());
        self::assertSame('2026-12-02 11:00', $erased->erasedAt()?->format('Y-m-d H:i'));
        self::assertSame(['', '', '', 0], [$erased->content(), $erased->title(), $erased->summary(), $erased->size()]);
        self::assertSame(['bob', '2026-12-02 10:00'], [$erased->author(), $erased->savedAt()->format('Y-m-d H:i')], 'The history keeps who and when.');

        $history = $world->revisions->history($page->id());
        self::assertSame([3, 2, 1], array_map(static fn (Revision $revision): int => $revision->number(), $history));
        self::assertSame([false, true, false], array_map(static fn (Revision $revision): bool => $revision->isErased(), $history));
        self::assertStringNotContainsString('555-0199', print_r($history, true), 'No field of the history holds the erased words.');
        self::assertStringNotContainsString('phone', print_r($history, true), 'Nor its summary.');

        self::assertThrown(RevisionErased::class, 'The revision 2 of the page "'.$page->id().'" was erased.', static fn (): Revision => $world->revisions->revision($page->id(), 2));
        self::assertThrown(RevisionErased::class, 'revision 2', static fn (): DocumentDiff => $world->revisions->compare($page->id(), 1, 2));
        self::assertThrown(RevisionErased::class, 'revision 2', static fn (): DocumentDiff => $world->revisions->compare($page->id(), 2, 3));
        self::assertThrown(RevisionErased::class, 'revision 2', static fn (): string => $world->revisions->compareHtml($page->id(), 3, 2));
        self::assertThrown(RevisionErased::class, 'revision 2', static fn (): Revision => $world->pages->restore($page->id(), 'alice', 2));
        self::assertStringNotContainsString('555', $world->revisions->compareHtml($page->id(), 1, 3), 'The revisions around it compare without it.');

        self::assertEquals([new PageRevisionErased($page->id(), 2, 'mod', 'erasure-01')], array_values(array_filter($world->events->take(), static fn (object $event): bool => $event instanceof PageRevisionErased)));
    }

    public function testErasingTwiceAnnouncesOnce(): void
    {
        [$world, $page] = $this->threeRevisions();
        $world->pages->eraseRevision($page->id(), 'mod', 1);
        $world->events->take();
        $world->clock->modify('+1 day');

        $again = $world->pages->eraseRevision($page->id(), 'mod', 1, 'other-request');

        self::assertSame('2026-12-02 10:00', $again->erasedAt()?->format('Y-m-d H:i'), 'The first erasure stands.');
        self::assertSame([], $world->events->take());
        self::assertFalse($again->erase(new DateTimeImmutable('2027-01-01 UTC')));

        $silent = new Pages(new WikiAccess($world->repository, $world->policy), $world->content, new Levels([], 4), $world->clock);
        self::assertTrue($silent->eraseRevision($page->id(), 'mod', 2)->isErased(), 'Without a dispatcher, the erasure runs all the same.');

        $fresh = new Revision('01JKR00000000000000000000Z', $page->id(), 1, 'alice', 'Page', '{}', '', new DateTimeImmutable('2026-12-02 UTC'));
        self::assertTrue($fresh->erase(new DateTimeImmutable('2027-01-01 UTC')), 'A first erasure says so.');
        self::assertThrown(InvalidWiki::class, 'An erased revision is never amended.', static fn () => $again->amend('{"blocks":[]}', new DateTimeImmutable('2027-01-01 UTC')));
    }

    public function testWhatIsRefused(): void
    {
        [$world, $page] = $this->threeRevisions();

        self::assertThrown(InvalidWiki::class, 'The latest revision is the page itself: revise the page first, then erase the older revision.', static fn (): Revision => $world->pages->eraseRevision($page->id(), 'mod', 3));
        self::assertThrown(RevisionNotFound::class, 'has no revision 4', static fn (): Revision => $world->pages->eraseRevision($page->id(), 'mod', 4));
        self::assertThrown(ActionNotAllowed::class, '"erase_revision"', static fn (): Revision => $world->pages->eraseRevision($page->id(), 'alice', 2));
        self::assertThrown(InvalidWiki::class, 'A request reference is 1 to 128 letters', static fn (): Revision => $world->pages->eraseRevision($page->id(), 'mod', 2, 'ada@example.org'));
        self::assertThrown(InvalidWiki::class, 'A request reference', static fn (): Revision => $world->pages->eraseRevision($page->id(), 'mod', 2, str_repeat('a', 129)));
        self::assertThrown(InvalidWiki::class, 'A request reference', static fn (): Revision => $world->pages->eraseRevision($page->id(), 'mod', 2, '-a'));

        self::assertSame(str_repeat('a', 128), Identifier::reference(str_repeat('a', 128)));
        self::assertSame('9Z.req_1:x-y', Identifier::reference('9Z.req_1:x-y'));
        self::assertFalse($world->revisions->history($page->id())[1]->isErased(), 'A refusal erases nothing.');
        self::assertSame([], array_values(array_filter($world->events->take(), static fn (object $event): bool => $event instanceof PageRevisionErased)));
    }

    public function testTheTrailRecordsTheErasureWithoutWhatWasErased(): void
    {
        [$world, $page] = $this->threeRevisions();
        $rows = new AuditRows();
        $audit = new AuditRevisionErasures(new AuditTrail($rows, new JsonFields(), new MockClock('2026-12-02 11:00 UTC')), 'pages');

        $world->pages->eraseRevision($page->id(), 'mod', 2, 'erasure-01');

        foreach ($world->events->take() as $event) {
            if ($event instanceof PageRevisionErased) {
                $audit($event);
            }
        }

        self::assertCount(1, $rows->rows);
        $row = $rows->rows[0];
        self::assertSame(['pages', 'wiki.revision.erased', 'mod', 'wiki_page', $page->id()], [$row->segment, $row->facts->action, $row->facts->actor, $row->facts->subject?->type, $row->facts->subject?->id]);
        self::assertSame('{"request":"erasure-01","revision":2}', $row->payload);
        // "555" alone may come up in a hash or a date of the rows: look for the erased words themselves.
        self::assertStringNotContainsString('555-0199', print_r($rows->rows, true));

        $audit(new PageRevisionErased($page->id(), 1, 'mod'));
        self::assertSame('{"request":null,"revision":1}', $rows->head('pages')?->payload);
        self::assertSame('wiki', new ReflectionParameter([AuditRevisionErasures::class, '__construct'], 'segment')->getDefaultValue());
    }

    public function testTheWikisPartOfAnErasureRequest(): void
    {
        [$world, $page] = $this->threeRevisions();
        $privacy = new WikiPrivacy($world->maintenance);

        $report = $privacy->erase(DataSubject::fromString('bob'));

        self::assertSame('wiki', $privacy->module()->value);
        self::assertSame('wiki', $report->module->value);
        self::assertSame(['phil_wiki_revision.author' => ErasureEffect::Pseudonymised], $report->effects);
        self::assertSame(['cy', 'ghost', 'alice'], array_map(static fn (Revision $revision): string => $revision->author(), $world->revisions->history($page->id())));
        self::assertEquals($report, $privacy->erase(DataSubject::fromString('bob')), 'Run twice, it reports the same.');
        self::assertEquals($report, $privacy->erase(DataSubject::fromString('bob@example.org')), 'An email address was never a member.');
    }

    /**
     * @return array{World, Page}
     */
    private function threeRevisions(): array
    {
        $world = new World(coalesceSeconds: 0);
        $page = $world->pages->create(World::WIKI, 'alice', 'Page', World::doc('Hello'));
        $world->pages->edit($page->id(), 'bob', World::doc('Hello', self::SECRET), 1, 'Added a phone number');
        $world->pages->edit($page->id(), 'cy', World::doc('Hello again'), 2);
        $world->events->take();

        return [$world, $page];
    }
}
