<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Tests\Unit\Infrastructure\Http;

use Closure;
use Phil\CuratedLists\Access;
use Phil\CuratedLists\AnyMemberPolicy;
use Phil\CuratedLists\InMemoryCuratedListsStore;
use Phil\CuratedLists\ItemRef;
use Phil\CuratedLists\ListDefinition;
use Phil\CuratedListsBundle\Infrastructure\Http\EntryController;
use Phil\CuratedListsBundle\Infrastructure\Http\Pages;
use Phil\CuratedListsBundle\Tests\Unit\Fixture\Items;
use Phil\CuratedListsBundle\Tests\Unit\Fixture\Stage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * One entry: its note, its place and its removal.
 */
#[CoversClass(EntryController::class)]
#[CoversClass(Pages::class)]
final class EntryPageTest extends TestCase
{
    public function testACuratorReadsTheEntry(): void
    {
        $stage = new Stage();
        $list = $stage->list('ada', 'Games', 'chess', 'go');
        $entry = $stage->entry($list, 'go')->id;
        $stage->lists->annotate('ada', $list->id, $entry, "Long\nbut good");
        $response = $stage->get('/lists/'.$list->id.'/entries/'.$entry);
        $page = new Crawler((string) $response->getContent());

        self::assertSame(['no-store, private', 'noindex'], [$response->headers->get('Cache-Control'), $response->headers->get('X-Robots-Tag')]);
        self::assertSame('Edit “GO” · Games Edit “GO” Games Note (optional) Long but good Save Move the entry Place, from 1 to 2 Move Remove the entry The entry leaves this list, and its note is lost. Remove from the list', Stage::text($response));
        self::assertSame(['1', '2', '2'], $page->filter('#phil-curated-lists-place')->extract(['min', 'max', 'value'])[0]);
        self::assertSame("Long\nbut good", $page->filter('textarea')->text(normalizeWhitespace: false));
        self::assertCount(0, $page->filter('[role=alert], [aria-invalid]'));
    }

    public function testTheOnlyEntryHasNowhereToGo(): void
    {
        $stage = new Stage(items: new Items(['chess']));
        $list = $stage->list('ada', 'Games', 'chess');
        $response = $stage->get('/lists/'.$list->id.'/entries/'.$stage->entry($list, 'chess')->id);

        self::assertStringStartsWith('Edit “Item no longer available” · Games', Stage::text($response));
        self::assertSame(['annotate', 'remove'], new Crawler((string) $response->getContent())->filter('input[name=action]')->extract(['value']));
    }

    public function testAContributorChangesTheNoteOfTheirEntryButNotItsPlace(): void
    {
        $stage = new Stage('bob', policy: new AnyMemberPolicy());
        $list = $stage->list('ada', new ListDefinition('Games', '', Access::Open), 'chess');
        $entry = $stage->lists->add('bob', $list->id, new ItemRef('game', 'go'))->id;
        $path = '/lists/'.$list->id.'/entries/'.$entry;

        self::assertSame(['annotate', 'remove'], new Crawler((string) $stage->get($path)->getContent())->filter('input[name=action]')->extract(['value']));
        self::assertSame(303, $stage->post($path, ['action' => 'annotate', 'note' => 'Mine'])->getStatusCode());
        self::assertSame('Mine', $stage->entry($list, 'go')->note);

        try {
            $stage->post($path, ['action' => 'move', 'place' => '1']);
            self::fail("The places are the curators'.");
        } catch (NotFoundHttpException $notFoundHttpException) {
            self::assertSame('No such entry.', $notFoundHttpException->getMessage());
            self::assertSame(['chess', 'go'], $stage->games($list));
        }

        $stage->post($path, ['action' => 'remove']);
        self::assertSame(['chess'], $stage->games($list));
    }

    #[TestWith(['bob', false])]
    #[TestWith(['cleo', true])]
    public function testTheEntryOfSomeoneElse(string $member, bool $curator): void
    {
        $stage = new Stage($member);
        $list = $stage->list('ada', new ListDefinition('Games', '', Access::Closed), 'chess');
        $stage->lists->inviteCollaborator('ada', $list->id, 'cleo');
        $stage->lists->acceptInvitation('cleo', $list->id);

        if (!$curator) {
            $this->expectException(NotFoundHttpException::class);
            $this->expectExceptionMessageIsOrContains('No such entry.');
        }

        self::assertSame(200, $stage->get('/lists/'.$list->id.'/entries/'.$stage->entry($list, 'chess')->id)->getStatusCode());
    }

    public function testAnEntryOfAnotherListOrNone(): void
    {
        $stage = new Stage();
        $other = $stage->list('ada', 'Other', 'chess');
        $list = $stage->list('ada', 'Games', 'go');

        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessageIsOrContains('No such entry.');

        $stage->get('/lists/'.$list->id.'/entries/'.$stage->entry($other, 'chess')->id);
    }

    public function testAPrivateListIsNoList(): void
    {
        $stage = new Stage('bob');
        $list = $stage->list('ada', 'Games', 'chess');

        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessageIsOrContains('No such list.');

        $stage->get('/lists/'.$list->id.'/entries/'.$stage->entry($list, 'chess')->id);
    }

    public function testAVisitorSignsInFirst(): void
    {
        $stage = new Stage(null);
        $list = $stage->list('ada', new ListDefinition('Games', '', Access::Open), 'chess');

        $this->expectException(AccessDeniedException::class);

        $stage->get('/lists/'.$list->id.'/entries/'.$stage->entry($list, 'chess')->id);
    }

    /**
     * @param array<string, string> $fields
     * @param list<string>          $games
     */
    #[DataProvider('changes')]
    public function testAChangeGoesBackToThePageOfTheEntry(string $game, array $fields, int $page, array $games): void
    {
        $stage = new Stage(perPage: 2);
        $list = $stage->list('ada', 'Games', 'a', 'b', 'c', 'd', 'e');
        $response = $stage->post('/lists/'.$list->id.'/entries/'.$stage->entry($list, $game)->id, $fields);

        self::assertSame([303, '/lists/'.$list->id.'?page='.$page.'&saved=1'], [$response->getStatusCode(), $response->headers->get('Location')]);
        self::assertSame($games, $stage->games($list));
        self::assertSame(200, $stage->get((string) $response->headers->get('Location'))->getStatusCode());
    }

    /**
     * @return iterable<string, array{string, array<string, string>, int, list<string>}>
     */
    public static function changes(): iterable
    {
        yield 'a note' => ['c', ['action' => 'annotate', 'note' => 'New'], 2, ['a', 'b', 'c', 'd', 'e']];
        yield 'to the first place' => ['e', ['action' => 'move', 'place' => ' 1 '], 1, ['e', 'a', 'b', 'c', 'd']];
        yield 'to the last place' => ['a', ['action' => 'move', 'place' => '5'], 3, ['b', 'c', 'd', 'e', 'a']];
        yield 'one place further' => ['b', ['action' => 'move', 'place' => '3'], 2, ['a', 'c', 'b', 'd', 'e']];
        yield 'to where it is' => ['b', ['action' => 'move', 'place' => '2'], 1, ['a', 'b', 'c', 'd', 'e']];
        yield 'off the list' => ['b', ['action' => 'remove'], 1, ['a', 'c', 'd', 'e']];
        yield 'the last off the list' => ['e', ['action' => 'remove'], 3, ['a', 'b', 'c', 'd']];
    }

    #[TestWith(['0'])]
    #[TestWith(['-1'])]
    #[TestWith([''])]
    #[TestWith(['2abc'])]
    #[TestWith(['1.5'])]
    #[TestWith(['3'])]
    #[TestWith(['99999999999999999999'])]
    public function testAPlaceOutOfTheList(string $place): void
    {
        $stage = new Stage();
        $list = $stage->list('ada', 'Games', 'chess', 'go');
        $entry = $stage->entry($list, 'go')->id;
        $stage->lists->annotate('ada', $list->id, $entry, 'Kept');
        $response = $stage->post('/lists/'.$list->id.'/entries/'.$entry, ['action' => 'move', 'place' => $place]);
        $page = new Crawler((string) $response->getContent());

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('The place is a number from 1 to 2.', $page->filter('[role=alert]')->text());
        self::assertSame($place, $page->filter('#phil-curated-lists-place[aria-invalid=true][aria-describedby="phil-curated-lists-error"]')->attr('value'));
        self::assertSame('Kept', $page->filter('textarea')->text());
        self::assertSame(['chess', 'go'], $stage->games($list));
    }

    public function testANoteRefusedIsShownAsItWasSent(): void
    {
        $stage = new Stage();
        $list = $stage->list('ada', 'Games', 'chess', 'go');
        $note = str_repeat('é', 1001);
        $response = $stage->post('/lists/'.$list->id.'/entries/'.$stage->entry($list, 'go')->id, ['action' => 'annotate', 'note' => $note]);
        $page = new Crawler((string) $response->getContent());

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('The note is up to 1000 characters, without control characters.', $page->filter('[role=alert]')->text());
        self::assertSame($note, $page->filter('textarea[aria-invalid=true][aria-describedby="phil-curated-lists-error"]')->text());
        self::assertSame('2', $page->filter('#phil-curated-lists-place')->attr('value'));
        self::assertSame('', $stage->entry($list, 'go')->note);
    }

    /**
     * @param array<string, mixed> $fields
     */
    #[TestWith([['action' => 'annotate', 'note' => ['nested']]])]
    #[TestWith([['action' => 'move', 'place' => ['nested']]])]
    #[TestWith([['action' => ['nested']]])]
    #[TestWith([['action' => 'remove', '_token' => '']])]
    #[TestWith([['action' => 'copy']])]
    #[TestWith([[]])]
    public function testAWrongRequest(array $fields): void
    {
        $stage = new Stage();
        $list = $stage->list('ada', 'Games', 'chess');

        try {
            $stage->post('/lists/'.$list->id.'/entries/'.$stage->entry($list, 'chess')->id, $fields);
            self::fail('No form sends this.');
        } catch (BadRequestException|BadRequestHttpException) {
            self::assertSame(['chess'], $stage->games($list));
        }
    }

    /**
     * @param array<string, string>                            $fields
     * @param Closure(InMemoryCuratedListsStore, string): void $other
     */
    #[DataProvider('meanwhiles')]
    public function testAnotherRequestPassedFirst(array $fields, Closure $other): void
    {
        $stage = new Stage();
        $list = $stage->list('ada', 'Games', 'chess', 'go');
        $path = '/lists/'.$list->id.'/entries/'.$stage->entry($list, 'chess')->id;
        $stage->store->before('find', static fn (InMemoryCuratedListsStore $store) => $other($store, $list->id), 2);

        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessageIsOrContains('No such entry.');

        $stage->post($path, $fields);
    }

    /**
     * @return iterable<string, array{array<string, string>, Closure(InMemoryCuratedListsStore, string): void}>
     */
    public static function meanwhiles(): iterable
    {
        $deleted = static function (InMemoryCuratedListsStore $store, string $list): void {
            $store->delete($list);
        };
        $removed = static function (InMemoryCuratedListsStore $store, string $list): void {
            $store->removeEntry($list, $store->entriesOf($list)[0]->id);
        };

        foreach ([['action' => 'annotate', 'note' => 'New'], ['action' => 'move', 'place' => '2'], ['action' => 'remove']] as $fields) {
            yield $fields['action'].', the list deleted' => [$fields, $deleted];
            yield $fields['action'].', the entry removed' => [$fields, $removed];
        }
    }
}
