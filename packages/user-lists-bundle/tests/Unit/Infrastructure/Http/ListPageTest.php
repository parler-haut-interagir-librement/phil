<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Tests\Unit\Infrastructure\Http;

use Phil\UserLists\InMemoryUserListsStore;
use Phil\UserLists\ListDefinition;
use Phil\UserLists\RepliesPolicy;
use Phil\UserLists\Visibility;
use Phil\UserListsBundle\Infrastructure\Http\ListController;
use Phil\UserListsBundle\Infrastructure\Http\ListForm;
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
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * One list: its owner's page, and what anyone else reads of a shared one.
 */
#[CoversClass(ListController::class)]
#[CoversClass(ListForm::class)]
#[CoversClass(Pages::class)]
final class ListPageTest extends TestCase
{
    public function testTheOwnerReadsAndChangesTheirList(): void
    {
        $stage = new Stage(directory: new Members(names: ['cleo' => 'كليو']));
        $list = $stage->list('ada', new ListDefinition('Players', "On\nThursday"), 'bob', 'cleo');
        $response = $stage->get('/lists/'.$list->id);
        $page = new Crawler((string) $response->getContent());

        self::assertSame(['no-store, private', 'noindex'], [$response->headers->get('Cache-Control'), $response->headers->get('X-Robots-Tag')]);
        self::assertSame('Players', $page->filter('title')->text());
        self::assertStringContainsString('Players On Thursday Private: nobody else sees it My lists Download the members (CSV) 2 members BOB Remove كليو Remove Change the list', Stage::text($response));
        self::assertSame(['Remove BOB from the list', 'Remove كليو from the list'], $page->filter('button[aria-label]')->extract(['aria-label']));
        self::assertSame(['bob', 'cleo'], $page->filter('input[name=member]')->extract(['value']));
        self::assertSame(['/members/bob', '/members/cleo'], $page->filter('a[href^="/members/"]')->extract(['href']));
        self::assertSame(array_fill(0, 4, Stage::TOKEN), $page->filter('input[name=_token]')->extract(['value']));
        self::assertSame('Players', $page->filter('#phil-user-lists-title')->attr('value'));
        self::assertCount(0, $page->filter('nav, [role=status], [role=alert]'));
    }

    public function testAnEmptyListTellsItsOwnerHowToFillIt(): void
    {
        $stage = new Stage();
        $list = $stage->list();
        $text = Stage::text($stage->get('/lists/'.$list->id));

        self::assertStringContainsString('0 members Nobody is on this list yet: add members from their profile.', $text);
        self::assertStringNotContainsString('(CSV)', $text);
    }

    public function testAnEmptySharedListSaysSoToItsReaders(): void
    {
        $stage = new Stage(null);
        $list = $stage->list('ada', new ListDefinition('Players', visibility: Visibility::Shared));

        self::assertStringContainsString('Nobody is on this list.', Stage::text($stage->get('/lists/'.$list->id)));
    }

    #[DataProvider('readers')]
    public function testASharedListShowsItsMembersToAnyoneAndItsFormsToNobodyElse(?string $reader, int $tokens): void
    {
        $directory = new Members();
        $stage = new Stage($reader, $directory, new Feed());
        $list = $stage->list('ada', new ListDefinition('Players', visibility: Visibility::Shared), 'bob', 'cleo');
        $response = $stage->get('/lists/'.$list->id.'?saved=1');

        self::assertSame('Players Players A list by ADA What its members published 2 members BOB CLEO', Stage::text($response));
        self::assertCount(0, new Crawler((string) $response->getContent())->filter('form, input, [role=status]'));
        self::assertSame($tokens, $stage->tokens->given, 'A token would open a session to a visitor.');
        self::assertSame([[['ada'], $reader], [['bob', 'cleo'], $reader]], $directory->asked);
    }

    /**
     * @return iterable<string, array{?string, int}>
     */
    public static function readers(): iterable
    {
        yield 'a visitor' => [null, 0];
        yield 'another member' => ['dan', 1];
    }

    #[DataProvider('readers')]
    public function testAMemberTheDirectoryHidesIsNamedToTheOwnerOnly(?string $reader, int $tokens): void
    {
        $stage = new Stage($reader, new Members(['bob', 'ada']));
        $list = $stage->list('ada', new ListDefinition('Players', visibility: Visibility::Shared), 'bob', 'cleo');
        $response = $stage->get('/lists/'.$list->id);

        self::assertSame('Players Players 2 members CLEO', Stage::text($response));
        self::assertStringNotContainsString('bob', (string) $response->getContent());
        self::assertStringNotContainsString('ada', (string) $response->getContent());
        self::assertSame($tokens, $stage->tokens->given);

        $stage->member = 'ada';
        $page = new Crawler((string) $stage->get('/lists/'.$list->id)->getContent());
        self::assertSame(['Remove bob from the list', 'Remove CLEO from the list'], $page->filter('button[aria-label]')->extract(['aria-label']));
    }

    public function testWhenEveryMemberIsHiddenTheCountAloneRemains(): void
    {
        $stage = new Stage(null, new Members(['bob']));
        $list = $stage->list('ada', new ListDefinition('Players', visibility: Visibility::Shared), 'bob');
        $response = $stage->get('/lists/'.$list->id);

        self::assertSame('Players Players A list by ADA 1 member', Stage::text($response));
        self::assertCount(0, new Crawler((string) $response->getContent())->filter('ul'));
    }

    public function testWithoutADirectoryTheIdentifiersAreShown(): void
    {
        $stage = new Stage(null);
        $list = $stage->list('ada', new ListDefinition('Players', visibility: Visibility::Shared), '42', 'zoé/1');

        self::assertSame('Players Players A list by ada 2 members 42 zoé/1', Stage::text($stage->get('/lists/'.$list->id)));
    }

    public function testMembersWhoseIdentifiersAreNumbers(): void
    {
        $stage = new Stage(null, new Members(names: ['42' => 'Douglas']));
        $list = $stage->list('7', new ListDefinition('Players', visibility: Visibility::Shared), '42');

        self::assertSame('Players Players A list by 7 1 member Douglas', Stage::text($stage->get('/lists/'.$list->id)));
    }

    #[DataProvider('unseen')]
    public function testSomeoneElsesPrivateListReadsAsNoList(?string $reader, string $suffix): void
    {
        $stage = new Stage($reader, feed: new Feed());
        $list = $stage->list();

        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessageIsOrContains('No such list.');

        $stage->get('/lists/'.$list->id.$suffix);
    }

    /**
     * @return iterable<string, array{?string, string}>
     */
    public static function unseen(): iterable
    {
        yield 'a visitor, the list' => [null, ''];
        yield 'a member, the list' => ['bob', ''];
        yield 'a visitor, the feed' => [null, '/feed'];
        yield 'a member, the feed' => ['bob', '/feed'];
        yield 'a member, the CSV' => ['bob', '/members.csv'];
    }

    public function testNoSuchList(): void
    {
        $this->expectException(NotFoundHttpException::class);

        new Stage()->get('/lists/01JD5Z0000000000000000000A');
    }

    public function testAListDeletedWhileThePageIsRead(): void
    {
        $stage = new Stage();
        $list = $stage->list();
        $stage->store->before('find', static function (InMemoryUserListsStore $store) use ($list): void {
            $store->delete($list->id);
        }, 1);

        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessageIsOrContains('No such list.');

        $stage->get('/lists/'.$list->id);
    }

    /**
     * @param list<string> $members
     */
    #[DataProvider('pages')]
    public function testTheMembersAPageAtATime(string $query, array $members, string $title, string $links): void
    {
        $stage = new Stage(perPage: 2);
        $list = $stage->list('ada', 'Players', 'bob', 'cleo', 'dan', 'eve', 'finn');
        $page = new Crawler((string) $stage->get('/lists/'.$list->id.$query)->getContent());

        self::assertSame($members, $page->filter('input[name=member]')->extract(['value']));
        self::assertSame($title, $page->filter('title')->text());
        $found = $page->filter('nav a')->each(static fn (Crawler $link): string => $link->attr('rel').' '.str_replace('/lists/'.$list->id, '', (string) $link->attr('href')));
        self::assertSame($links, implode(' ', $found));
        self::assertStringContainsString('page='.substr($title, -6, 1), (string) $page->filter('li form')->attr('action'), 'Whom the owner takes off leaves them on the same page.');
        self::assertStringContainsString('5 members', $page->filter('main')->text());
    }

    /**
     * @return iterable<string, array{string, list<string>, string, string}>
     */
    public static function pages(): iterable
    {
        yield 'the first' => ['', ['bob', 'cleo'], 'Players · page 1 of 3', 'next ?page=2'];
        yield 'the second' => ['?page=2', ['dan', 'eve'], 'Players · page 2 of 3', 'prev ?page=1 next ?page=3'];
        yield 'the last' => ['?page=3', ['finn'], 'Players · page 3 of 3', 'prev ?page=2'];
        yield 'past the last' => ['?page=4', ['finn'], 'Players · page 3 of 3', 'prev ?page=2'];
        yield 'before the first' => ['?page=-1', ['bob', 'cleo'], 'Players · page 1 of 3', 'next ?page=2'];
    }

    public function testOneMemberPastAPageOpensTheNext(): void
    {
        $stage = new Stage(perPage: 3);
        $list = $stage->list('ada', 'Players', 'bob', 'cleo', 'dan', 'eve');

        self::assertSame(['eve'], new Crawler((string) $stage->get('/lists/'.$list->id.'?page=2')->getContent())->filter('input[name=member]')->extract(['value']));
    }

    public function testAFullPageHasNoOther(): void
    {
        $stage = new Stage(perPage: 2);
        $list = $stage->list('ada', 'Players', 'bob', 'cleo');

        self::assertCount(0, new Crawler((string) $stage->get('/lists/'.$list->id)->getContent())->filter('nav'));
    }

    public function testAnUpdateKeepsTheSettingsOfAFeedThePagesDoNotHave(): void
    {
        $stage = new Stage();
        $list = $stage->list('ada', new ListDefinition('Players', exclusive: true, repliesPolicy: RepliesPolicy::None), 'bob');
        $response = $stage->post('/lists/'.$list->id, ['action' => 'update', 'title' => 'Team', 'description' => 'Ours', 'visibility' => 'shared']);

        self::assertSame([303, '/lists/'.$list->id.'?saved=1'], [$response->getStatusCode(), $response->headers->get('Location')]);
        self::assertEquals(new ListDefinition('Team', 'Ours', Visibility::Shared, true, RepliesPolicy::None), $stage->lists->get('ada', $list->id)->definition);
        self::assertStringContainsString('Your changes are saved.', Stage::text($stage->get('/lists/'.$list->id.'?saved=1')));
    }

    public function testAnUpdateReadsTheSettingsOfTheFeed(): void
    {
        $stage = new Stage(feed: new Feed());
        $list = $stage->list('ada', new ListDefinition('Players', exclusive: true, repliesPolicy: RepliesPolicy::None), 'bob');
        $page = new Crawler((string) $stage->get('/lists/'.$list->id)->getContent());
        self::assertSame(['private', 'none', '1'], $page->filter('input[checked]')->extract(['value']));
        self::assertSame('/lists/'.$list->id.'/feed', $page->filter('main ul a')->attr('href'));

        $stage->post('/lists/'.$list->id, ['action' => 'update', 'title' => 'Players', 'visibility' => 'private', 'replies_policy' => 'list']);

        self::assertEquals(new ListDefinition('Players'), $stage->lists->get('ada', $list->id)->definition);
    }

    public function testAnUpdateRefusedShowsTheFormAgain(): void
    {
        $stage = new Stage();
        $list = $stage->list('ada', 'Players', 'bob');
        $response = $stage->post('/lists/'.$list->id.'?saved=1', ['action' => 'update', 'title' => str_repeat('a', 101), 'visibility' => 'shared']);
        $page = new Crawler((string) $response->getContent());

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('The title is 1 to 100 characters on one line.', $page->filter('[role=alert]')->text());
        self::assertSame(str_repeat('a', 101), $page->filter('#phil-user-lists-title')->attr('value'));
        self::assertSame(['shared'], $page->filter('input[checked]')->extract(['value']));
        self::assertSame('Players', $page->filter('h1')->text());
        self::assertCount(0, $page->filter('[role=status]'));
    }

    public function testAMemberIsTakenOffFromTheirPage(): void
    {
        $stage = new Stage(perPage: 1);
        $list = $stage->list('ada', 'Players', 'bob', 'zoé/1');
        $response = $stage->post('/lists/'.$list->id.'?page=2', ['action' => 'remove', 'member' => 'zoé/1']);

        self::assertSame([303, '/lists/'.$list->id.'?page=2&saved=1'], [$response->getStatusCode(), $response->headers->get('Location')]);
        self::assertSame(['bob'], $stage->lists->members('ada', $list->id));
        self::assertSame('/lists/'.$list->id.'?page=1&saved=1', $stage->post('/lists/'.$list->id, ['action' => 'remove', 'member' => 'bob'])->headers->get('Location'));
        self::assertSame('/lists/'.$list->id.'?page=1&saved=1', $stage->post('/lists/'.$list->id.'?page=-3', ['action' => 'remove', 'member' => 'bob'])->headers->get('Location'));
    }

    public function testTheListIsDeleted(): void
    {
        $stage = new Stage();
        $list = $stage->list('ada', 'Players', 'bob');
        $response = $stage->post('/lists/'.$list->id, ['action' => 'delete']);

        self::assertSame([303, '/lists/?deleted=1'], [$response->getStatusCode(), $response->headers->get('Location')]);
        self::assertSame([], $stage->lists->listsOf('ada'));
    }

    /**
     * @param array<string, string> $fields
     */
    #[DataProvider('badChanges')]
    public function testAChangeThePageDoesNotOffer(array $fields, string $message): void
    {
        $stage = new Stage();
        $list = $stage->list('ada', 'Players', 'bob');

        try {
            $stage->post('/lists/'.$list->id, $fields);
            self::fail('The change is refused.');
        } catch (BadRequestHttpException $badRequestHttpException) {
            self::assertSame($message, $badRequestHttpException->getMessage());
            self::assertSame(['bob'], $stage->lists->members('ada', $list->id));
        }
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function badChanges(): iterable
    {
        yield 'no action' => [[], 'No such change.'];
        yield 'another action' => [['action' => 'share'], 'No such change.'];
        yield 'nobody to take off' => [['action' => 'remove'], 'No such member.'];
        yield 'an expired form' => [['action' => 'delete', '_token' => 'old'], 'The form expired: load the page again.'];
    }

    public function testAVisitorSignsInToChangeAList(): void
    {
        $stage = new Stage(null);
        $list = $stage->list('ada', new ListDefinition('Players', visibility: Visibility::Shared));

        $this->expectException(AccessDeniedException::class);

        $stage->post('/lists/'.$list->id, ['action' => 'delete']);
    }

    #[DataProvider('actions')]
    public function testAnotherMemberChangesNoSharedList(string $action): void
    {
        $stage = new Stage('bob');
        $list = $stage->list('ada', new ListDefinition('Players', visibility: Visibility::Shared), 'bob');

        try {
            $stage->post('/lists/'.$list->id, ['action' => $action, 'member' => 'bob', 'title' => 'Mine', 'visibility' => 'shared']);
            self::fail('The list is not theirs.');
        } catch (NotFoundHttpException) {
            self::assertSame(['bob'], $stage->lists->members('ada', $list->id));
            self::assertSame('Players', $stage->lists->get('ada', $list->id)->definition->title);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function actions(): iterable
    {
        yield 'update' => ['update'];
        yield 'remove' => ['remove'];
        yield 'delete' => ['delete'];
    }

    public function testAListDeletedJustBeforeItsChange(): void
    {
        $stage = new Stage();
        $list = $stage->list();
        $stage->store->before('find', static function (InMemoryUserListsStore $store) use ($list): void {
            $store->delete($list->id);
        }, 1);

        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessageIsOrContains('No such list.');

        $stage->post('/lists/'.$list->id, ['action' => 'update', 'title' => 'Team', 'visibility' => 'private']);
    }

    public function testThePageInFrench(): void
    {
        $stage = new Stage(perPage: 1);
        $stage->translator->setLocale('fr');

        $list = $stage->list('ada', 'Équipe', 'bob', 'cleo');

        self::assertStringContainsString('2 membres', Stage::text($stage->get('/lists/'.$list->id)));
    }
}
