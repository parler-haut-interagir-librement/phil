<?php

declare(strict_types=1);

namespace Phil\HelpdeskBundle\Tests\Functional;

use Doctrine\DBAL\Connection;
use Override;
use Phil\ConversationBundle\Application\Conversations;
use Phil\ConversationBundle\Domain\Exception\WritingRefused;
use Phil\ConversationBundle\Domain\ValueObject\ConversationId;
use Phil\ConversationBundle\Infrastructure\Doctrine\ConversationTables;
use Phil\DevTools\Testing\QueryBudget;
use Phil\HelpdeskBundle\Infrastructure\Doctrine\HelpdeskTables;
use Phil\HelpdeskBundle\Tests\Functional\App\TestKernel;
use Phil\HelpdeskBundle\Tests\Unit\Fixture\Desk;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * The help desk in an application: a member opens a request, an agent of its queue reads it on the desk, answers with a
 * canned reply, the member answers back, the agent resolves and the member closes it; an agent of another queue does not
 * see it, a member sees only their own requests, the forms refuse a request without the token; the desk grafted on an
 * EasyAdmin dashboard.
 */
#[CoversNothing]
final class HelpdeskBundleTest extends WebTestCase
{
    use QueryBudget;

    private const array SAME_SITE = ['HTTP_ORIGIN' => 'http://localhost', 'HTTP_REFERER' => 'http://localhost/help/'];

    private KernelBrowser $client;

    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();

        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->assertInstanceOf(Connection::class, $connection);
        $schemaManager = $connection->createSchemaManager();

        foreach ([HelpdeskTables::AGENT, HelpdeskTables::MAIL, HelpdeskTables::TICKET, ConversationTables::RECEPTION, ConversationTables::MESSAGE, ConversationTables::PARTICIPANT, ConversationTables::CONVERSATION] as $table) {
            if ($schemaManager->tablesExist([$table])) {
                $schemaManager->dropTable($table);
            }
        }

        Desk::create($connection);
    }

    public function testTheListsReadAFixedNumberOfQueries(): void
    {
        for ($opened = 0; $opened < 5; ++$opened) {
            $this->open('ada', 'billing');
        }

        $requests = $this->assertQueryBudget(1, fn (): Crawler => $this->client->request('GET', '/help/'));
        self::assertCount(5, $requests->filter('.phil-helpdesk__request'));

        $this->signIn('agent-1');
        $desk = $this->assertQueryBudget(1, fn (): Crawler => $this->client->request('GET', '/desk/'));
        self::assertCount(5, $desk->filter('.phil-helpdesk__desk tbody tr'));
    }

    public function testARequestGoesFromTheMemberToTheAgentAndBack(): void
    {
        $this->signIn('ada');
        $crawler = $this->client->request('GET', '/help/new');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('select[data-slot="select"][name="queue"] option[value="tech"]');
        self::assertSelectorExists('input[data-slot="input"][name="subject"]');

        $form = $crawler->filter('form.phil-helpdesk__new')->form(['queue' => 'billing', 'subject' => 'Wrong invoice', 'body' => 'I was charged twice.']);
        $this->client->submit($form, [], self::SAME_SITE);
        self::assertResponseStatusCodeSame(303);
        $request = (string) $this->client->getResponse()->headers->get('Location');
        self::assertMatchesRegularExpression('#^/help/[0-9a-f-]{36}$#', $request);
        $id = substr($request, \strlen('/help/'));

        $this->client->request('GET', '/help/');
        self::assertSelectorTextContains('.phil-helpdesk__request [data-slot="badge"]', 'New');

        $this->signIn('agent-1');
        $this->client->request('GET', '/desk/');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.phil-helpdesk__desk tbody', 'ada');
        self::assertSelectorTextContains('.phil-helpdesk__desk tbody', 'Billing');
        self::assertSelectorTextContains('.phil-helpdesk__desk tbody', 'Nobody');

        $crawler = $this->client->request('GET', '/desk/'.$id);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.phil-conversation__body', 'I was charged twice.');
        self::assertSelectorExists('select[name="canned_reply"] option[value="thanks"]');
        self::assertSelectorNotExists('select[name="queue"]', 'an agent of one queue moves a request nowhere');

        $form = $crawler->filter('form.phil-helpdesk__reply')->form(['canned_reply' => 'thanks']);
        $this->client->submit($form, [], self::SAME_SITE);
        self::assertResponseRedirects('/desk/'.$id.'/canned-reply?reply=thanks', 303);
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.phil-helpdesk__canned', 'your request about billing is in good hands.');
        self::assertSelectorNotExists('[role="alert"]');
        $this->client->submit($crawler->filter('form.phil-helpdesk__send-canned')->form(), [], self::SAME_SITE);
        self::assertResponseRedirects('/desk/'.$id, 303);
        $this->client->request('GET', '/desk/'.$id);
        self::assertSelectorTextContains('.phil-conversation__message:last-child .phil-conversation__body', 'Thank you for your patience: your request about billing is in good hands.');
        self::assertSelectorTextContains('.phil-helpdesk__ticket', 'Waiting for an answer');
        self::assertSelectorTextContains('.phil-helpdesk__ticket', 'agent-1');
        self::assertSelectorTextContains('.phil-helpdesk__actions', 'Unassign');

        $this->signIn('ada');
        $crawler = $this->client->request('GET', $request);
        self::assertSelectorCount(2, '.phil-conversation__message');
        $form = $crawler->filter('form.phil-helpdesk__answer')->form(['body' => 'Thanks, any news?']);
        $this->client->submit($form, [], self::SAME_SITE);
        self::assertResponseRedirects($request, 303);
        $this->client->request('GET', $request);
        self::assertSelectorTextContains('.phil-helpdesk__summary', 'Open');

        $this->signIn('agent-1');
        $this->client->request('POST', '/desk/'.$id.'/transition/resolve', ['_token' => 'csrf-token'], server: self::SAME_SITE);
        self::assertResponseRedirects('/desk/'.$id, 303);

        $this->signIn('ada');
        $this->client->request('POST', $request.'/withdraw', ['_token' => 'csrf-token'], server: self::SAME_SITE);
        self::assertResponseRedirects($request, 303);
        $this->client->request('GET', $request);
        self::assertSelectorTextContains('.phil-helpdesk__closed', 'This request is closed.');
        self::assertSelectorNotExists('form.phil-helpdesk__answer');

        $this->client->request('POST', $request.'/withdraw', ['_token' => 'csrf-token'], server: self::SAME_SITE);
        self::assertResponseStatusCodeSame(422);
        $this->client->request('POST', $request.'/answer', ['_token' => 'csrf-token', 'body' => 'Late'], server: self::SAME_SITE);
        self::assertResponseStatusCodeSame(422);
    }

    public function testOnlyAPostMarksTheConversationRead(): void
    {
        $id = $this->open('ada', 'billing');
        $this->signIn('agent-1');
        $this->client->request('POST', '/desk/'.$id.'/reply', ['_token' => 'csrf-token', 'body' => 'We are on it.'], server: self::SAME_SITE);

        $this->signIn('ada');
        $crawler = $this->client->request('GET', '/help/'.$id);
        self::assertSame(1, $this->readUpTo('ada'), 'showing the page changes nothing');
        self::assertSelectorExists('[data-controller="phil--conversation-bundle--thread"] form[data-phil--conversation-bundle--thread-target="read"]:not([hidden])');

        $this->client->request('GET', '/help/'.$id.'/read');
        self::assertResponseStatusCodeSame(405);
        $this->client->request('POST', '/help/'.$id.'/read', ['up_to' => 2], server: self::SAME_SITE);
        self::assertResponseStatusCodeSame(400);
        $this->client->request('POST', '/help/'.$id.'/read', ['_token' => 'csrf-token', 'up_to' => 2], server: ['HTTP_SEC_FETCH_SITE' => 'cross-site'] + self::SAME_SITE);
        self::assertResponseStatusCodeSame(400);
        self::assertSame(1, $this->readUpTo('ada'));

        $this->client->submit($crawler->filter('form.phil-helpdesk__read')->form(), [], ['HTTP_ACCEPT' => 'text/html'] + self::SAME_SITE);
        self::assertResponseRedirects('/help/'.$id, 303);
        self::assertSame(2, $this->readUpTo('ada'));
        $this->client->request('GET', '/help/'.$id);
        self::assertSelectorExists('form.phil-helpdesk__read[hidden]');

        $this->client->request('POST', '/help/'.$id.'/read', ['_token' => 'csrf-token', 'up_to' => 2], server: ['HTTP_ACCEPT' => '*/*'] + self::SAME_SITE);
        self::assertResponseStatusCodeSame(204);
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
    }

    public function testARequesterWhoLeftTheConversationStillReadsTheRequestAndComesBackByAnswering(): void
    {
        $id = $this->open('ada', 'billing');
        $conversation = ConversationId::fromString($id);
        $conversations = self::getContainer()->get(Conversations::class);
        $this->assertInstanceOf(Conversations::class, $conversations);
        $conversations->leave($conversation, Desk::id('ada'));

        $crawler = $this->client->request('GET', '/help/'.$id);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.phil-conversation__body', 'Please help.');
        self::assertSelectorNotExists('form.phil-helpdesk__read', 'who left has no read state');
        $this->client->request('POST', '/help/'.$id.'/read', ['_token' => 'csrf-token', 'up_to' => 1], server: ['HTTP_ACCEPT' => '*/*'] + self::SAME_SITE);
        self::assertResponseStatusCodeSame(204);

        $this->client->submit($crawler->filter('form.phil-helpdesk__answer')->form(['body' => 'I am back.']), [], self::SAME_SITE);
        self::assertResponseRedirects('/help/'.$id, 303);
        self::assertCount(2, $conversations->thread($conversation, Desk::id('ada')));
    }

    public function testTheConversationWrittenElsewhereMovesAndClosesWithTheRequest(): void
    {
        $id = $this->open('ada', 'billing');
        $conversations = self::getContainer()->get(Conversations::class);
        $this->assertInstanceOf(Conversations::class, $conversations);
        $this->signIn('agent-1');
        $this->client->request('POST', '/desk/'.$id.'/reply', ['_token' => 'csrf-token', 'body' => 'We are on it.'], server: self::SAME_SITE);
        $conversations->reply(ConversationId::fromString($id), Desk::id('ada'), 'Any news?');
        $this->client->request('GET', '/desk/'.$id);
        self::assertSelectorTextContains('.phil-helpdesk__ticket', 'Open');

        $this->signIn('ada');
        $this->client->request('POST', '/help/'.$id.'/withdraw', ['_token' => 'csrf-token'], server: self::SAME_SITE);

        $this->expectException(WritingRefused::class);

        $conversations->reply(ConversationId::fromString($id), Desk::id('ada'), 'One more thing');
    }

    public function testARequestWithoutASubjectHasATitle(): void
    {
        $id = $this->open('ada', 'billing');
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->assertInstanceOf(Connection::class, $connection);
        $connection->executeStatement('UPDATE '.ConversationTables::CONVERSATION.' SET subject = NULL, subject_key = NULL');

        $this->client->request('GET', '/help/'.$id);
        self::assertPageTitleSame('Request without a subject');
        self::assertSelectorTextSame('h1', 'Request without a subject');

        $this->signIn('agent-1');
        $this->client->request('GET', '/desk/'.$id);
        self::assertPageTitleSame('Request without a subject');

        $connection->executeStatement('DELETE FROM '.ConversationTables::CONVERSATION);
        $this->signIn('ada');
        $this->client->request('GET', '/help/'.$id);
        self::assertResponseStatusCodeSame(404, 'a request whose conversation is gone');
    }

    public function testTheAgentsTakeAssignMoveAndFilter(): void
    {
        $id = $this->open('ada', 'billing');

        $this->signIn('lead');
        $this->client->request('POST', '/desk/'.$id.'/assign', ['_token' => 'csrf-token'], server: self::SAME_SITE);
        self::assertResponseRedirects('/desk/'.$id, 303);
        $this->client->request('GET', '/desk/?mine=1&status=open&queue=billing');
        self::assertSelectorCount(1, '.phil-helpdesk__desk tbody tr');
        $this->client->request('GET', '/desk/?status=closed');
        self::assertSelectorTextContains('.phil-helpdesk__empty', 'No request here.');
        $this->client->request('GET', '/desk/?queue=NOT%20A%20QUEUE');
        self::assertSelectorCount(1, '.phil-helpdesk__desk tbody tr');

        $crawler = $this->client->request('GET', '/desk/'.$id);
        self::assertSelectorExists('select[name="queue"] option[value="tech"]');
        $this->client->submit($crawler->filter('.phil-helpdesk__actions form')->last()->form(['queue' => 'tech']), [], self::SAME_SITE);
        self::assertResponseRedirects('/desk/'.$id, 303);
        $this->client->request('POST', '/desk/'.$id.'/move', ['_token' => 'csrf-token', 'queue' => 'Sales'], server: self::SAME_SITE);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role="alert"]', 'The name of a queue holds');

        $this->signIn('agent-1');
        $this->client->request('GET', '/desk/'.$id);
        self::assertResponseStatusCodeSame(404, 'the request left the queue of the agent');

        $this->signIn('lead');
        $this->client->request('POST', '/desk/'.$id.'/assign', ['_token' => 'csrf-token', 'unassign' => '1'], server: self::SAME_SITE);
        $this->client->request('GET', '/desk/'.$id);
        self::assertSelectorTextContains('.phil-helpdesk__actions', 'Assign to me');
        $this->client->request('POST', '/desk/'.$id.'/transition/take', ['_token' => 'csrf-token'], server: self::SAME_SITE);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role="alert"]', 'A request that is open cannot be changed by "take".');
        $this->client->request('POST', '/desk/'.$id.'/reply', ['_token' => 'csrf-token', 'body' => ' '], server: self::SAME_SITE);
        self::assertResponseStatusCodeSame(422);
        $this->client->request('POST', '/desk/'.$id.'/reply', ['_token' => 'csrf-token', 'canned_reply' => 'unknown'], server: self::SAME_SITE);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role="alert"]', 'No canned reply "unknown" for this request.');
    }

    public function testACannedReplyThatChangedIsShownAgainAndNotSent(): void
    {
        $id = $this->open('ada', 'billing');
        $this->signIn('lead');
        $crawler = $this->client->request('GET', '/desk/'.$id.'/canned-reply?reply=thanks');
        $form = $crawler->filter('form.phil-helpdesk__send-canned')->form();
        $this->client->request('POST', '/desk/'.$id.'/move', ['_token' => 'csrf-token', 'queue' => 'tech'], server: self::SAME_SITE);
        self::assertResponseRedirects('/desk/'.$id, 303);

        $crawler = $this->client->submit($form, [], self::SAME_SITE);
        self::assertResponseStatusCodeSame(409);
        self::assertSelectorTextContains('[role="alert"]', 'It was not sent');
        self::assertSelectorTextContains('.phil-helpdesk__canned', 'your request about tech is in good hands.');
        $this->client->submit($crawler->filter('form.phil-helpdesk__send-canned')->form(), [], self::SAME_SITE);
        self::assertResponseRedirects('/desk/'.$id, 303);
        $this->client->request('GET', '/desk/'.$id);
        self::assertSelectorCount(2, '.phil-conversation__message');
        self::assertSelectorTextContains('.phil-conversation__message:last-child .phil-conversation__body', 'about tech is in good hands.');

        $this->client->request('GET', '/desk/'.$id.'/canned-reply?reply=unknown');
        self::assertResponseStatusCodeSame(404);
        self::assertSelectorTextContains('[role="alert"]', 'No canned reply "unknown" for this request.');
    }

    public function testNobodySeesTheRequestsOfOthers(): void
    {
        $id = $this->open('ada', 'tech');

        $this->signIn('agent-2');
        $this->client->request('GET', '/desk/');
        self::assertSelectorTextContains('.phil-helpdesk__empty', 'No request here.');
        foreach ([['GET', '/desk/'.$id], ['GET', '/desk/'.$id.'/canned-reply?reply=thanks'], ['POST', '/desk/'.$id.'/reply'], ['POST', '/desk/'.$id.'/assign'], ['POST', '/desk/'.$id.'/transition/close'], ['POST', '/desk/'.$id.'/move'], ['GET', '/help/'.$id], ['POST', '/help/'.$id.'/answer'], ['POST', '/help/'.$id.'/read'], ['GET', '/desk/0192f0c1-5c5e-7a3b-9e1d-0123456789ab']] as [$method, $url]) {
            $this->client->request($method, $url, ['_token' => 'csrf-token', 'body' => 'Hi'], server: self::SAME_SITE);
            self::assertResponseStatusCodeSame(404, $method.' '.$url);
        }

        $this->signIn('ada');
        $this->client->request('GET', '/desk/');
        self::assertResponseStatusCodeSame(403, 'a member who works no queue has no desk');
        $this->client->request('POST', '/help/new', ['_token' => 'csrf-token', 'queue' => 'sales', 'subject' => 'Hi', 'body' => 'Hello'], server: self::SAME_SITE);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role="alert"]', 'No queue "sales" is declared.');
        self::assertSelectorTextContains('textarea', 'Hello');
        $this->client->request('POST', '/help/new', ['queue' => 'tech', 'subject' => 'Hi', 'body' => 'Hello'], server: self::SAME_SITE);
        self::assertResponseStatusCodeSame(400);
        $this->client->request('POST', '/help/'.$id.'/answer', ['_token' => 'csrf-token', 'body' => ''], server: self::SAME_SITE);
        self::assertResponseStatusCodeSame(422);

        $this->client->getCookieJar()->clear();
        $this->client->request('GET', '/help/');
        self::assertResponseStatusCodeSame(401, 'without a participant, the pages meet the firewall');
    }

    public function testTheDeskIsGraftedOnTheDashboard(): void
    {
        $id = $this->open('ada', 'billing');
        $router = self::getContainer()->get('router');
        $this->assertInstanceOf(RouterInterface::class, $router);
        self::assertSame('/admin/helpdesk', $router->generate('admin_helpdesk_desk'));
        self::assertSame('/admin/helpdesk/'.$id, $router->generate('admin_helpdesk_ticket', ['id' => $id]));

        $this->signIn('agent-1');
        $crawler = $this->client->request('GET', '/admin/helpdesk');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('a[href="/admin/helpdesk/'.$id.'"]'));
        self::assertCount(1, $crawler->filter('.ea-sidebar-group-items a[href="http://localhost/admin/helpdesk"]'), 'the menu of the dashboard links to the desk');

        $crawler = $this->client->request('GET', '/admin/helpdesk/'.$id);
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->filter('form.phil-helpdesk__reply')->form(['body' => 'On it.']), [], self::SAME_SITE);
        self::assertResponseRedirects('/admin/helpdesk/'.$id, 303);
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function pages(): iterable
    {
        yield 'a word' => ['abc', 1];
        yield 'a page below the first' => ['-3', 1];
        yield 'an empty value' => ['', 1];
        yield 'a list' => ['[]=2', 1];
        yield 'a page past the last' => ['99999', 0];
        yield 'a page past the bound' => ['99999999999999999999', 0];
        yield 'a page above the bound' => ['100001', 0];
    }

    #[DataProvider('pages')]
    public function testAPageOfTheQueryStringReadsAsAWholeNumberWithinBounds(string $page, int $rows): void
    {
        $id = $this->open('ada', 'billing');
        $query = str_starts_with($page, '[') ? 'page'.$page : 'page='.$page;

        $this->client->request('GET', '/help/?'.$query);
        self::assertResponseIsSuccessful();
        self::assertSelectorCount($rows, '.phil-helpdesk__request');

        $this->signIn('agent-1');
        $this->client->request('GET', '/desk/?'.$query);
        self::assertResponseIsSuccessful();
        self::assertSelectorCount($rows, 'a[href="/desk/'.$id.'"]');
    }

    private function open(string $requester, string $queue): string
    {
        $this->signIn($requester);
        $this->client->request('POST', '/help/new', ['_token' => 'csrf-token', 'queue' => $queue, 'subject' => 'Help', 'body' => 'Please help.'], server: self::SAME_SITE);
        self::assertResponseStatusCodeSame(303);

        return substr((string) $this->client->getResponse()->headers->get('Location'), \strlen('/help/'));
    }

    private function readUpTo(string $participant): int
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->assertInstanceOf(Connection::class, $connection);
        $readUpTo = $connection->fetchOne('SELECT read_up_to FROM '.ConversationTables::PARTICIPANT.' WHERE participant = ?', [$participant]);
        $this->assertIsNumeric($readUpTo);

        return (int) $readUpTo;
    }

    private function signIn(string $user): void
    {
        $provider = self::getContainer()->get('security.user.provider.concrete.people');
        $this->assertInstanceOf(UserProviderInterface::class, $provider);
        $this->client->loginUser($provider->loadUserByIdentifier($user));
    }
}
