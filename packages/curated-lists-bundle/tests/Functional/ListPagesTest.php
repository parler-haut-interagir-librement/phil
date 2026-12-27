<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Tests\Functional;

use Doctrine\DBAL\Schema\Name\OptionallyQualifiedName;
use Override;
use Phil\CuratedLists\Access;
use Phil\CuratedLists\CuratedList;
use Phil\CuratedLists\CuratedLists;
use Phil\CuratedLists\Entry;
use Phil\CuratedLists\ItemRef;
use Phil\CuratedLists\ListDefinition;
use Phil\CuratedListsBundle\Infrastructure\Privacy\CuratedListsPrivacy;
use Phil\CuratedListsBundle\Tests\Functional\App\TestKernel;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The pages through a kernel: the firewall, the session, the headers Symfony adds, and the tables the ORM makes.
 */
#[CoversNothing]
final class ListPagesTest extends WebTestCase
{
    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    public function testAMemberMakesAListFillsItAndDeletesIt(): void
    {
        $browser = $this->browser('ada');
        $browser->request('GET', '/lists/');
        $browser->submitForm('Create the list', ['title' => 'Games', 'access' => 'closed', 'ranked' => '1']);
        self::assertResponseStatusCodeSame(303);
        $browser->followRedirect();
        self::assertSelectorTextSame('[role=status]', 'Your changes are saved.');
        self::assertSelectorTextSame('h1', 'Games');
        $list = $this->lists()->listsOf('ada')[0];

        foreach (['chess', 'club/échecs', '42'] as $game) {
            $browser->request('GET', '/lists/add/game/'.str_replace('%2F', '/', rawurlencode($game)));
            self::assertResponseIsSuccessful();
            $browser->submitForm('Add', ['lists' => [$list->id], 'note' => 'Note of '.$game]);
            self::assertResponseStatusCodeSame(303);
        }

        self::assertSame(['chess', 'club/échecs', '42'], $this->games($list));

        $browser->request('GET', '/lists/'.$list->id.'?page=2');
        self::assertSelectorTextSame('ol > li[value="3"] bdi', '42');
        $browser->clickLink('Edit');
        $browser->submitForm('Move', ['place' => '1']);
        self::assertResponseRedirects('/lists/'.$list->id.'?page=1&saved=1');
        self::assertSame(['42', 'chess', 'club/échecs'], $this->games($list));

        $browser->followRedirect();
        $browser->clickLink('Edit');
        $browser->submitForm('Remove from the list');
        self::assertSame(['chess', 'club/échecs'], $this->games($list));

        $browser->followRedirect();
        $browser->submitForm('Invite the member', ['member' => 'Bob']);
        self::assertSame([[], ['bob']], [$this->lists()->get('ada', $list->id)->collaborators, $this->lists()->get('ada', $list->id)->invited]);

        $browser->followRedirect();
        $browser->submitForm('Delete for good');
        $browser->followRedirect();
        self::assertSelectorTextSame('[role=status]', 'The list is deleted.');
        self::assertSame([], $this->lists()->listsOf('ada'));
    }

    public function testAnInvitedMemberAcceptsFromTheirLists(): void
    {
        $browser = $this->browser('bob');
        $list = $this->lists()->create('ada', new ListDefinition('Games'));
        $this->lists()->inviteCollaborator('ada', $list->id, 'bob');

        $browser->request('GET', '/lists/'.$list->id);
        self::assertResponseStatusCodeSame(404);

        $browser->request('GET', '/lists/');
        $browser->submitForm('Accept');
        self::assertResponseRedirects('/lists/'.$list->id.'?joined=1');
        $browser->followRedirect();
        self::assertSelectorTextSame('[role=status]', 'You now curate this list.');
        self::assertSame(['bob'], $this->lists()->get('ada', $list->id)->collaborators);
    }

    public function testAMemberAddsToTheOpenListOfAnother(): void
    {
        $browser = $this->browser('bob');
        $list = $this->open();
        $browser->request('GET', '/lists/add/game/risk');
        $browser->submitForm('Add', ['open_list' => 'http://localhost/lists/'.$list->id.'?page=2']);

        self::assertResponseStatusCodeSame(303);
        $entry = $this->lists()->entryOf('bob', $list->id, new ItemRef('game', 'risk'));
        self::assertInstanceOf(Entry::class, $entry);
        self::assertSame('bob', $entry->addedBy);
    }

    public function testATokenOfAnotherSessionIsRefused(): void
    {
        $browser = $this->browser('ada');
        $browser->request('GET', '/lists/');
        $browser->request('POST', '/lists/', ['title' => 'Games', 'access' => 'private', '_token' => 'made-up']);

        self::assertResponseStatusCodeSame(400);
        self::assertSame([], $this->lists()->listsOf('ada'));
    }

    #[DataProvider('pagesOfAMember')]
    public function testAVisitorIsAskedToSignIn(string $path): void
    {
        $browser = $this->browser();
        $list = $this->open();
        $browser->request('GET', strtr($path, ['{list}' => $list->id, '{entry}' => $this->lists()->entries(null, $list->id)[0]->id]));

        self::assertResponseStatusCodeSame(401);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pagesOfAMember(): iterable
    {
        yield 'the lists' => ['/lists/'];
        yield 'add to a list' => ['/lists/add/game/chess'];
        yield 'an entry' => ['/lists/{list}/entries/{entry}'];
    }

    #[DataProvider('openPages')]
    public function testAPublicListOpensNoSessionToAVisitor(string $path): void
    {
        $browser = $this->browser();
        $browser->request('GET', strtr($path, ['{list}' => $this->open()->id]));

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $browser->getResponse()->headers->get('Cache-Control'));
        self::assertResponseHeaderSame('X-Robots-Tag', 'noindex');
        self::assertResponseNotHasHeader('Set-Cookie');
        self::assertStringNotContainsString('<form', (string) $browser->getResponse()->getContent());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function openPages(): iterable
    {
        yield 'the list' => ['/lists/{list}'];
        yield 'in these lists' => ['/lists/with/game/chess'];
        yield 'the Markdown' => ['/lists/{list}/export.md'];
        yield 'the OPML' => ['/lists/{list}/export.opml'];
    }

    #[DataProvider('everyPage')]
    public function testTheSessionOfAMemberKeepsThePagesOutOfCaches(string $path): void
    {
        $browser = $this->browser('ada');
        $list = $this->open();
        $browser->request('GET', strtr($path, ['{list}' => $list->id, '{entry}' => $this->lists()->entries(null, $list->id)[0]->id]));

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $browser->getResponse()->headers->get('Cache-Control'));
        self::assertResponseHeaderSame('X-Robots-Tag', 'noindex');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function everyPage(): iterable
    {
        yield from self::pagesOfAMember();
        yield from self::openPages();
    }

    public function testAPrivateListIsNoListToAnyoneElse(): void
    {
        $browser = $this->browser('bob');
        $list = $this->lists()->create('ada', new ListDefinition('Private'));
        $entry = $this->lists()->add('ada', $list->id, new ItemRef('game', 'chess'));

        foreach (['', '/entries/'.$entry->id, '/export.md', '/export.opml'] as $page) {
            $browser->request('GET', '/lists/'.$list->id.$page);
            self::assertResponseStatusCodeSame(404);
        }
    }

    #[DataProvider('wrongRequests')]
    public function testAWrongRequestIsTheReadersMistake(string $path, int $status): void
    {
        $browser = $this->browser('ada');
        $browser->request('GET', \sprintf($path, $this->open()->id));

        self::assertResponseStatusCodeSame($status);
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function wrongRequests(): iterable
    {
        yield 'a page that is a word' => ['/lists/%s?page=abc', 400];
        yield 'an enormous page' => ['/lists/%s?page=99999999999999999999', 400];
        yield 'a page past the last' => ['/lists/%s?page=999', 200];
        yield 'a page before the first' => ['/lists/%s?page=-1', 200];
        yield 'a nested page' => ['/lists/%s?page[]=1', 400];
        yield 'a page of an item that is a word' => ['/lists/with/game/chess?page=abc', 400];
        yield 'an item that is not shown' => ['/lists/add/game/secret', 404];
        yield 'an item too long' => ['/lists/with/game/'.str_repeat('a', 192), 404];
        yield 'an unknown export' => ['/lists/%s/export.html', 404];
        yield 'a list in lowercase' => ['/lists/01jd5z0000000000000000000a', 404];
        yield 'a list that never was' => ['/lists/01JD5Z0000000000000000000A', 404];
    }

    public function testANestedFieldIsTheSendersMistake(): void
    {
        $browser = $this->browser('ada');
        $browser->request('GET', '/lists/');

        $token = $browser->getCrawler()->filter('input[name=_token]')->attr('value');
        $browser->request('POST', '/lists/', ['title' => ['nested'], 'access' => 'private', '_token' => $token]);

        self::assertResponseStatusCodeSame(400);
    }

    public function testAnEmailAddressAsAUserIdentifierNamesTheSetting(): void
    {
        $browser = $this->browser('ada@example.com');
        $browser->request('GET', '/lists/');

        self::assertResponseStatusCodeSame(500);
    }

    public function testThePagesFollowTheLanguageOfTheReader(): void
    {
        $browser = $this->browser('ada');
        $browser->request('GET', '/lists/', server: ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertSelectorTextSame('h1', 'Mes listes');
        self::assertSelectorExists('html[lang=fr]');
    }

    public function testTheTablesAreThoseOfTheStore(): void
    {
        $this->browser('ada');
        $tables = array_map(static fn (OptionallyQualifiedName $table): string => trim($table->toString(), '"'), $this->kernel()->connection()->createSchemaManager()->introspectTableNames());

        self::assertSame([], array_diff(['phil_curated_list', 'phil_curated_list_collaborator', 'phil_curated_list_entry', 'phil_curated_list_owner'], $tables));
    }

    public function testTheExportAndTheErasureOfAMember(): void
    {
        $this->browser(environment: 'full');
        $lists = $this->lists();
        $list = $this->open();
        $lists->add('bob', $list->id, new ItemRef('game', 'risk'));
        $lists->inviteCollaborator('ada', $list->id, 'bob');
        $lists->acceptInvitation('bob', $list->id);

        $privacy = self::getContainer()->get(CuratedListsPrivacy::class);
        self::assertInstanceOf(CuratedListsPrivacy::class, $privacy);

        self::assertSame(['contributions', 'collaborations'], array_keys($privacy->export(DataSubject::fromString('bob'))));
        $privacy->erase(DataSubject::fromString('bob'));
        self::assertSame(['chess', 'secret', 'go'], $this->games($list));
        self::assertSame([], $lists->get('ada', $list->id)->collaborators);
    }

    /**
     * @return list<string>
     */
    private function games(CuratedList $list): array
    {
        return array_map(static fn (Entry $entry): string => $entry->item->id, $this->lists()->entries('ada', $list->id));
    }

    private function open(): CuratedList
    {
        $lists = $this->lists();
        $list = $lists->create('ada', new ListDefinition('Games', 'To play', Access::Open));

        foreach (['chess', 'secret', 'go'] as $game) {
            $lists->add('ada', $list->id, new ItemRef('game', $game));
        }

        return $list;
    }

    private function browser(?string $member = null, string $environment = 'test'): KernelBrowser
    {
        $browser = self::createClient(['environment' => $environment], null === $member ? [] : ['PHP_AUTH_USER' => $member, 'PHP_AUTH_PW' => 'pass']);
        $browser->disableReboot();
        $this->kernel()->resetDatabase();

        return $browser;
    }

    private function kernel(): TestKernel
    {
        self::assertInstanceOf(TestKernel::class, self::$kernel);

        return self::$kernel;
    }

    private function lists(): CuratedLists
    {
        $lists = self::getContainer()->get(CuratedLists::class);
        self::assertInstanceOf(CuratedLists::class, $lists);

        return $lists;
    }
}
