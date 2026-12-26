<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Tests\Unit\Infrastructure\Http;

use DateTimeImmutable;
use Phil\UserLists\InMemoryUserListsStore;
use Phil\UserLists\ListDefinition;
use Phil\UserLists\Visibility;
use Phil\UserListsBundle\Application\ListFeedItem;
use Phil\UserListsBundle\Application\ListFeedPage;
use Phil\UserListsBundle\Infrastructure\Http\ListFeedController;
use Phil\UserListsBundle\Infrastructure\Http\Pages;
use Phil\UserListsBundle\Tests\Unit\Fixture\Feed;
use Phil\UserListsBundle\Tests\Unit\Fixture\Members;
use Phil\UserListsBundle\Tests\Unit\Fixture\Stage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The feed of a list, read through the application.
 */
#[CoversClass(ListFeedController::class)]
#[CoversClass(Pages::class)]
final class FeedPageTest extends TestCase
{
    public function testWhatTheMembersPublished(): void
    {
        $feed = new Feed(new ListFeedPage([$this->item('bob', 'First <3', 'An excerpt'), $this->item('42', 'Second'), $this->item('bob', 'Third')], 'after 3'));
        $directory = new Members(names: ['42' => 'Douglas']);
        $stage = new Stage(directory: $directory, feed: $feed, perPage: 3);
        $list = $stage->list('ada', 'Friends', 'bob', '42');
        $response = $stage->get('/lists/'.$list->id.'/feed');
        $page = new Crawler((string) $response->getContent());

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('Friends: latest Friends: latest The list and its members First <3 BOB · 2026-12-26 08:00 An excerpt Second Douglas · 2026-12-26 08:00 Third BOB · 2026-12-26 08:00 Older', Stage::text($response));
        self::assertSame('/posts/1', $page->filter('h2 a')->attr('href'));
        self::assertSame(['/lists/'.$list->id.'/feed?after=after%203'], $page->filter('nav a')->extract(['href']));
        self::assertSame([[['bob', '42'], 'ada']], $directory->asked, 'Each author is asked for once.');

        $query = $feed->asked[0];
        self::assertSame(['ada', $list->id, ['bob', '42'], null, 3], [$query->viewer, $query->list->id, $query->members, $query->after, $query->limit]);
    }

    public function testTheNextPage(): void
    {
        $feed = new Feed(new ListFeedPage([$this->item('bob', 'Older')]));
        $stage = new Stage(feed: $feed);
        $list = $stage->list('ada', 'Friends', 'bob');
        $page = new Crawler((string) $stage->get('/lists/'.$list->id.'/feed?after=0')->getContent());

        self::assertSame('0', $feed->asked[0]->after);
        self::assertSame(['Back to the latest'], $page->filter('nav a')->each(static fn (Crawler $link): string => $link->text()));
    }

    public function testNoMoreItemsThanThePageAsks(): void
    {
        $stage = new Stage(feed: new Feed(new ListFeedPage([$this->item('bob', 'First'), $this->item('bob', 'Second'), $this->item('bob', 'Third')])), perPage: 2);
        $list = $stage->list('ada', 'Friends', 'bob');

        self::assertSame(['First', 'Second'], new Crawler((string) $stage->get('/lists/'.$list->id.'/feed')->getContent())->filter('h2')->each(static fn (Crawler $title): string => $title->text()));
    }

    public function testAnEmptyListAsksNothing(): void
    {
        $feed = new Feed(new ListFeedPage([$this->item('bob', 'First')]));
        $stage = new Stage(feed: $feed);

        self::assertStringContainsString('Nothing to read here yet.', Stage::text($stage->get('/lists/'.$stage->list()->id.'/feed')));
        self::assertSame([], $feed->asked);
    }

    public function testAnAuthorTheDirectoryHidesIsNamedToTheOwnerOnly(): void
    {
        $stage = new Stage(null, new Members(['bob']), new Feed(new ListFeedPage([$this->item('bob', 'Hidden'), $this->item('cleo', 'Shown')], 'next')));
        $list = $stage->list('ada', new ListDefinition('Friends', visibility: Visibility::Shared), 'bob', 'cleo');
        $response = $stage->get('/lists/'.$list->id.'/feed');

        self::assertSame('Friends: latest Friends: latest The members of the list Shown CLEO · 2026-12-26 08:00 Older', Stage::text($response));
        self::assertStringNotContainsString('bob', (string) $response->getContent());

        $stage->member = 'ada';
        self::assertStringContainsString('Hidden bob ·', Stage::text($stage->get('/lists/'.$list->id.'/feed')));
    }

    public function testWithoutAFeedThereIsNoPage(): void
    {
        $stage = new Stage();
        $list = $stage->list('ada', 'Friends', 'bob');

        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessageIsOrContains('The lists have no feed here.');

        $stage->get('/lists/'.$list->id.'/feed');
    }

    public function testAListDeletedWhileItsFeedIsRead(): void
    {
        $stage = new Stage(feed: new Feed());
        $list = $stage->list('ada', 'Friends', 'bob');
        $stage->store->before('find', static function (InMemoryUserListsStore $store) use ($list): void {
            $store->delete($list->id);
        }, 1);

        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessageIsOrContains('No such list.');

        $stage->get('/lists/'.$list->id.'/feed');
    }

    #[DataProvider('wrongCursors')]
    public function testACursorNoPageGave(string $after): void
    {
        $stage = new Stage(feed: new Feed());
        $list = $stage->list('ada', 'Friends', 'bob');

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessageIsOrContains('No such page of the feed.');

        $stage->get('/lists/'.$list->id.'/feed?after='.$after);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function wrongCursors(): iterable
    {
        yield 'too long' => [str_repeat('a', 256)];
        yield 'a control character' => ['a%00'];
        yield 'invalid UTF-8' => ['%FF'];
    }

    private function item(string $author, string $title, string $summary = ''): ListFeedItem
    {
        return new ListFeedItem($author, '/posts/1', $title, new DateTimeImmutable('2026-12-26 08:00:00 UTC'), $summary);
    }
}
