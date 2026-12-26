<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Tests\Unit\Infrastructure\Http;

use Phil\UserLists\Contract\MembershipPolicyInterface;
use Phil\UserLists\InMemoryUserListsStore;
use Phil\UserLists\ListDefinition;
use Phil\UserLists\UserList;
use Phil\UserLists\UserLists;
use Phil\UserLists\Visibility;
use Phil\UserListsBundle\Infrastructure\Http\AddToListsController;
use Phil\UserListsBundle\Infrastructure\Http\ListForm;
use Phil\UserListsBundle\Infrastructure\Http\Pages;
use Phil\UserListsBundle\Tests\Unit\Fixture\Members;
use Phil\UserListsBundle\Tests\Unit\Fixture\Stage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * "Add to lists", from a member's profile.
 */
#[CoversClass(AddToListsController::class)]
#[CoversClass(ListForm::class)]
#[CoversClass(Pages::class)]
final class AddToListsPageTest extends TestCase
{
    public function testABoxForEachOfTheViewersLists(): void
    {
        $stage = new Stage(directory: new Members());
        $friends = $stage->list('ada', 'Friends', 'bob', 'cleo');
        $players = $stage->list('ada', new ListDefinition('Players', visibility: Visibility::Shared));
        $stage->list('dan', 'Not hers', 'bob');
        $response = $stage->get('/lists/add/bob');
        $page = $this->page($response);

        self::assertStringContainsString('Add BOB to lists Add BOB to lists My lists Friends · 2 members · private Players · 0 members · shared Or on a new private list, titled (optional) Save BOB My lists', Stage::text($response));
        self::assertSame([$friends->id, $players->id], $page->filter('input[name="lists[]"]')->extract(['value']));
        self::assertSame([$friends->id], $page->filter('input[name="lists[]"][checked]')->extract(['value']));
        self::assertSame([$friends->id], $page->filter('input[name="before[]"]')->extract(['value']));
        self::assertSame('', $page->filter('#phil-user-lists-new')->attr('value'));
        self::assertCount(0, $page->filter('[role=status], [role=alert], [aria-invalid]'));
    }

    public function testWithoutAListThereIsStillTheNewOne(): void
    {
        $page = $this->page(new Stage()->get('/lists/add/bob'));

        self::assertCount(0, $page->filter('fieldset'));
        self::assertCount(1, $page->filter('#phil-user-lists-new'));
        self::assertSame(['/lists/'], $page->filter('a')->extract(['href']));
    }

    #[DataProvider('identifiers')]
    public function testAnyIdentifierOfTheApplication(string $member, string $path): void
    {
        $stage = new Stage(directory: new Members());
        $list = $stage->list();
        $action = $this->page($stage->get('/lists/add/'.$path))->filter('form')->attr('action');

        self::assertSame('/lists/add/'.$path, $action);
        self::assertSame('/lists/add/'.$path.'?saved=1', $stage->post($action, ['lists' => [$list->id]])->headers->get('Location'));
        self::assertSame([$member], $stage->lists->members('ada', $list->id));
        self::assertStringContainsString('Your changes are saved.', Stage::text($stage->get('/lists/add/'.$path.'?saved=1')));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function identifiers(): iterable
    {
        yield 'a word' => ['bob', 'bob'];
        yield 'a number' => ['42', '42'];
        yield 'with a slash' => ['club/bob', 'club/bob'];
        yield 'with a percent sign' => ['100%25', '100%2525'];
        yield 'with a space' => ['bob b', 'bob%20b'];
        yield 'with an accent' => ['zoé', 'zo%C3%A9'];
        yield 'with dots' => ['bob..b', 'bob..b'];
    }

    #[DataProvider('dots')]
    public function testAnIdentifierThatIsAStepOfAPathHasNoPage(string $path): void
    {
        $this->expectException(ResourceNotFoundException::class);

        new Stage()->get('/lists/add/'.$path);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function dots(): iterable
    {
        yield 'a dot' => ['%2E'];
        yield 'two dots' => ['%2E%2E'];
        yield 'two dots further' => ['club/%2E%2E/bob'];
    }

    #[DataProvider('nobodies')]
    public function testWhoCannotBeListedHasNoPage(string $path): void
    {
        $stage = new Stage(directory: new Members(['hidden']));

        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessageIsOrContains('No such member.');

        $stage->get('/lists/add/'.$path);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nobodies(): iterable
    {
        yield 'the viewer' => ['ada'];
        yield 'a member the directory leaves out' => ['hidden'];
        yield 'an email address' => ['bob@example.com'];
        yield 'an identifier too long' => [str_repeat('a', 192)];
    }

    public function testAVisitorSignsInFirst(): void
    {
        $this->expectException(AccessDeniedException::class);

        new Stage(null)->get('/lists/add/bob');
    }

    public function testTheBoxesTickedAndCleared(): void
    {
        $stage = new Stage();
        $left = $stage->list('ada', 'Left', 'bob');
        $joined = $stage->list('ada', 'Joined');
        $elsewhere = $stage->list('ada', 'Ticked from another page', 'bob');

        $response = $stage->post('/lists/add/bob', ['before' => [$left->id], 'lists' => [$joined->id], 'new_title' => ' ']);

        self::assertSame(303, $response->getStatusCode());
        self::assertSame([$joined->id, $elsewhere->id], $this->listsOf($stage, 'bob'));
        self::assertCount(3, $stage->lists->listsOf('ada'));
    }

    public function testANewPrivateList(): void
    {
        $stage = new Stage();
        $stage->post('/lists/add/bob', ['new_title' => 'Players']);

        $list = $stage->lists->listsOf('ada')[0];
        self::assertEquals(new ListDefinition('Players'), $list->definition);
        self::assertSame(['bob'], $stage->lists->members('ada', $list->id));
    }

    public function testATitleRefusedKeepsTheBoxesAsSent(): void
    {
        $stage = new Stage();
        $left = $stage->list('ada', 'Left', 'bob');
        $ticked = $stage->list('ada', 'Ticked');
        $response = $stage->post('/lists/add/bob?saved=1', ['before' => [$left->id], 'lists' => [$ticked->id], 'new_title' => str_repeat('a', 101)]);
        $page = $this->page($response);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('The title is 1 to 100 characters on one line.', $page->filter('[role=alert]')->text());
        self::assertSame(['new_title'], $page->filter('[aria-invalid=true][aria-describedby="phil-user-lists-error"]')->extract(['name']));
        self::assertSame(str_repeat('a', 101), $page->filter('#phil-user-lists-new')->attr('value'));
        self::assertSame([$ticked->id], $page->filter('input[name="lists[]"][checked]')->extract(['value']));
        self::assertSame([$left->id], $page->filter('input[name="before[]"]')->extract(['value']));
        self::assertCount(0, $page->filter('[role=status]'));
        self::assertSame([$left->id], $this->listsOf($stage, 'bob'));
    }

    public function testAListOfSomeoneElseIsNoneOfTheirs(): void
    {
        $stage = new Stage();
        $hers = $stage->list();
        $other = $stage->list('dan', new ListDefinition('Shared', visibility: Visibility::Shared));

        self::assertSame('One of these lists no longer exists: check the boxes again.', $this->refusal($stage, ['lists' => [$hers->id, $other->id]]));
        self::assertSame([], $stage->lists->members('dan', $other->id));
        self::assertSame([], $stage->lists->members('ada', $hers->id));
    }

    public function testValuesNoBoxHoldsAreLeftOut(): void
    {
        $stage = new Stage();
        $list = $stage->list();
        $other = $stage->list('dan', 'His', 'bob');

        $response = $stage->post('/lists/add/bob', ['before' => [$other->id, ['nested']], 'lists' => ['x', $list->id."\n", 'x'.$list->id, [$list->id], $list->id, $list->id]]);

        self::assertSame(303, $response->getStatusCode());
        self::assertSame(['bob'], $stage->lists->members('ada', $list->id));
        self::assertSame(['bob'], $stage->lists->members('dan', $other->id));
    }

    public function testAtMostAHundredValuesAreRead(): void
    {
        $stage = new Stage();
        $read = $stage->list('ada', 'Read');
        $past = $stage->list('ada', 'Past the bound');
        $stage->post('/lists/add/bob', ['lists' => [...array_fill(0, UserLists::MAX_LISTS - 1, 'x'), $read->id, $past->id]]);

        self::assertSame([$read->id], $this->listsOf($stage, 'bob'));
    }

    public function testBoxesSentAsTextAreRefused(): void
    {
        $stage = new Stage();
        $list = $stage->list();

        $this->expectException(BadRequestException::class);

        $stage->post('/lists/add/bob', ['lists' => $list->id]);
    }

    public function testAnExpiredForm(): void
    {
        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessageIsOrContains('The form expired');

        new Stage()->post('/lists/add/bob', ['new_title' => 'Players', '_token' => '']);
    }

    public function testAMemberRefusedWithoutTheReason(): void
    {
        $policy = self::createStub(MembershipPolicyInterface::class);
        $policy->method('mayAdd')->willReturn(false);
        $stage = new Stage(policy: $policy);

        self::assertSame('This member cannot be put on your lists.', $this->refusal($stage, ['lists' => [$stage->list()->id]]));
        self::assertSame([], $this->listsOf($stage, 'bob'));
    }

    public function testTheHundredthListIsTheLast(): void
    {
        $stage = new Stage();
        $lists = $this->fill($stage, UserLists::MAX_LISTS - 1);

        self::assertSame(303, $stage->post('/lists/add/bob', ['new_title' => 'The hundredth'])->getStatusCode());
        self::assertSame('You already keep 100 lists, the most allowed: delete one first.', $this->refusal($stage, ['lists' => [$lists[0]->id], 'new_title' => 'One more'], 'new_title'));
        self::assertNotContains($lists[0]->id, $this->listsOf($stage, 'bob'), 'Nothing is written.');
        self::assertSame(303, $stage->post('/lists/add/bob', ['lists' => [$lists[0]->id]])->getStatusCode(), 'The lists already kept still take members.');
    }

    public function testTheLastPlaceTakenMeanwhileIsNamedAsTheListsBound(): void
    {
        $stage = new Stage();
        $this->fill($stage, UserLists::MAX_LISTS - 1);
        $stage->store->before('add', $this->another(...));

        self::assertSame('You already keep 100 lists, the most allowed: delete one first.', $this->refusal($stage, ['new_title' => 'Too late'], 'new_title'));
    }

    public function testAListThatIsFull(): void
    {
        $stage = new Stage();
        $list = $stage->list();
        $this->crowd($stage, $list);

        self::assertSame('One of these lists already holds 5000 members, the most allowed.', $this->refusal($stage, ['lists' => [$list->id], 'new_title' => 'Players']));
    }

    public function testAFullListIsNamedEvenWhenTheOwnerKeepsAHundred(): void
    {
        $stage = new Stage();
        $list = $this->fill($stage, UserLists::MAX_LISTS)[0];
        $this->crowd($stage, $list);

        self::assertSame('One of these lists already holds 5000 members, the most allowed.', $this->refusal($stage, ['lists' => [$list->id]]));
    }

    public function testAListDeletedJustBeforeTheAddition(): void
    {
        $stage = new Stage();
        $list = $stage->list();
        $stage->store->before('find', static function (InMemoryUserListsStore $store) use ($list): void {
            $store->delete($list->id);
        });

        self::assertSame('One of these lists no longer exists: check the boxes again.', $this->refusal($stage, ['lists' => [$list->id]]));
    }

    /**
     * What the page answers when it refuses a change, and the field it names.
     *
     * @param array<string, mixed> $fields
     */
    private function refusal(Stage $stage, array $fields, ?string $field = null): string
    {
        $response = $stage->post('/lists/add/bob', $fields);
        $page = $this->page($response);
        self::assertSame(422, $response->getStatusCode());
        self::assertSame(null === $field ? [] : [$field], $page->filter('[aria-invalid]')->extract(['name']));

        return $page->filter('[role=alert]')->text();
    }

    /**
     * @return non-empty-list<UserList>
     */
    private function fill(Stage $stage, int $lists): array
    {
        $made = [$stage->list('ada', 'List 1')];

        for ($i = 2; $i <= $lists; ++$i) {
            $made[] = $stage->list('ada', 'List '.$i);
        }

        return $made;
    }

    private function crowd(Stage $stage, UserList $list): void
    {
        $stage->store->addMembers($list->id, array_map(static fn (int $i): string => 'member-'.$i, range(1, UserLists::MAX_MEMBERS)), UserLists::MAX_MEMBERS);
    }

    private function another(InMemoryUserListsStore $store): void
    {
        $list = $store->listsOf('ada')[0];
        $store->add(new UserList('01JD5Z0000000000000000000A', 'ada', $list->definition, $list->createdAt, $list->updatedAt), UserLists::MAX_LISTS);
    }

    /**
     * @return list<string>
     */
    private function listsOf(Stage $stage, string $member): array
    {
        return array_map(static fn (UserList $list): string => $list->id, $stage->lists->listsContaining('ada', $member));
    }

    private function page(Response $response): Crawler
    {
        return new Crawler((string) $response->getContent());
    }
}
