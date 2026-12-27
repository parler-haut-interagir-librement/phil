<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Tests\Unit\Infrastructure\Http;

use Closure;
use Phil\CuratedLists\Access;
use Phil\CuratedLists\AnyMemberPolicy;
use Phil\CuratedLists\Contract\ContributionPolicyInterface;
use Phil\CuratedLists\CuratedList;
use Phil\CuratedLists\CuratedLists;
use Phil\CuratedLists\CuratorsOnlyPolicy;
use Phil\CuratedLists\InMemoryCuratedListsStore;
use Phil\CuratedLists\ItemRef;
use Phil\CuratedLists\ListDefinition;
use Phil\CuratedListsBundle\Infrastructure\Http\AddToListController;
use Phil\CuratedListsBundle\Infrastructure\Http\ListForm;
use Phil\CuratedListsBundle\Infrastructure\Http\Pages;
use Phil\CuratedListsBundle\Tests\Unit\Fixture\Items;
use Phil\CuratedListsBundle\Tests\Unit\Fixture\Stage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * "Add to a list", from an item's page.
 */
#[CoversClass(AddToListController::class)]
#[CoversClass(ListForm::class)]
#[CoversClass(Pages::class)]
final class AddToListPageTest extends TestCase
{
    public function testABoxForEachListThatLacksTheItem(): void
    {
        $stage = new Stage();
        $stage->list('bob', new ListDefinition('Hers to read', '', Access::Open), 'chess');

        $holds = $stage->list('ada', 'Holds it', 'chess');
        $lacks = $stage->list('ada', new ListDefinition('Lacks it', '', Access::Closed), 'go');
        $shared = $stage->list('bob', 'Ours');
        $stage->lists->inviteCollaborator('bob', $shared->id, 'ada');
        $stage->lists->acceptInvitation('ada', $shared->id);

        $response = $stage->get('/lists/add/game/chess');
        $page = $this->page($response);

        self::assertSame(['no-store, private', 'noindex'], [$response->headers->get('Cache-Control'), $response->headers->get('X-Robots-Tag')]);
        self::assertSame('Add “CHESS” to a list Add “CHESS” to a list Already on these lists Holds it · Edit My lists Lacks it · closed Ours · private A new private list, titled (optional) Note to go with it (optional) Add CHESS In these lists My lists', Stage::text($response));
        self::assertSame([$lacks->id, $shared->id], $page->filter('input[name="lists[]"]')->extract(['value']));
        self::assertSame(['/lists/'.$holds->id, '/lists/'.$holds->id.'/entries/'.$stage->entry($holds, 'chess')->id, 'https://example.com/games/chess', '/lists/with/game/chess', '/lists/'], $page->filter('a')->extract(['href']));
        self::assertSame(['Edit its entry on “Holds it”'], $page->filter('a[aria-label]')->extract(['aria-label']));
        self::assertCount(0, $page->filter('[checked], [role=status], [role=alert], [aria-invalid]'));
    }

    public function testWithoutAListThereIsStillTheNewOne(): void
    {
        $stage = new Stage(items: new Items(unlinked: ['chess']), policy: new AnyMemberPolicy());
        $page = $this->page($stage->get('/lists/add/game/chess?saved=1'));

        self::assertCount(0, $page->filter('fieldset, h2'));
        self::assertSame(['new_title', 'open_list'], $page->filter('input:not([type=hidden])')->extract(['name']));
        self::assertSame('It is on the list.', $page->filter('[role=status]')->text());
        self::assertSame(['/lists/with/game/chess', '/lists/'], $page->filter('a')->extract(['href']));
    }

    #[DataProvider('identifiers')]
    public function testTheIdentifierOfAnItem(string $id, string $path): void
    {
        $stage = new Stage();
        $list = $stage->list();
        $response = $stage->post('/lists/add/game/'.$path, ['lists' => [$list->id]]);

        self::assertSame([303, '/lists/add/game/'.$path.'?saved=1'], [$response->getStatusCode(), $response->headers->get('Location')]);
        self::assertSame([$id], $stage->games($list));
        self::assertSame('/lists/add/game/'.$path, $this->page($stage->get('/lists/add/game/'.$path))->filter('form')->attr('action'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function identifiers(): iterable
    {
        yield 'digits' => ['42', '42'];
        yield 'with a slash' => ['club/chess', 'club/chess'];
        yield 'with a percent sign' => ['100%25', '100%2525'];
        yield 'with a space' => ['go fish', 'go%20fish'];
        yield 'with an accent' => ['échecs', '%C3%A9checs'];
        yield 'with dots' => ['go..fish', 'go..fish'];
    }

    #[TestWith(['%2E'])]
    #[TestWith(['%2E%2E'])]
    #[TestWith(['club/%2E%2E/chess'])]
    public function testAnIdentifierThatIsAStepOfAPathHasNoPage(string $path): void
    {
        $this->expectException(ResourceNotFoundException::class);

        new Stage()->get('/lists/add/game/'.$path);
    }

    public function testAnItemThatIsNotShownHasNoPage(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessageIsOrContains('No such item.');

        new Stage(items: new Items(['hidden']))->get('/lists/add/game/hidden');
    }

    public function testAVisitorSignsInFirst(): void
    {
        $this->expectException(AccessDeniedException::class);

        new Stage(null)->get('/lists/add/game/chess');
    }

    public function testSeveralListsAndANewOneUnderTheSameNote(): void
    {
        $stage = new Stage(policy: new AnyMemberPolicy());
        $own = $stage->list();
        $shared = $stage->list('bob', 'Ours');
        $stage->lists->inviteCollaborator('bob', $shared->id, 'ada');
        $stage->lists->acceptInvitation('ada', $shared->id);

        $open = $stage->list('cleo', new ListDefinition('Open', '', Access::Open));
        $response = $stage->post('/lists/add/game/chess', ['lists' => [$own->id, $shared->id], 'open_list' => 'https://example.com/lists/'.$open->id, 'new_title' => ' New ', 'note' => ' Short ']);

        self::assertSame(303, $response->getStatusCode());
        $new = $stage->lists->listsOf('ada')[1];
        self::assertEquals(new ListDefinition('New'), $new->definition);

        foreach ([$own, $shared, $open, $new] as $list) {
            self::assertSame(['Short', 'ada'], [$stage->entry($list, 'chess')->note, $stage->entry($list, 'chess')->addedBy]);
        }
    }

    #[DataProvider('addresses')]
    public function testTheAddressOfAnOpenList(string $address): void
    {
        $stage = new Stage(policy: new AnyMemberPolicy());
        $open = $stage->list('bob', new ListDefinition('Open', '', Access::Open));

        self::assertSame(303, $stage->post('/lists/add/game/chess', ['open_list' => \sprintf($address, $open->id)])->getStatusCode());
        self::assertSame(['chess'], $stage->games($open));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function addresses(): iterable
    {
        yield 'its identifier alone' => ['%s'];
        yield 'with spaces around' => [' %s '];
        yield 'a path' => ['/lists/%s'];
        yield 'an address with a query' => ['https://example.com/lists/%s?page=2'];
        yield 'an address with a fragment' => ['https://example.com/lists/%s#main'];
        yield 'one of its pages' => ['https://example.com/lists/%s/export.md'];
        yield 'under another host, never read' => ['https://elsewhere.example/%s'];
        yield 'the longest address' => ['/'.str_repeat('a', 2020).'/%s'];
    }

    #[DataProvider('wrongAddresses')]
    public function testAnAddressThatLeadsToNoListTheyMaySee(string $address): void
    {
        $stage = new Stage(policy: new AnyMemberPolicy());
        $private = $stage->list('bob', 'Private')->id;
        $open = $stage->list('bob', new ListDefinition('Open', '', Access::Open))->id;
        $sent = strtr($address, ['{private}' => $private, '{open}' => $open, '{lowercase}' => strtolower($open)]);
        $response = $stage->post('/lists/add/game/chess', ['open_list' => $sent, 'note' => 'Kept']);
        $page = $this->page($response);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('This is not the address of a list you can see.', $page->filter('[role=alert]')->text());
        self::assertSame([['open_list', $sent]], $page->filter('[aria-invalid=true][aria-describedby="phil-curated-lists-error"]')->extract(['name', 'value']));
        self::assertSame('Kept', $page->filter('textarea')->text());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function wrongAddresses(): iterable
    {
        yield 'a private list' => ['https://example.com/lists/{private}'];
        yield 'a list that never was' => ['https://example.com/lists/01JD5Z0000000000000000000A'];
        yield 'words' => ['the list of Bob'];
        yield 'an identifier inside a word' => ['/lists/x{open}'];
        yield 'an identifier that goes on' => ['/lists/{open}0'];
        yield 'in lowercase' => ['/lists/{lowercase}'];
        yield 'an address too long' => ['/'.str_repeat('a', 2021).'/{open}'];
    }

    public function testAnAddressIsNotReadWithoutAPolicy(): void
    {
        $stage = new Stage();
        $open = $stage->list('bob', new ListDefinition('Open', '', Access::Open));

        self::assertSame('Choose at least one list.', $this->refusal($stage, ['open_list' => $open->id]));
        self::assertCount(0, $this->page($stage->get('/lists/add/game/chess'))->filter('#phil-curated-lists-open'));
    }

    public function testTheAddressOfAListTickedTooIsAddedOnce(): void
    {
        $stage = new Stage(policy: new AnyMemberPolicy());
        $own = $stage->list();

        self::assertSame(303, $stage->post('/lists/add/game/chess', ['lists' => [$own->id], 'open_list' => $own->id])->getStatusCode());
        self::assertSame(['chess'], $stage->games($own));
    }

    public function testAnAddressRefusedSaysWhichListAndWhy(): void
    {
        $stage = new Stage(policy: new class implements ContributionPolicyInterface {
            public function mayContribute(string $member, CuratedList $list): bool
            {
                return 'Strict' !== $list->definition->title;
            }
        });
        $strict = $stage->list('bob', new ListDefinition('Strict', '', Access::Open));
        $closed = $stage->list('bob', new ListDefinition('Closed', '', Access::Closed));
        $holds = $stage->list('bob', new ListDefinition('Holds it', '', Access::Open), 'chess');

        self::assertSame('You cannot add to “Strict”.', $this->refusal($stage, ['open_list' => $strict->id], 'open_list'));
        self::assertSame('You cannot add to “Closed”.', $this->refusal($stage, ['open_list' => $closed->id], 'open_list'));
        self::assertSame('It is already on “Holds it”.', $this->refusal($stage, ['open_list' => $holds->id], 'open_list'));
        self::assertSame([], [...$stage->games($strict), ...$stage->games($closed)]);
    }

    public function testNothingChosen(): void
    {
        $stage = new Stage(policy: new CuratorsOnlyPolicy());

        self::assertSame('Choose at least one list.', $this->refusal($stage, []));
        self::assertSame('Choose at least one list.', $this->refusal($stage, ['new_title' => ' ', 'open_list' => ' ', 'note' => 'Kept']));
    }

    public function testAListOfSomeoneElseIsNoneOfTheirs(): void
    {
        $stage = new Stage(policy: new AnyMemberPolicy());
        $own = $stage->list();
        $other = $stage->list('bob', new ListDefinition('Open', '', Access::Open));

        self::assertSame('One of these lists no longer exists: check your choices again.', $this->refusal($stage, ['lists' => [$own->id, $other->id]]));
        self::assertSame([], [...$stage->games($own), ...$stage->games($other)]);
    }

    public function testValuesNoBoxHoldsAreLeftOut(): void
    {
        $stage = new Stage();
        $list = $stage->list();
        $other = $stage->list('ada', 'Other');
        $response = $stage->post('/lists/add/game/chess', ['lists' => ['x', $list->id."\n", 'x'.$list->id, [$other->id], $list->id, $list->id]]);

        self::assertSame(303, $response->getStatusCode());
        self::assertSame(['chess'], $stage->games($list));
        self::assertSame([], $stage->games($other));
    }

    public function testANoteRefusedAddsNothing(): void
    {
        $stage = new Stage();
        $list = $stage->list();
        $note = str_repeat('é', 1001);
        $response = $stage->post('/lists/add/game/chess?saved=1', ['lists' => [$list->id], 'new_title' => 'New', 'note' => $note]);
        $page = $this->page($response);

        self::assertSame('The note is up to 1000 characters, without control characters.', $page->filter('[role=alert]')->text());
        self::assertSame(['note'], $page->filter('[aria-invalid=true][aria-describedby="phil-curated-lists-error"]')->extract(['name']));
        self::assertSame([$note, 'New', [$list->id]], [$page->filter('textarea')->text(), $page->filter('#phil-curated-lists-new')->attr('value'), $page->filter('input[checked]')->extract(['value'])]);
        self::assertCount(0, $page->filter('[role=status]'));
        self::assertSame([], $stage->games($list));
        self::assertCount(1, $stage->lists->listsOf('ada'));
    }

    public function testATitleRefusedAddsNothing(): void
    {
        $stage = new Stage();
        $list = $stage->list();

        self::assertSame('The title is 1 to 100 characters on one line.', $this->refusal($stage, ['lists' => [$list->id], 'new_title' => str_repeat('a', 101)], 'new_title'));
        self::assertSame([], $stage->games($list));
    }

    public function testTheListTooMany(): void
    {
        $stage = new Stage();
        $list = $stage->list();

        for ($made = 1; $made < CuratedLists::MAX_LISTS; ++$made) {
            $stage->list();
        }

        self::assertSame('You already own 200 lists, the most allowed: delete one first.', $this->refusal($stage, ['lists' => [$list->id], 'new_title' => 'New'], 'new_title'));
        self::assertSame([], $stage->games($list), 'Nothing is added before the refusal.');
        self::assertSame(303, $stage->post('/lists/add/game/chess', ['lists' => [$list->id]])->getStatusCode());
    }

    public function testEveryListOfAMemberWithAsManyAsTheyMayIsOffered(): void
    {
        $stage = new Stage();

        for ($made = 0; $made < CuratedLists::MAX_LISTS; ++$made) {
            $stage->list();
            $theirs = $stage->list('bob');
            $stage->lists->inviteCollaborator('bob', $theirs->id, 'ada');
            $stage->lists->acceptInvitation('ada', $theirs->id);
        }

        $page = $this->page($stage->get('/lists/add/game/chess'));
        self::assertCount(400, $page->filter('input[name="lists[]"]'));

        $sent = $page->filter('input[name="lists[]"]')->extract(['value']);
        self::assertSame(303, $stage->post('/lists/add/game/chess', ['lists' => $sent])->getStatusCode());
        self::assertCount(400, $stage->lists->listsContaining('ada', new ItemRef('game', 'chess')));

        $theirs = $stage->list('cleo');
        $stage->lists->inviteCollaborator('cleo', $theirs->id, 'ada');
        $stage->lists->acceptInvitation('ada', $theirs->id);
        self::assertCount(0, $this->page($stage->get('/lists/add/game/chess'))->filter('input[name="lists[]"]'), 'The list past the bound is not offered.');
    }

    public function testAListThatIsFull(): void
    {
        $stage = new Stage();
        $full = $stage->list('ada', 'Full', ...array_map(static fn (int $number): string => 'game-'.$number, range(1, CuratedLists::MAX_ENTRIES)));
        $other = $stage->list();

        self::assertSame('“Full” already holds 1000 entries, the most allowed.', $this->refusal($stage, ['lists' => [$full->id, $other->id]]));
        self::assertSame(['chess'], $stage->games($other), 'The other additions stay.');
        self::assertCount(1, $this->page($stage->get('/lists/add/game/chess'))->filter('input[name="lists[]"]'));
    }

    /**
     * @param Closure(InMemoryCuratedListsStore, CuratedList): void $other
     */
    #[DataProvider('meanwhiles')]
    public function testAnotherRequestPassedFirst(string $method, int $calls, Closure $other, string $message): void
    {
        $stage = new Stage();
        $list = $stage->list();
        $stage->store->before($method, static fn (InMemoryCuratedListsStore $store) => $other($store, $list), $calls);

        self::assertSame($message, $this->refusal($stage, ['lists' => [$list->id]]));
    }

    /**
     * @return iterable<string, array{string, int, Closure(InMemoryCuratedListsStore, CuratedList): void, string}>
     */
    public static function meanwhiles(): iterable
    {
        yield 'the list was deleted' => ['find', 0, static function (InMemoryCuratedListsStore $store, CuratedList $list): void {
            $store->delete($list->id);
        }, 'One of these lists no longer exists: check your choices again.'];

        yield 'the list took the item' => ['addEntry', 0, static function (InMemoryCuratedListsStore $store, CuratedList $list): void {
            new CuratedLists($store, new MockClock())->add('ada', $list->id, new ItemRef('game', 'chess'));
        }, 'It is already on “Games”.'];
    }

    public function testTheLastPlaceForAListWasTakenMeanwhile(): void
    {
        $stage = new Stage();
        $stage->store->before('add', static function (InMemoryCuratedListsStore $store): void {
            $lists = new CuratedLists($store, new MockClock());

            for ($made = 0; $made < CuratedLists::MAX_LISTS; ++$made) {
                $lists->create('ada', new ListDefinition('Games'));
            }
        });

        self::assertSame('You already own 200 lists, the most allowed: delete one first.', $this->refusal($stage, ['new_title' => 'New'], 'new_title'));
    }

    public function testTheNewListWasDeletedMeanwhile(): void
    {
        $stage = new Stage();
        $stage->store->before('find', static function (InMemoryCuratedListsStore $store): void {
            $store->delete($store->listsOf('ada')[0]->id);
        });

        self::assertSame('One of these lists no longer exists: check your choices again.', $this->refusal($stage, ['new_title' => 'New']));
    }

    public function testAListDeletedWhileThePageIsMadeIsLeftOut(): void
    {
        $stage = new Stage();
        $gone = $stage->list('ada', 'Gone', 'chess');
        $kept = $stage->list('ada', 'Kept', 'chess');
        $stage->store->before('find', static fn (InMemoryCuratedListsStore $store) => $store->delete($gone->id));

        self::assertSame(['/lists/'.$kept->id], \array_slice($this->page($stage->get('/lists/add/game/chess'))->filter('h2 + ul a:first-child')->extract(['href']), 0, 1));
    }

    #[TestWith(['lists', 'text'])]
    #[TestWith(['note', ['nested']])]
    #[TestWith(['new_title', ['nested']])]
    #[TestWith(['open_list', ['nested']])]
    public function testAFieldOfAnotherKind(string $field, mixed $value): void
    {
        $this->expectException(BadRequestException::class);

        new Stage(policy: new AnyMemberPolicy())->post('/lists/add/game/chess', [$field => $value]);
    }

    public function testAFormWithoutItsTokenAddsNothing(): void
    {
        $stage = new Stage();
        $list = $stage->list();

        try {
            $stage->post('/lists/add/game/chess', ['lists' => [$list->id], '_token' => '']);
            self::fail('The token is missing.');
        } catch (BadRequestHttpException) {
            self::assertSame([], $stage->games($list));
        }
    }

    /**
     * The message of a form refused, which names its field when there is one.
     *
     * @param array<string, mixed> $fields
     */
    private function refusal(Stage $stage, array $fields, ?string $field = null): string
    {
        $response = $stage->post('/lists/add/game/chess', $fields);
        $page = $this->page($response);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(null === $field ? [] : [$field], $page->filter('[aria-invalid=true]')->extract(['name']));

        return $page->filter('[role=alert]')->text();
    }

    private function page(Response $response): Crawler
    {
        return new Crawler((string) $response->getContent());
    }
}
