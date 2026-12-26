<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Tests\Functional;

use Doctrine\DBAL\Schema\Name\OptionallyQualifiedName;
use Override;
use Phil\FollowBundle\Application\Follows;
use Phil\FollowBundle\Domain\Status\FollowLevel;
use Phil\NotificationsBundle\Domain\ValueObject\SubjectReference;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\UserBlocks\UserBlocks;
use Phil\UserLists\Exception\MemberRefused;
use Phil\UserLists\ListDefinition;
use Phil\UserLists\UserList;
use Phil\UserLists\UserLists;
use Phil\UserLists\Visibility;
use Phil\UserListsBundle\Infrastructure\Privacy\UserListsPrivacy;
use Phil\UserListsBundle\Tests\Functional\App\TestKernel;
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
        $browser->submitForm('Create the list', ['title' => 'Friends', 'visibility' => 'shared', 'replies_policy' => 'none']);
        self::assertResponseStatusCodeSame(303);
        $browser->followRedirect();
        self::assertSelectorTextSame('[role=status]', 'Your changes are saved.');
        self::assertSelectorTextSame('h1', 'Friends');
        $list = $this->lists()->listsOf('ada')[0];

        foreach (['bob', 'club/zoé', '42'] as $member) {
            $browser->request('GET', '/lists/add/'.str_replace('%2F', '/', rawurlencode($member)));
            self::assertResponseIsSuccessful();
            $browser->submitForm('Save', ['lists' => [$list->id]]);
            self::assertResponseStatusCodeSame(303);
        }

        self::assertSame(['bob', 'club/zoé', '42'], $this->lists()->members('ada', $list->id));

        $browser->request('GET', '/lists/'.$list->id.'?page=2');
        self::assertSelectorTextSame('main ul bdi', '42');
        $browser->submitForm('Remove');
        $browser->followRedirect();
        self::assertSelectorTextContains('h2', '2 members');

        $browser->submitForm('Delete for good');
        $browser->followRedirect();
        self::assertSelectorTextSame('[role=status]', 'The list is deleted.');
        self::assertSame([], $this->lists()->listsOf('ada'));
    }

    public function testATokenOfAnotherSessionIsRefused(): void
    {
        $browser = $this->browser('ada');
        $browser->request('GET', '/lists/');
        $browser->request('POST', '/lists/', ['title' => 'Friends', 'visibility' => 'private', 'replies_policy' => 'none', '_token' => 'made-up']);

        self::assertResponseStatusCodeSame(400);
        self::assertSame([], $this->lists()->listsOf('ada'));
    }

    #[DataProvider('pagesOfAMember')]
    public function testAVisitorIsAskedToSignIn(string $path): void
    {
        $browser = $this->browser();
        $list = $this->shared();
        $browser->request('GET', \sprintf($path, $list->id));

        self::assertResponseStatusCodeSame(401);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pagesOfAMember(): iterable
    {
        yield 'the lists' => ['/lists/'];
        yield 'add to lists' => ['/lists/add/bob'];
        yield 'the JSON' => ['/lists/export.json'];
        yield 'the CSV' => ['/lists/%s/members.csv'];
    }

    #[DataProvider('openPages')]
    public function testASharedListOpensNoSessionToAVisitor(string $path): void
    {
        $browser = $this->browser();
        $browser->request('GET', \sprintf($path, $this->shared()->id));

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $browser->getResponse()->headers->get('Cache-Control'));
        self::assertResponseHeaderSame('X-Robots-Tag', 'noindex');
        self::assertResponseNotHasHeader('Set-Cookie');
        self::assertSelectorNotExists('form');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function openPages(): iterable
    {
        yield 'the list' => ['/lists/%s'];
        yield 'its feed' => ['/lists/%s/feed'];
    }

    #[DataProvider('everyPage')]
    public function testTheSessionOfAMemberKeepsThePagesOutOfCaches(string $path): void
    {
        $browser = $this->browser('ada');
        $browser->request('GET', \sprintf($path, $this->shared()->id));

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

        foreach (['', '/feed', '/members.csv'] as $page) {
            $browser->request('GET', '/lists/'.$list->id.$page);
            self::assertResponseStatusCodeSame(404);
        }
    }

    #[DataProvider('wrongRequests')]
    public function testAWrongRequestIsTheReadersMistake(string $path, int $status): void
    {
        $browser = $this->browser('ada');
        $browser->request('GET', \sprintf($path, $this->shared()->id));

        self::assertResponseStatusCodeSame($status);
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function wrongRequests(): iterable
    {
        yield 'a page that is a word' => ['/lists/%s?page=two', 400];
        yield 'an enormous page' => ['/lists/%s?page=99999999999999999999', 400];
        yield 'a page past the last' => ['/lists/%s?page=999', 200];
        yield 'a nested page' => ['/lists/%s?page[]=1', 400];
        yield 'a nested cursor' => ['/lists/%s/feed?after[]=1', 400];
        yield 'a cursor too long' => ['/lists/%s/feed?after='.str_repeat('a', 256), 400];
        yield 'a member the directory leaves out' => ['/lists/add/ghost', 404];
        yield 'oneself' => ['/lists/add/ada', 404];
        yield 'an address for a member' => ['/lists/add/bob@example.com', 404];
        yield 'a list in lowercase' => ['/lists/01jd5z0000000000000000000a', 404];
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

        self::assertSame([], array_diff(['phil_user_list', 'phil_user_list_member', 'phil_user_list_owner'], $tables));
    }

    public function testTheExportAndTheErasureOfAMember(): void
    {
        $this->browser(environment: 'full');
        $connection = $this->kernel()->connection();
        $lists = $this->lists();
        $list = $lists->create('ada', new ListDefinition('Friends'));
        $connection->insert('phil_user_list_member', ['list_id' => $list->id, 'member_id' => 'bob', 'position' => 1]);
        $privacy = self::getContainer()->get(UserListsPrivacy::class);
        self::assertInstanceOf(UserListsPrivacy::class, $privacy);

        self::assertSame(['on_lists_of_others' => 1], $privacy->export(DataSubject::fromString('bob')));
        $privacy->erase(DataSubject::fromString('bob'));
        self::assertSame([], $lists->members('ada', $list->id));
    }

    public function testOnlyWhomTheOwnerFollowsAndNobodyBlocked(): void
    {
        $this->browser(environment: 'full');
        $container = self::getContainer();
        $follows = $container->get(Follows::class);
        $blocks = $container->get(UserBlocks::class);
        self::assertInstanceOf(Follows::class, $follows);
        self::assertInstanceOf(UserBlocks::class, $blocks);
        $list = $this->lists()->create('ada', new ListDefinition('Friends'))->id;

        self::assertFalse($this->takes($list, 'cleo'), 'Not followed.');
        $follows->follow('ada', new SubjectReference('member', 'cleo'));
        self::assertTrue($this->takes($list, 'cleo'));

        $follows->follow('ada', new SubjectReference('member', 'bob'));
        self::assertFalse($this->takes($list, 'bob'), 'His approval is awaited.');

        $follows->follow('ada', new SubjectReference('member', 'dan'), FollowLevel::Ignoring);
        self::assertFalse($this->takes($list, 'dan'), 'Ignored.');

        $follows->follow('ada', new SubjectReference('member', 'eve'));
        $blocks->block('eve', 'ada');
        self::assertFalse($this->takes($list, 'eve'), 'She blocks the owner.');
    }

    private function takes(string $list, string $member): bool
    {
        try {
            return $this->lists()->add('ada', $list, $member);
        } catch (MemberRefused) {
            return false;
        }
    }

    private function shared(): UserList
    {
        $lists = $this->lists();
        $list = $lists->create('ada', new ListDefinition('Friends', visibility: Visibility::Shared));
        $lists->addMany('ada', $list->id, ['bob', 'cleo', 'layla']);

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

    private function lists(): UserLists
    {
        $lists = self::getContainer()->get(UserLists::class);
        self::assertInstanceOf(UserLists::class, $lists);

        return $lists;
    }
}
