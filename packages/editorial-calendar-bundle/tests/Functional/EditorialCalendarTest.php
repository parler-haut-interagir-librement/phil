<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaValidator;
use Override;
use Phil\DevTools\Testing\QueryBudget;
use Phil\EditorialCalendar\ItemState;
use Phil\EditorialCalendarBundle\Application\EditorialFeeds;
use Phil\EditorialCalendarBundle\Application\EditorialPlanner;
use Phil\EditorialCalendarBundle\Domain\Contract\CalendarRepository;
use Phil\EditorialCalendarBundle\Domain\Model\EditorialItem;
use Phil\EditorialCalendarBundle\Infrastructure\Http\CalendarController;
use Phil\EditorialCalendarBundle\Tests\Functional\App\TestKernel;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\Publisher;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\World;
use Phil\Resource\ResourceReference;
use Phil\ScheduledTransitionsBundle\Application\Scheduler;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;

/**
 * The bundle in an application: its tables, its rights and its pages, over HTTP and without JavaScript.
 */
#[CoversNamespace('Phil\EditorialCalendarBundle')]
final class EditorialCalendarTest extends WebTestCase
{
    use QueryBudget;

    private const string HOSTILE = '<script>alert("x")</script> "\'>';

    private KernelBrowser $client;

    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        $this->start('full');
    }

    public function testTheTablesAreThoseOfTheMapping(): void
    {
        $entityManager = $this->service(EntityManagerInterface::class);
        self::assertSame([], new SchemaValidator($entityManager)->validateMapping());
        self::assertSame([], new SchemaValidator($entityManager)->getUpdateSchemaList());
    }

    /**
     * Without Twig, the translator nor a firewall: the services work, and nobody sees a page.
     */
    public function testTheBundleWithWhatItRequiresOnly(): void
    {
        self::ensureKernelShutdown();
        $this->start('test');
        $id = $this->plan('One');
        self::assertInstanceOf(EditorialItem::class, $this->service(CalendarRepository::class)->item($id));
        self::assertFalse(self::getContainer()->has(CalendarController::class));
        $secret = $this->service(EditorialFeeds::class)->issue('ada');
        self::assertSame(404, $this->get('/calendar/feed/'.$secret.'.ics')->getStatusCode());
    }

    /**
     * What is not published yet is told only to who may see the calendar, page by page.
     *
     * @param list<string> $allowed who gets the page
     * @param int          $refused what the others who see the calendar get
     */
    #[DataProvider('pages')]
    public function testWhoSeesEachPage(string $path, array $allowed, int $refused = 403): void
    {
        // The page of an error quotes this file: only what is not written in it proves something.
        $secret = bin2hex(random_bytes(8));
        $id = $this->plan($secret, 'article:two', '2026-05-07 13:00', ItemState::Ready);
        $batch = $this->service(EditorialPlanner::class)->startBatch($secret, World::at('2026-05-08 13:00'), $other = $this->plan('Other', 'article:3', null, ItemState::Ready), $this->revision($other));
        $path = strtr($path, ['{item}' => $id, '{batch}' => $batch]);

        foreach ([null, 'zoe'] as $stranger) {
            self::assertSame(404, $this->get($path, $stranger)->getStatusCode());
            self::assertStringNotContainsString($secret, (string) $this->client->getResponse()->getContent());
        }

        foreach (['ada', 'bob', 'eve'] as $person) {
            self::assertSame(\in_array($person, $allowed, true) ? 200 : $refused, $this->get($path, $person)->getStatusCode(), $person);
        }
    }

    /**
     * @return iterable<string, array{0: string, 1: list<string>}>
     */
    public static function pages(): iterable
    {
        $everyone = ['ada', 'bob', 'eve'];
        yield 'the calendar' => ['', $everyone];
        yield 'a day' => ['?view=day&date=2026-05-07', $everyone];
        yield 'a week' => ['?view=week&date=2026-05-07', $everyone];
        yield 'without a date' => ['/unplaced', $everyone];
        yield 'a new item' => ['/items/new', ['ada', 'bob']];
        yield 'an item' => ['/items/{item}', $everyone];
        yield 'the batches' => ['/batches', $everyone];
        yield 'a batch' => ['/batches/{batch}', $everyone];
        yield 'the secret address' => ['/feed', $everyone];
    }

    public function testWhoOnlySeesHasNoFormToChangeAnything(): void
    {
        $id = $this->plan('One', 'article:1', '2026-05-07 13:00', ItemState::Ready);
        $batch = $this->service(EditorialPlanner::class)->startBatch('Batch', null, $other = $this->plan('Two', 'article:2', null, ItemState::Ready), $this->revision($other));

        foreach (['/items/'.$id, '/batches/'.$batch] as $path) {
            self::assertCount(0, $this->page($path, 'eve')->filter('form'));
        }

        self::assertCount(0, $this->page('', 'eve')->filter('[draggable=true]'));
        self::assertCount(1, $this->page('', 'bob')->filter('[draggable=true]'));
        self::assertCount(0, $this->page('', 'eve')->filter('a[href*="/items/new"]'));

        foreach (['/items/'.$id => 'state', '/batches/'.$batch => 'publish'] as $path => $action) {
            self::assertSame(403, $this->post($path, ['action' => $action, 'state' => 'published', '_token' => $this->token('eve'), 'revision' => 1], 'eve')->getStatusCode());
        }

        self::assertSame(403, $this->post('/move', ['item' => $id, 'day' => '2026-05-09', '_token' => $this->token('eve'), 'revision' => 1], 'eve')->getStatusCode());
        self::assertSame(['drafting', 'withdrawn'], $this->page('/items/'.$id, 'bob')->filter('button[name=state]')->extract(['value']));
        self::assertSame(['drafting', 'scheduled', 'published', 'withdrawn'], $this->page('/items/'.$id, 'ada')->filter('button[name=state]')->extract(['value']));
    }

    /**
     * The whole way without JavaScript: an idea, its content, ready, in a batch, published.
     */
    public function testFromAnIdeaToAPublishedBatch(): void
    {
        $this->page('/items/new?date=2026-05-09', 'ada');
        $this->client->submitForm('Add to the calendar', ['title' => 'My article', 'locale' => 'en']);
        $this->client->followRedirect();
        self::assertSame('My article', $this->client->getCrawler()->filter('h1')->text());
        self::assertSelectorExists('[role=status]');
        $path = $this->client->getRequest()->getPathInfo();
        $press = function (string $value, array $fields = []): void {
            $this->client->submit($this->client->getCrawler()->filter('button[value="'.$value.'"]')->form($fields));
            self::assertSame(303, $this->client->getResponse()->getStatusCode(), $value);
            $this->client->followRedirect();
        };

        $press('drafting');
        $press('save', ['content' => 'article:two']);
        self::assertSame('/admin/two', $this->client->getCrawler()->filter('dl a')->attr('href'));
        $press('ready');
        $press('start', ['batch_title' => 'Launch', 'batch_at' => '2026-05-10T08:00']);
        $press('scheduled');
        $this->client->click($this->client->getCrawler()->selectLink('Launch')->link());
        self::assertSame('2026-05-10T12:00:00+00:00', $this->client->getCrawler()->filter('time')->attr('datetime'));
        $press('publish');
        self::assertCount(0, $this->client->getCrawler()->filter('form'));
        self::assertSame(['My article'], $this->service(Publisher::class)->published);
        self::assertSame('Published', $this->page(substr($path, \strlen('/calendar')), 'ada')->filter('dd')->first()->text());
        self::assertSame(['Batch: Launch', 'My article'], $this->page('?view=day', 'ada')->filter('.phil-editorial__entry a')->extract(['_text']));
    }

    public function testTheMonth(): void
    {
        $this->plan('Late one', 'article:two', '2026-05-06 11:00', ItemState::Scheduled);
        $this->plan('Next', null, '2026-05-07 13:00');
        $this->service(Scheduler::class)->schedule(ResourceReference::of('article', 'one'), 'unpublish', World::at('2026-05-08 13:00'));
        $page = $this->page('', 'ada');
        self::assertSame(['en', 'Editorial calendar – May 2026'], [$page->filter('html')->attr('lang'), $page->filter('title')->text()]);
        self::assertCount(31, $page->filter('li[data-day]'));
        self::assertStringContainsString('phil-editorial__day--from-5', (string) $page->filter('li[data-day]')->first()->attr('class'));
        self::assertCount(28, $page->filter('.phil-editorial__day--empty'));
        self::assertSame('2026-05-06', $page->filter('[aria-current=date] time')->attr('datetime'));
        self::assertSame(['Late'], $page->filter('.phil-editorial__entry strong')->extract(['_text']));
        self::assertStringContainsString('unpublish: <b>"One"</b>', $page->filter('.phil-editorial__entry--transition')->text());
        self::assertSame(['Next period'], $page->filter('a[rel=next][href="/calendar/?view=month&date=2026-06-01"]')->extract(['_text']));
        self::assertCount(1, $page->filter('a[href="#main"]'));
        self::assertMatchesRegularExpression('~/phil-editorial-calendar/editorial-calendar(?:-\w+)?\.css$~D', (string) $page->filter('link[rel=stylesheet]')->last()->attr('href'));

        $french = $this->client->request('GET', '/calendar/?view=week', server: ['PHP_AUTH_USER' => 'ada', 'PHP_AUTH_PW' => 'unused', 'HTTP_ACCEPT_LANGUAGE' => 'fr']);
        self::assertSame(['fr', 'Calendrier éditorial'], [$french->filter('html')->attr('lang'), $french->filter('h1')->text()]);
        self::assertCount(7, $french->filter('li[data-day]'));
        self::assertStringContainsString('lundi 4 mai', $french->filter('li[data-day] h3')->first()->text());
    }

    public function testHostileTextIsShownAsText(): void
    {
        $id = $this->plan(self::HOSTILE, 'article:one', '2026-05-07 13:00', ItemState::Ready);
        $page = $this->page('/items/'.$id, 'ada');
        self::assertSame(self::HOSTILE, $page->filter('h1')->text());
        self::assertSame('<b>"One"</b>', $page->filter('dd')->eq(2)->text());
        self::assertCount(0, $page->filter('dd a, script'));
        self::assertSame([self::HOSTILE], $this->page('?view=day&date=2026-05-07', 'ada')->filter('.phil-editorial__entry a')->extract(['_text']));
        $batch = $this->service(EditorialPlanner::class)->startBatch(self::HOSTILE, null, $id, $this->revision($id));

        foreach (['/batches', '/batches/'.$batch, '/items/'.$this->plan('Other', 'article:2', null, ItemState::Ready)] as $path) {
            self::assertCount(0, $this->page($path, 'ada')->filter('script'));
            self::assertStringContainsString('&lt;script&gt;', (string) $this->client->getResponse()->getContent());
        }
    }

    /**
     * Sent again as it is, it is refused again.
     */
    public function testAStaleFormIsSaidAndKept(): void
    {
        $id = $this->plan('One');
        $form = $this->page('/items/'.$id, 'ada')->filter('button[value=save]')->form(['title' => 'Mine']);
        $this->service(EditorialPlanner::class)->edit($id, 1, World::input('Theirs'));

        for ($time = 0; $time < 2; ++$time) {
            $page = $this->client->submit($form);
            self::assertSame(422, $this->client->getResponse()->getStatusCode());
            self::assertCount(1, $page->filter('[role=alert] a[href="/calendar/items/'.$id.'"]'));
            self::assertSame('Mine', $page->filter('#item-title')->attr('value'));
            self::assertSame('Theirs', $page->filter('h1')->text());
            $form = $page->filter('button[value=save]')->form();
        }

        self::assertSame('Theirs', $this->service(CalendarRepository::class)->item($id)?->item()->title);
    }

    public function testNothingChangesWithoutItsToken(): void
    {
        $id = $this->plan('One', 'article:1', '2026-05-07 13:00', ItemState::Ready);

        foreach (['/items/'.$id => ['action' => 'state', 'state' => 'published'], '/move' => ['item' => $id, 'day' => '2026-05-09'], '/items/new' => ['title' => 'x'], '/feed' => ['action' => 'issue']] as $path => $form) {
            foreach ([[], ['_token' => 'false']] as $token) {
                self::assertSame(422, $this->post($path, $form + $token + ['revision' => $this->revision($id)], 'ada')->getStatusCode(), $path);
                self::assertSelectorExists('[role=alert]');
            }
        }

        self::assertSame(ItemState::Ready, $this->service(CalendarRepository::class)->item($id)?->state());
        self::assertNull($this->service(EditorialFeeds::class)->issuedAt('ada'));
    }

    /**
     * A form tampered with is refused, never an error of the server.
     */
    public function testFieldsThatAreNotText(): void
    {
        $id = $this->plan('One');

        foreach ([['title' => ['x']], ['action' => ['save']], ['revision' => 'x'], ['revision' => ['1']], ['action' => 'state', 'state' => ['ready']], ['action' => 'start', 'batch_title' => ['x']], ['action' => 'join', 'batch' => ['x']], ['action' => 'remove', 'confirm' => ['1']]] as $wrong) {
            $status = $this->post('/items/'.$id, $wrong + ['action' => 'save', 'title' => 'x', 'locale' => 'en', 'author' => 'ada', '_token' => $this->token(), 'revision' => 1], 'ada')->getStatusCode();
            self::assertContains($status, [400, 404, 422], (string) json_encode($wrong));
        }

        foreach (['?date[]=x&view[]=y&author[]=z', '?date=2026-05%00-1', '?author=%FF&section=%FF', '?page=x'] as $query) {
            self::assertSame(200, $this->get($query, 'ada')->getStatusCode(), $query);
        }

        foreach (['/unplaced?page=x', '/unplaced?page[]=1', '/batches?page=x'] as $path) {
            self::assertContains($this->get($path, 'ada')->getStatusCode(), [200, 400], $path);
        }

        self::assertContains($this->get('/items/new?date[]=x', 'ada')->getStatusCode(), [200, 400]);
        self::assertSame(404, $this->get('/items/none', 'ada')->getStatusCode());
        self::assertSame(1, $this->revision($id));
    }

    public function testTheSecretAddress(): void
    {
        $this->plan('Soon', 'article:two', '2026-05-07 13:00', ItemState::Scheduled);
        $this->page('/feed', 'eve');
        $made = $this->client->submitForm('issue', ['action' => 'issue']);
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertSame('false', $made->filter('form')->attr('data-turbo'), 'Turbo would make the address without showing it');
        $address = (string) $made->filter('#feed-address')->attr('value');
        self::assertCount(0, $this->page('/feed', 'eve')->filter('#feed-address'));
        self::assertStringContainsString('May 6, 2026 at 8:00', str_replace("\u{202F}", ' ', $this->client->getCrawler()->filter('main')->text()), 'in the time zone of the calendar');

        // The application that subscribes signs in nowhere.
        $this->client->getCookieJar()->clear();
        $this->client->setServerParameters([]);
        $this->client->request('GET', $address);
        self::assertSame([200, 'text/calendar; charset=utf-8'], [$this->client->getResponse()->getStatusCode(), $this->client->getResponse()->headers->get('Content-Type')]);
        self::assertStringContainsString('SUMMARY:Soon', (string) $this->client->getResponse()->getContent());

        $wrong = strtr($address, ['0' => '1', 'a' => 'b']);
        $this->client->request('GET', $wrong);
        self::assertSame(404, $this->client->getResponse()->getStatusCode());
        $this->service(EditorialFeeds::class)->revoke('eve');
        $this->client->request('GET', $address);
        self::assertSame(404, $this->client->getResponse()->getStatusCode());
    }

    /**
     * A firewall with its own user checker says nothing of it to the bundle: nobody follows until the application does.
     *
     * @param array<string, int> $expected
     */
    #[DataProvider('checkers')]
    public function testADisabledAccountLosesItsStream(string $environment, array $expected): void
    {
        self::ensureKernelShutdown();
        $this->start($environment);
        $statuses = [];

        foreach (array_keys($expected) as $person) {
            $statuses[$person] = $this->get('/feed/'.$this->service(EditorialFeeds::class)->issue($person).'.ics')->getStatusCode();
        }

        self::assertSame($expected, $statuses);
    }

    /**
     * @return iterable<string, array{string, array<string, int>}>
     */
    public static function checkers(): iterable
    {
        yield 'the checker of Symfony' => ['full', ['ada' => 200, 'eve' => 200, 'zoe' => 404, 'gone' => 404]];
        yield 'one the bundle does not know' => ['checked', ['ada' => 404, 'eve' => 404, 'zoe' => 404]];
        yield 'one it is told of' => ['named', ['ada' => 200, 'eve' => 404, 'zoe' => 404]];
    }

    public function testTheCommand(): void
    {
        $id = $this->plan('Due', 'article:two', '2026-05-06 11:00', ItemState::Scheduled);
        $command = new CommandTester(new Application($this->client->getKernel())->find('phil:editorial-calendar:publish'));
        self::assertSame(0, $command->execute([]));
        self::assertStringContainsString('1 published, 0 failed.', $command->getDisplay());
        self::assertSame(ItemState::Published, $this->service(CalendarRepository::class)->item($id)?->state());
    }

    /**
     * As many queries for one item as for many.
     */
    public function testTheQueriesOfAPage(): void
    {
        foreach (range(1, 5) as $number) {
            $id = $this->plan('Item '.$number, 'article:'.$number, '2026-05-07 13:00', ItemState::Ready);
            $this->service(EditorialPlanner::class)->startBatch('Batch '.$number, World::at('2026-05-08 13:00'), $id, $this->revision($id));
            $this->plan('Alone '.$number, 'page:'.$number, '2026-05-07 13:00');
        }

        $this->get('', 'ada');
        $this->assertQueryBudget(6, fn (): Response => $this->get('', 'ada'));
        $this->assertQueryBudget(2, fn (): Response => $this->get('/unplaced', 'ada'));
        $this->assertQueryBudget(2, fn (): Response => $this->get('/batches', 'ada'));
    }

    private function start(string $environment): void
    {
        $this->client = self::createClient(['environment' => $environment], ['HTTP_ACCEPT_LANGUAGE' => 'en']);
        $kernel = $this->client->getKernel();
        self::assertInstanceOf(TestKernel::class, $kernel);
        $kernel->resetDatabase();
        $this->client->disableReboot();
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $service = self::getContainer()->get($id);
        self::assertInstanceOf($id, $service);

        return $service;
    }

    private function plan(string $title, ?string $content = null, ?string $at = null, ItemState $state = ItemState::Idea): string
    {
        $planner = $this->service(EditorialPlanner::class);
        $id = $planner->plan(World::input($title, $content, $at))->id;

        foreach (match ($state) {
            ItemState::Ready => [ItemState::Drafting, ItemState::Ready],
            ItemState::Scheduled => [ItemState::Drafting, ItemState::Ready, ItemState::Scheduled],
            default => [],
        } as $next) {
            $planner->moveTo($id, $this->revision($id), $next);
        }

        return $id;
    }

    private function revision(string $id): int
    {
        return $this->service(CalendarRepository::class)->item($id)?->revision() ?? 0;
    }

    private function get(string $path, ?string $person = null): Response
    {
        if (null === $person) {
            $this->client->setServerParameters(['HTTP_ACCEPT_LANGUAGE' => 'en']);
            $this->client->getCookieJar()->clear();
        }

        $this->client->request('GET', '/calendar'.(str_starts_with($path, '/') ? '' : '/').$path, server: $this->signedIn($person));

        return $this->client->getResponse();
    }

    /**
     * @param array<string, mixed> $form
     */
    private function post(string $path, array $form, string $person): Response
    {
        $this->client->request('POST', '/calendar'.$path, $form, server: $this->signedIn($person));

        return $this->client->getResponse();
    }

    /**
     * The token of the session, read in a form.
     */
    private function token(string $person = 'ada'): string
    {
        return (string) $this->page('/feed', $person)->filter('[name=_token]')->attr('value');
    }

    private function page(string $path, string $person): Crawler
    {
        self::assertSame(200, $this->get($path, $person)->getStatusCode(), $path.' '.substr((string) $this->client->getResponse()->getContent(), 0, 300));
        // The forms and the links that follow are those of this person.
        $this->client->setServerParameters(['HTTP_ACCEPT_LANGUAGE' => 'en'] + $this->signedIn($person));

        return $this->client->getCrawler();
    }

    /**
     * @return array<string, string>
     */
    private function signedIn(?string $person): array
    {
        return null === $person ? [] : ['PHP_AUTH_USER' => $person, 'PHP_AUTH_PW' => 'unused'];
    }
}
