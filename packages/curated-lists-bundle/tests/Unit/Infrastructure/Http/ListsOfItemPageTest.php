<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Tests\Unit\Infrastructure\Http;

use Phil\CuratedLists\Access;
use Phil\CuratedLists\ListDefinition;
use Phil\CuratedListsBundle\Infrastructure\Http\ListsOfItemController;
use Phil\CuratedListsBundle\Infrastructure\Http\Pages;
use Phil\CuratedListsBundle\Tests\Unit\Fixture\Items;
use Phil\CuratedListsBundle\Tests\Unit\Fixture\Members;
use Phil\CuratedListsBundle\Tests\Unit\Fixture\Stage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * "In these lists", from an item's page.
 */
#[CoversClass(ListsOfItemController::class)]
#[CoversClass(Pages::class)]
final class ListsOfItemPageTest extends TestCase
{
    public function testAVisitorReadsThePublicListsTheNewestFirst(): void
    {
        $stage = new Stage(null, new Members(['bob']));
        $stage->list('ada', 'Private', 'chess');

        $closed = $stage->list('ada', new ListDefinition('Closed', '', Access::Closed), 'chess', 'go');
        $open = $stage->list('bob', new ListDefinition('Open', '', Access::Open), 'chess');
        $stage->list('cleo', new ListDefinition('Without it', '', Access::Open), 'go');
        $response = $stage->get('/lists/with/game/chess');
        $page = new Crawler((string) $response->getContent());

        self::assertSame(['no-store, private', 'noindex'], [$response->headers->get('Cache-Control'), $response->headers->get('X-Robots-Tag')]);
        self::assertSame('Lists with “CHESS”', $page->filter('title')->text());
        self::assertSame('Lists with “CHESS” Lists with “CHESS” Open Closed · by ADA CHESS', Stage::text($response));
        self::assertSame(['/lists/'.$open->id, '/lists/'.$closed->id, '/members/ada', 'https://example.com/games/chess'], $page->filter('a')->extract(['href']));
        self::assertSame(0, $stage->tokens->given, 'A visitor opens no session.');
    }

    public function testAMemberSeesThePrivateListsTheyCurateAndMayAddTheItem(): void
    {
        $stage = new Stage('bob', items: new Items(unlinked: ['chess']));
        $shared = $stage->list('ada', 'Ours', 'chess');
        $stage->list('ada', 'Hers', 'chess');
        $stage->lists->inviteCollaborator('ada', $shared->id, 'bob');
        $stage->lists->acceptInvitation('bob', $shared->id);

        $response = $stage->get('/lists/with/game/chess');

        self::assertSame('Lists with “CHESS” Lists with “CHESS” Ours · by ada Add to a list', Stage::text($response));
        self::assertSame(['/lists/'.$shared->id, '/lists/add/game/chess'], new Crawler((string) $response->getContent())->filter('a')->extract(['href']));
    }

    public function testNoListTheyMaySee(): void
    {
        $stage = new Stage(null, items: new Items(unlinked: ['chess']));
        $stage->list('ada', 'Hers', 'chess');

        $response = $stage->get('/lists/with/game/chess');

        self::assertSame('Lists with “CHESS” Lists with “CHESS” It is on no list you can see.', Stage::text($response));
        self::assertCount(0, new Crawler((string) $response->getContent())->filter('nav, ul'));
    }

    /**
     * @param list<string> $titles
     */
    #[DataProvider('pages')]
    public function testAPageAtATime(string $query, array $titles, string $title): void
    {
        $stage = new Stage(null, perPage: 2);

        foreach (range(1, 5) as $number) {
            $stage->list('ada', new ListDefinition('List '.$number, '', Access::Closed), 'club/chess');
        }

        $page = new Crawler((string) $stage->get('/lists/with/game/club/chess'.$query)->getContent());

        self::assertSame($titles, $page->filter('a[href^="/lists/0"]')->each(static fn (Crawler $list): string => $list->text()));
        self::assertSame($title, $page->filter('title')->text());
    }

    /**
     * @return iterable<string, array{string, list<string>, string}>
     */
    public static function pages(): iterable
    {
        $title = 'Lists with “CLUB/CHESS” · page %d of 3';

        yield 'the first' => ['', ['List 5', 'List 4'], \sprintf($title, 1)];
        yield 'the second' => ['?page=2', ['List 3', 'List 2'], \sprintf($title, 2)];
        yield 'the last' => ['?page=3', ['List 1'], \sprintf($title, 3)];
        yield 'past the last' => ['?page=999', ['List 1'], \sprintf($title, 3)];
        yield 'before the first' => ['?page=-1', ['List 5', 'List 4'], \sprintf($title, 1)];
    }

    public function testOneListPastAPageMakesAnother(): void
    {
        $stage = new Stage(null, perPage: 3);

        foreach (range(1, 4) as $number) {
            $stage->list('ada', new ListDefinition('List '.$number, '', Access::Closed), 'go');
        }

        self::assertSame('Lists with “GO” · page 2 of 2', new Crawler((string) $stage->get('/lists/with/game/go?page=2')->getContent())->filter('title')->text());
    }

    public function testTheLinksBetweenThePages(): void
    {
        $stage = new Stage(null, perPage: 1);

        foreach (range(1, 3) as $number) {
            $stage->list('ada', new ListDefinition('List '.$number, '', Access::Closed), 'zoé');
        }

        $page = new Crawler((string) $stage->get('/lists/with/game/zo%C3%A9?page=2')->getContent());

        self::assertSame(['/lists/with/game/zo%C3%A9?page=1', '/lists/with/game/zo%C3%A9?page=3'], $page->filter('nav a')->extract(['href']));
        self::assertSame(['prev', 'next'], $page->filter('nav a')->extract(['rel']));
        self::assertSame('page 2 of 3', $page->filter('nav [aria-current=page]')->text());
        self::assertSame(['next'], new Crawler((string) $stage->get('/lists/with/game/zo%C3%A9')->getContent())->filter('nav a')->extract(['rel']));
        self::assertSame(['prev'], new Crawler((string) $stage->get('/lists/with/game/zo%C3%A9?page=3')->getContent())->filter('nav a')->extract(['rel']));
    }

    #[TestWith(['hidden'])]
    #[TestWith(['%20'])]
    public function testAnItemThatIsNotShownHasNoPage(string $item): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessageIsOrContains('No such item.');

        new Stage(items: new Items(['hidden']))->get('/lists/with/game/'.$item);
    }

    public function testAnItemWithoutALabelGoesByItsKey(): void
    {
        self::assertStringStartsWith('Lists with “game:42”', Stage::text(new Stage(items: new Items(labels: ['42' => ' ']))->get('/lists/with/game/42')));
    }
}
