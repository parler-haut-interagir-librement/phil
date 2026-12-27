<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Tests\Unit\Infrastructure\Http;

use Phil\CuratedLists\Access;
use Phil\CuratedLists\AnyMemberPolicy;
use Phil\CuratedLists\CuratedLists;
use Phil\CuratedLists\InMemoryCuratedListsStore;
use Phil\CuratedLists\ItemRef;
use Phil\CuratedLists\ListDefinition;
use Phil\CuratedListsBundle\Infrastructure\Http\ListController;
use Phil\CuratedListsBundle\Infrastructure\Http\ListForm;
use Phil\CuratedListsBundle\Infrastructure\Http\Pages;
use Phil\CuratedListsBundle\Tests\Unit\Fixture\Finder;
use Phil\CuratedListsBundle\Tests\Unit\Fixture\Items;
use Phil\CuratedListsBundle\Tests\Unit\Fixture\Members;
use Phil\CuratedListsBundle\Tests\Unit\Fixture\Stage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * One list: what everyone reads of it, what its curators see besides, and what its owner changes.
 */
#[CoversClass(ListController::class)]
#[CoversClass(ListForm::class)]
#[CoversClass(Pages::class)]
final class ListPageTest extends TestCase
{
    public function testTheOwnerReadsTheirList(): void
    {
        $stage = new Stage(directory: new Members(names: ['cleo' => 'كليو']), items: new Items(labels: ['go' => 'لعبة'], unlinked: ['go']));
        $list = $stage->list('ada', new ListDefinition('Games', "To\nplay"), 'chess');
        $stage->lists->inviteCollaborator('ada', $list->id, 'cleo');
        $stage->lists->acceptInvitation('cleo', $list->id);
        $stage->lists->add('cleo', $list->id, new ItemRef('game', 'go'), "Long\nbut good");

        $response = $stage->get('/lists/'.$list->id);
        $page = $this->page($response);

        self::assertSame(['no-store, private', 'noindex'], [$response->headers->get('Cache-Control'), $response->headers->get('X-Robots-Tag')]);
        self::assertSame('Games', $page->filter('title')->text());
        self::assertStringStartsWith(
            'Games Games To play Private: its curators only 2 entries CHESS · added by ADA Edit لعبة · added by كليو Long but good Edit Download the list (Markdown) Download the list (OPML) My lists Collaborators كليو Remove Identifier of the member A collaborator sees the list',
            Stage::text($response),
        );
        self::assertSame(['Edit “CHESS”', 'Edit “لعبة”'], $page->filter('a[aria-label]')->extract(['aria-label']));
        self::assertSame('Remove كليو from the collaborators', $page->filter('button[aria-label]')->attr('aria-label'));
        self::assertSame(['dismiss', 'invite', 'update', 'delete'], $page->filter('input[name=action]')->extract(['value']));
        self::assertSame(['Games', "To\nplay"], [$page->filter('input[name=title]')->attr('value'), $page->filter('textarea')->text(normalizeWhitespace: false)]);
        self::assertSame(['private'], $page->filter('input[name=access][checked]')->extract(['value']));
        self::assertSame(['https://example.com/games/chess'], $page->filter('a[href^=https]')->extract(['href']));
        self::assertCount(1, $page->filter('ul > li a[href="/members/cleo"]')->first());
        self::assertCount(0, $page->filter('ol, nav, [role=status], [role=alert], [aria-invalid]'));
    }

    public function testAVisitorReadsAPublicListWithoutItsCurators(): void
    {
        $directory = new Members();
        $stage = new Stage(null, $directory);
        $list = $stage->list('ada', new ListDefinition('Games', '', Access::Open), 'chess');
        $stage->lists->inviteCollaborator('ada', $list->id, 'cleo');
        $stage->lists->acceptInvitation('cleo', $list->id);
        $stage->lists->add('cleo', $list->id, new ItemRef('game', 'go'));

        $response = $stage->get('/lists/'.$list->id.'?saved=1');

        self::assertSame('Games Games A list by ADA 2 entries CHESS GO Download the list (Markdown) Download the list (OPML)', Stage::text($response));
        self::assertSame([[['ada'], null]], $directory->asked, 'Nobody else is looked up.');
        self::assertSame(0, $stage->tokens->given, 'A visitor opens no session.');
        self::assertCount(0, $this->page($response)->filter('form, [role=status]'));
    }

    public function testAnOwnerTheDirectoryHidesIsNotNamed(): void
    {
        $stage = new Stage('bob', new Members(['ada']));
        $list = $stage->list('ada', new ListDefinition('Games', '', Access::Closed), 'chess');

        self::assertSame('Games Games 1 entry CHESS Download the list (Markdown) Download the list (OPML) My lists', Stage::text($stage->get('/lists/'.$list->id)));
    }

    public function testACuratorSeesWhomTheDirectoryHidesByTheirIdentifier(): void
    {
        $stage = new Stage('bob', new Members(['ada', 'cleo']));
        $list = $stage->list('ada', 'Games', 'chess');
        $stage->lists->inviteCollaborator('ada', $list->id, 'bob');
        $stage->lists->acceptInvitation('bob', $list->id);
        $stage->lists->inviteCollaborator('ada', $list->id, 'cleo');
        $stage->lists->acceptInvitation('cleo', $list->id);

        $response = $stage->get('/lists/'.$list->id);
        $page = $this->page($response);

        self::assertStringContainsString('A list by ada Private: its curators only 1 entry CHESS · added by ada Edit', Stage::text($response));
        self::assertStringEndsWith('Collaborators BOB cleo Leave the list You will no longer curate this list. What you added stays on it; only its owner can bring you back. Leave the list', Stage::text($response));
        self::assertSame(['leave'], $page->filter('input[name=action]')->extract(['value']));
    }

    public function testMembersWhoseIdentifiersAreDigits(): void
    {
        $stage = new Stage('42', new Members());
        $list = $stage->list('42', 'Games', '7');
        $stage->lists->inviteCollaborator('42', $list->id, '43');
        $stage->lists->acceptInvitation('43', $list->id);

        self::assertStringContainsString('1 entry 7 · added by 42 Edit', Stage::text($stage->get('/lists/'.$list->id)));
        self::assertSame(['43'], $this->page($stage->get('/lists/'.$list->id))->filter('input[name=member][type=hidden]')->extract(['value']));
    }

    public function testAContributorSeesWhatTheyAddedAndNothingOfTheOthers(): void
    {
        $stage = new Stage('bob', new Members(), new Items(['secret', 'taken']), policy: new AnyMemberPolicy());
        $list = $stage->list('ada', new ListDefinition('Games', '', Access::Open), 'chess', 'secret');
        $stage->lists->annotate('ada', $list->id, $stage->entry($list, 'secret')->id, 'Not for them');
        $stage->lists->add('bob', $list->id, new ItemRef('game', 'go'), 'Mine');
        $stage->lists->add('bob', $list->id, new ItemRef('game', 'taken'));

        $response = $stage->get('/lists/'.$list->id);

        self::assertSame('Games Games A list by ADA This list is open. To suggest something for it, choose “Add to a list” where you find it, and paste the address of this page. 4 entries CHESS GO Mine Edit Item no longer available Edit Download the list (Markdown) Download the list (OPML) My lists', Stage::text($response));
        self::assertSame(['Edit “GO”', 'Edit “Item no longer available”'], $this->page($response)->filter('a[aria-label]')->extract(['aria-label']));
    }

    /**
     * @param list<string> $places
     */
    #[TestWith(['ada', ['1', '2', '3']])]
    #[TestWith([null, ['1', '3']])]
    public function testAHiddenItemKeepsItsPlace(?string $viewer, array $places): void
    {
        $stage = new Stage($viewer, items: new Items(['secret']));
        $list = $stage->list('ada', new ListDefinition('Games', '', Access::Closed, true), 'chess', 'secret', 'go');
        $response = $stage->get('/lists/'.$list->id);

        self::assertSame($places, $this->page($response)->filter('ol > li')->extract(['value']));
        self::assertStringContainsString('3 entries', Stage::text($response));
        self::assertStringNotContainsStringIgnoringCase('secret', (string) $response->getContent());
    }

    public function testAPageOfHiddenItemsHasNoEmptyList(): void
    {
        $stage = new Stage(null, items: new Items(['secret']));
        $list = $stage->list('ada', new ListDefinition('Games', '', Access::Closed), 'secret');

        self::assertCount(1, $this->page($stage->get('/lists/'.$list->id))->filter('ul'));
    }

    #[TestWith(['ada', 'There is nothing on this list yet: choose “Add to a list” where you find something for it.'])]
    #[TestWith([null, 'There is nothing on this list.'])]
    public function testAnEmptyList(?string $viewer, string $message): void
    {
        $stage = new Stage($viewer);
        $list = $stage->list('ada', new ListDefinition('Games', '', Access::Closed));
        $response = $stage->get('/lists/'.$list->id);

        self::assertStringContainsString('0 entries '.$message, Stage::text($response));
        self::assertCount(0, $this->page($response)->filter('a[download]'));
    }

    #[TestWith(['open', 'bob', true, true])]
    #[TestWith(['closed', 'bob', true, false])]
    #[TestWith(['open', null, true, false])]
    #[TestWith(['open', 'bob', false, false])]
    #[TestWith(['open', 'ada', true, false])]
    public function testWhoIsToldTheListIsOpen(string $access, ?string $viewer, bool $policy, bool $told): void
    {
        $stage = new Stage($viewer, policy: $policy ? new AnyMemberPolicy() : null);
        $list = $stage->list('ada', new ListDefinition('Games', '', Access::from($access)));

        self::assertSame($told, str_contains(Stage::text($stage->get('/lists/'.$list->id)), 'This list is open.'));
    }

    #[TestWith([null])]
    #[TestWith(['bob'])]
    public function testAPrivateListIsNoList(?string $viewer): void
    {
        $stage = new Stage($viewer);
        $list = $stage->list();

        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessageIsOrContains('No such list.');

        $stage->get('/lists/'.$list->id);
    }

    #[TestWith([true, 'closed', null])]
    #[TestWith([true, 'private', 'noindex'])]
    #[TestWith([false, 'closed', 'noindex'])]
    public function testSearchEnginesReadThePublicListsWhenTheApplicationSaysSo(bool $indexed, string $access, ?string $robots): void
    {
        $stage = new Stage(indexed: $indexed);
        $list = $stage->list('ada', new ListDefinition('Games', '', Access::from($access)));
        $response = $stage->get('/lists/'.$list->id);

        self::assertSame([$robots, 'no-store, private'], [$response->headers->get('X-Robots-Tag'), $response->headers->get('Cache-Control')]);
        self::assertSame('noindex', $stage->get('/lists/')->headers->get('X-Robots-Tag'));
    }

    /**
     * @param list<string> $places
     */
    #[DataProvider('pages')]
    public function testAPageAtATime(string $query, array $places, string $title): void
    {
        $stage = new Stage(perPage: 2);
        $list = $stage->list('ada', new ListDefinition('Games', '', Access::Private, true), 'a', 'b', 'c', 'd', 'e');
        $page = $this->page($stage->get('/lists/'.$list->id.$query));

        self::assertSame($places, $page->filter('ol > li')->extract(['value']));
        self::assertSame($title, $page->filter('title')->text());
        self::assertCount(1, $page->filter('nav [aria-current=page]'));
    }

    /**
     * @return iterable<string, array{string, list<string>, string}>
     */
    public static function pages(): iterable
    {
        yield 'the first' => ['', ['1', '2'], 'Games · page 1 of 3'];
        yield 'the second' => ['?page=2', ['3', '4'], 'Games · page 2 of 3'];
        yield 'the last' => ['?page=3', ['5'], 'Games · page 3 of 3'];
        yield 'past the last' => ['?page=999', ['5'], 'Games · page 3 of 3'];
        yield 'before the first' => ['?page=-1', ['1', '2'], 'Games · page 1 of 3'];
    }

    public function testOneEntryPastAPageMakesAnother(): void
    {
        $stage = new Stage(perPage: 3);
        $list = $stage->list('ada', 'Games', 'a', 'b', 'c', 'd');

        self::assertSame('Games · page 2 of 2', $this->page($stage->get('/lists/'.$list->id.'?page=2'))->filter('title')->text());
    }

    public function testTheLinksKeepTheList(): void
    {
        $stage = new Stage(perPage: 1);
        $list = $stage->list('ada', 'Games', 'a', 'b', 'c');

        self::assertSame(['/lists/'.$list->id.'?page=1', '/lists/'.$list->id.'?page=3'], $this->page($stage->get('/lists/'.$list->id.'?page=2'))->filter('nav a')->extract(['href']));
    }

    public function testEachMemberIsLookedUpOnce(): void
    {
        $directory = new Members();
        $stage = new Stage(directory: $directory);
        $list = $stage->list('ada', 'Games', 'a', 'b');
        $stage->get('/lists/'.$list->id);

        self::assertSame([[['ada'], 'ada'], [['ada'], 'ada']], $directory->asked);
    }

    public function testTheOwnerChangesTheirList(): void
    {
        $stage = new Stage();
        $list = $stage->list('ada', 'Games', 'chess');
        $response = $stage->post('/lists/'.$list->id, ['action' => 'update', 'title' => 'Board games', 'description' => 'To play', 'access' => 'closed', 'ranked' => '1']);

        self::assertSame([303, '/lists/'.$list->id.'?saved=1'], [$response->getStatusCode(), $response->headers->get('Location')]);
        self::assertEquals(new ListDefinition('Board games', 'To play', Access::Closed, true), $stage->lists->get('ada', $list->id)->definition);
        self::assertSame('Your changes are saved.', $this->page($stage->get('/lists/'.$list->id.'?saved=1'))->filter('[role=status]')->text());
        self::assertCount(0, $this->page($stage->get('/lists/'.$list->id.'?saved=0'))->filter('[role=status]'));
    }

    public function testAChangeRefusedIsShownAsItWasSent(): void
    {
        $stage = new Stage();
        $list = $stage->list();
        $response = $stage->post('/lists/'.$list->id.'?saved=1', ['action' => 'update', 'title' => '', 'description' => 'Sent', 'access' => 'closed']);
        $page = $this->page($response);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('The title is 1 to 100 characters on one line.', $page->filter('[role=alert]')->text());
        self::assertSame(['', 'Sent'], [$page->filter('input[name=title]')->attr('value'), $page->filter('textarea')->text()]);
        self::assertSame('Games', $page->filter('h1')->text());
        self::assertSame('', $page->filter('#phil-curated-lists-member')->attr('value'));
        self::assertCount(0, $page->filter('[role=status]'));
        self::assertSame('Games', $stage->lists->get('ada', $list->id)->definition->title);
    }

    public function testAnOpenListStaysOpenWithoutAPolicy(): void
    {
        $stage = new Stage();
        $list = $stage->list('ada', new ListDefinition('Games', '', Access::Open));
        $form = ['action' => 'update', 'title' => 'Games', 'access' => 'open'];

        self::assertSame(['private', 'closed', 'open'], $this->page($stage->get('/lists/'.$list->id))->filter('input[name=access]')->extract(['value']));
        self::assertSame(303, $stage->post('/lists/'.$list->id, $form)->getStatusCode());

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessageIsOrContains('No such access.');

        $stage->post('/lists/'.$stage->list()->id, $form);
    }

    public function testWithoutAFinderTheOwnerTypesAnIdentifier(): void
    {
        $stage = new Stage();
        $list = $stage->list();
        $response = $stage->post('/lists/'.$list->id, ['action' => 'invite', 'member' => ' bob ']);

        self::assertSame([303, '/lists/'.$list->id.'?saved=1'], [$response->getStatusCode(), $response->headers->get('Location')]);
        self::assertSame(303, $stage->post('/lists/'.$list->id, ['action' => 'invite', 'member' => 'bob'])->getStatusCode(), 'Invited already.');
        self::assertSame(['bob'], $stage->lists->get('ada', $list->id)->invited);
    }

    public function testAFinderTakesAName(): void
    {
        $finder = new Finder(['Bob B.' => 'bob']);
        $stage = new Stage(finder: $finder);
        $list = $stage->list();
        $stage->post('/lists/'.$list->id, ['action' => 'invite', 'member' => ' Bob B. ']);

        self::assertSame([['Bob B.', 'ada']], $finder->asked);
        self::assertSame(['bob'], $stage->lists->get('ada', $list->id)->invited);
        self::assertSame('Name of the member', $this->page($stage->get('/lists/'.$list->id))->filter('label[for=phil-curated-lists-member]')->text());
    }

    #[DataProvider('strangers')]
    public function testACollaboratorRefused(string $name, ?Finder $finder, string $message): void
    {
        $stage = new Stage(directory: new Members(['ghost']), finder: $finder);
        $list = $stage->list();
        $response = $stage->post('/lists/'.$list->id, ['action' => 'invite', 'member' => $name]);
        $page = $this->page($response);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame($message, $page->filter('[role=alert]')->text());
        self::assertSame('phil-curated-lists-member-help phil-curated-lists-error', $page->filter('#phil-curated-lists-member[aria-invalid=true]')->attr('aria-describedby'));
        self::assertSame('Games', $page->filter('input[name=title]')->attr('value'));
        self::assertCount(1, $page->filter('[aria-invalid]'));
        self::assertSame([], $stage->lists->get('ada', $list->id)->invited);

        if (mb_check_encoding($name, 'UTF-8')) {
            self::assertSame($name, $page->filter('#phil-curated-lists-member')->attr('value'));
        }
    }

    /**
     * @return iterable<string, array{string, ?Finder, string}>
     */
    public static function strangers(): iterable
    {
        $unknown = 'No member goes by this name.';
        $owner = 'You already curate this list, as its owner.';

        yield 'nobody named' => ['', new Finder(['' => 'bob']), $unknown];
        yield 'a name nobody has' => ['Nobody', new Finder([]), $unknown];
        yield 'a name too long' => [str_repeat('é', 192), new Finder([str_repeat('é', 192) => 'bob']), $unknown];
        yield 'a name that is not UTF-8' => ["a\xFFb", new Finder(["a\xFFb" => 'bob']), $unknown];
        yield 'the owner by their name' => ['Ada', new Finder(['Ada' => 'ada']), $owner];
        yield 'the owner by their identifier' => ['ada', null, $owner];
        yield 'an email address' => ['bob@example.com', null, $unknown];
        yield 'someone the directory leaves out' => ['ghost', null, $unknown];
        yield 'someone found, whom the directory leaves out' => ['Ghost', new Finder(['Ghost' => 'ghost']), $unknown];
    }

    public function testTheLongestNameIsLookedFor(): void
    {
        $finder = new Finder([str_repeat('é', 191) => 'bob']);
        $stage = new Stage(finder: $finder);
        $list = $stage->list();
        $stage->post('/lists/'.$list->id, ['action' => 'invite', 'member' => str_repeat('é', 191)]);

        self::assertSame(['bob'], $stage->lists->get('ada', $list->id)->invited);
    }

    public function testTheOwnerSeesWhomTheyInvitedAndWithdraws(): void
    {
        $stage = new Stage(directory: new Members(['ghost']));
        $list = $stage->list('ada', new ListDefinition('Games', '', Access::Closed));
        $stage->lists->inviteCollaborator('ada', $list->id, 'cleo');
        $stage->lists->acceptInvitation('cleo', $list->id);
        $stage->lists->inviteCollaborator('ada', $list->id, 'bob');
        $stage->lists->inviteCollaborator('ada', $list->id, 'ghost');

        $response = $stage->get('/lists/'.$list->id);
        self::assertStringContainsString('Collaborators CLEO Remove Invited, without an answer yet BOB Withdraw ghost Withdraw Identifier of the member', Stage::text($response));
        self::assertCount(1, $this->page($response)->filter('button[aria-label="Withdraw the invitation of BOB"]'));

        foreach (['cleo', 'bob', null] as $viewer) {
            $stage->member = $viewer;
            self::assertStringNotContainsStringIgnoringCase('bob', Stage::text($stage->get('/lists/'.$list->id)), 'The invited member has not agreed to be seen.');
        }

        $stage->member = 'ada';

        foreach (['bob', 'ghost'] as $member) {
            self::assertSame(303, $stage->post('/lists/'.$list->id, ['action' => 'dismiss', 'member' => $member])->getStatusCode());
        }

        self::assertSame([['cleo'], []], [$stage->lists->get('ada', $list->id)->collaborators, $stage->lists->get('ada', $list->id)->invited]);
        self::assertStringNotContainsString('Invited, without', Stage::text($stage->get('/lists/'.$list->id)));
    }

    public function testAnInvitedMemberDoesNotSeeAPrivateList(): void
    {
        $stage = new Stage('bob');
        $list = $stage->list('ada');
        $stage->lists->inviteCollaborator('ada', $list->id, 'bob');

        $this->expectException(NotFoundHttpException::class);

        $stage->get('/lists/'.$list->id);
    }

    public function testWhoeverJustAcceptedIsTold(): void
    {
        $stage = new Stage('bob');
        $list = $stage->list('ada', new ListDefinition('Games', '', Access::Closed));
        self::assertCount(0, $this->page($stage->get('/lists/'.$list->id.'?joined=1'))->filter('[role=status]'));

        $stage->lists->inviteCollaborator('ada', $list->id, 'bob');
        $stage->lists->acceptInvitation('bob', $list->id);

        self::assertSame('You now curate this list.', $this->page($stage->get('/lists/'.$list->id.'?joined=1'))->filter('[role=status]')->text());
        self::assertCount(0, $this->page($stage->get('/lists/'.$list->id.'?joined=2'))->filter('[role=status]'));
    }

    public function testTheCollaboratorTooMany(): void
    {
        $stage = new Stage();
        $list = $stage->list();

        foreach (range(1, CuratedLists::MAX_COLLABORATORS) as $number) {
            $stage->lists->inviteCollaborator('ada', $list->id, 'member-'.$number);
            $stage->lists->acceptInvitation('member-'.$number, $list->id);
        }

        $page = $this->page($stage->post('/lists/'.$list->id, ['action' => 'invite', 'member' => 'bob']));

        self::assertSame('This list already has 20 collaborators and invited members, the most allowed.', $page->filter('[role=alert]')->text());
        self::assertSame('bob', $page->filter('#phil-curated-lists-member[aria-invalid=true]')->attr('value'));
    }

    public function testTheOwnerSendsACollaboratorAway(): void
    {
        $stage = new Stage();
        $list = $stage->list();
        $stage->lists->inviteCollaborator('ada', $list->id, 'bob');
        $stage->lists->acceptInvitation('bob', $list->id);

        $response = $stage->post('/lists/'.$list->id, ['action' => 'dismiss', 'member' => 'bob']);

        self::assertSame([303, '/lists/'.$list->id.'?saved=1'], [$response->getStatusCode(), $response->headers->get('Location')]);
        self::assertSame([], $stage->lists->get('ada', $list->id)->collaborators);

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessageIsOrContains('No such member.');

        $stage->post('/lists/'.$list->id, ['action' => 'dismiss', 'member' => 'bob@example.com']);
    }

    public function testACollaboratorLeaves(): void
    {
        $stage = new Stage('bob');
        $list = $stage->list('ada');
        $stage->lists->inviteCollaborator('ada', $list->id, 'bob');
        $stage->lists->acceptInvitation('bob', $list->id);

        $response = $stage->post('/lists/'.$list->id, ['action' => 'leave']);

        self::assertSame([303, '/lists/?left=1'], [$response->getStatusCode(), $response->headers->get('Location')]);
        self::assertSame([], $stage->lists->get('ada', $list->id)->collaborators);
    }

    public function testTheOwnerDeletesTheirList(): void
    {
        $stage = new Stage();
        $list = $stage->list('ada', 'Games', 'chess');
        $response = $stage->post('/lists/'.$list->id, ['action' => 'delete']);

        self::assertSame([303, '/lists/?deleted=1'], [$response->getStatusCode(), $response->headers->get('Location')]);
        self::assertSame([], $stage->lists->listsOf('ada'));
    }

    #[DataProvider('trespasses')]
    public function testWhatOneMayNotDoIsNoList(string $member, string $action): void
    {
        $stage = new Stage($member);
        $list = $stage->list('ada', new ListDefinition('Games', '', Access::Closed));
        $stage->lists->inviteCollaborator('ada', $list->id, 'cleo');
        $stage->lists->acceptInvitation('cleo', $list->id);

        $before = $stage->lists->get('ada', $list->id);

        try {
            $stage->post('/lists/'.$list->id, ['action' => $action, 'title' => '', 'access' => 'closed', 'member' => 'cleo']);
            self::fail('This change is not theirs.');
        } catch (NotFoundHttpException $notFoundHttpException) {
            self::assertSame('No such list.', $notFoundHttpException->getMessage());
            self::assertEquals($before, $stage->lists->get('ada', $list->id));
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function trespasses(): iterable
    {
        foreach (['update', 'invite', 'dismiss', 'delete', 'unknown'] as $action) {
            yield 'a collaborator: '.$action => ['cleo', $action];
            yield 'a stranger: '.$action => ['bob', $action];
        }

        yield 'a stranger who leaves' => ['bob', 'leave'];
        yield 'the owner who leaves' => ['ada', 'leave'];
    }

    public function testAnUnknownChange(): void
    {
        $stage = new Stage();
        $list = $stage->list();

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessageIsOrContains('No such change.');

        $stage->post('/lists/'.$list->id, ['action' => 'archive']);
    }

    public function testAVisitorSignsInBeforeAnyChange(): void
    {
        $stage = new Stage(null);
        $list = $stage->list('ada', new ListDefinition('Games', '', Access::Open));

        $this->expectException(AccessDeniedException::class);

        $stage->post('/lists/'.$list->id, ['action' => 'leave']);
    }

    public function testAFormWithoutItsTokenChangesNothing(): void
    {
        $stage = new Stage();
        $list = $stage->list();

        try {
            $stage->post('/lists/'.$list->id, ['action' => 'delete', '_token' => '']);
            self::fail('The token is missing.');
        } catch (BadRequestHttpException) {
            self::assertCount(1, $stage->lists->listsOf('ada'));
        }
    }

    #[TestWith(['update'])]
    #[TestWith(['invite'])]
    #[TestWith(['dismiss'])]
    public function testAListDeletedMeanwhile(string $action): void
    {
        $stage = new Stage();
        $list = $stage->list();
        $stage->store->before('find', static fn (InMemoryCuratedListsStore $store) => $store->delete($list->id), 1);

        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessageIsOrContains('No such list.');

        $stage->post('/lists/'.$list->id, ['action' => $action, 'title' => 'Games', 'access' => 'private', 'member' => 'bob']);
    }

    public function testTheLayoutOfTheApplicationShowsWhatItsBlocksLetIn(): void
    {
        $page = $this->page(new Stage(layout: '<title>{% block title %}{% endblock %} - Club</title><body>{% block main %}{% endblock %}</body>')->get('/lists/'));
        self::assertSame(['My lists - Club', 'My lists'], [$page->filter('title')->text(), $page->filter('h1')->text()]);

        $without = $this->page(new Stage(layout: '<title>{% block title %}{% endblock %}</title><body>{% block body %}{% endblock %}</body>')->get('/lists/'));
        self::assertSame(['My lists', ''], [$without->filter('title')->text(), $without->filter('body')->text()]);
    }

    public function testThePageInFrench(): void
    {
        $stage = new Stage();
        $stage->translator->setLocale('fr');

        $list = $stage->list('ada', 'Jeux', 'chess');

        self::assertStringContainsString('Privée', Stage::text($stage->get('/lists/'.$list->id)));
    }

    private function page(Response $response): Crawler
    {
        return new Crawler((string) $response->getContent());
    }
}
