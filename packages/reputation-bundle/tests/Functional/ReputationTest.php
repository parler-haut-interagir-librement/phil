<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaValidator;
use Override;
use Phil\ModerationBundle\Domain\Contract\ReportRepository;
use Phil\ModerationBundle\Domain\Status\ReportSource;
use Phil\ModerationBundle\Domain\ValueObject\TargetReference;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\QaBundle\Application\Questions;
use Phil\QaBundle\Application\Votes;
use Phil\Reputation\Event\ReputationChanged;
use Phil\Reputation\Reputation;
use Phil\ReputationBundle\Application\Recognitions;
use Phil\ReputationBundle\Application\Standings;
use Phil\ReputationBundle\Infrastructure\Http\HistoryController;
use Phil\ReputationBundle\Infrastructure\Http\MemberController;
use Phil\ReputationBundle\Infrastructure\Http\SerialVotesController;
use Phil\ReputationBundle\Infrastructure\Moderation\ReportSerialVoting;
use Phil\ReputationBundle\Infrastructure\Privacy\ReputationPrivacy;
use Phil\ReputationBundle\Infrastructure\Qa\SerializedRecognitions;
use Phil\ReputationBundle\Infrastructure\TrustLevels\EvaluateTrustLevel;
use Phil\ReputationBundle\Infrastructure\TrustLevels\ReputationActivitySource;
use Phil\ReputationBundle\PhilReputationBundle;
use Phil\ReputationBundle\Tests\Functional\App\Heard;
use Phil\ReputationBundle\Tests\Functional\App\TestKernel;
use Phil\ReputationBundle\Tests\Unit\Fixture\Subjects;
use Phil\ReputationBundle\Tests\Unit\Fixture\World;
use Phil\TrustLevels\TrustLevels;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;

/**
 * The bundle in an application that has everything it links: its pages, the questions and answers, the trust levels, the
 * moderation and the privacy requests.
 */
#[CoversClass(PhilReputationBundle::class)]
#[CoversClass(HistoryController::class)]
#[CoversClass(MemberController::class)]
#[CoversClass(SerialVotesController::class)]
#[CoversClass(ReportSerialVoting::class)]
#[CoversClass(SerializedRecognitions::class)]
#[CoversClass(EvaluateTrustLevel::class)]
#[CoversClass(ReputationActivitySource::class)]
final class ReputationTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private KernelBrowser $client;

    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        self::mockTime(World::NOW);
        $this->client = self::createClient(['environment' => 'test']);
        $this->client->disableReboot();

        $kernel = self::$kernel;
        self::assertInstanceOf(TestKernel::class, $kernel);
        $kernel->resetDatabase();
    }

    public function testTheTableIsThatOfTheSchema(): void
    {
        self::assertSame([], new SchemaValidator($this->service(EntityManagerInterface::class))->getUpdateSchemaList());
    }

    public function testAnApplicationWithoutADatabase(): void
    {
        self::ensureKernelShutdown();
        self::bootKernel(['environment' => 'memory']);
        $this->service(Recognitions::class)->recognize('helpful', 'bob', 'ada', 'answer:1');

        self::assertSame(11, $this->service(Standings::class)->of('ada')->points);
    }

    public function testWhoOpensThePages(): void
    {
        $statuses = [];

        foreach (['', 'ada', 'mod'] as $name) {
            foreach (['/reputation/', '/reputation/serial-votes', '/reputation/members/ada'] as $path) {
                $statuses[$name][] = $this->get($path, $name)->getStatusCode();
            }
        }

        self::assertSame(['' => [401, 401, 401], 'ada' => [200, 403, 403], 'mod' => [200, 200, 200]], $statuses);
    }

    public function testAMemberReadsTheirPointsAndNobodyIsNamed(): void
    {
        $recognitions = $this->service(Recognitions::class);
        $recognitions->recognize('helpful', 'bob', 'ada', 'answer:1');
        $recognitions->recognize('accepted', 'bob', 'ada', 'answer:2');
        $recognitions->correct('ada', -3, 'mod', "Merged <i>twice</i>\nwith another");
        $recognitions->markNotHelpful('bob', 'ada', 'answer:2');
        $recognitions->markNotHelpful('bob', 'ada', 'answer:private');

        $response = $this->get('/reputation/', 'ada');
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $page = $this->crawler();
        self::assertSame(['23', '10', '190'], $page->filter('dd')->each(static fn (Crawler $value): string => $value->text()));
        self::assertSame(['/read/answer:2', '/read/answer:1'], $page->filter('ol a')->each(static fn (Crawler $link): string => (string) $link->attr('href')));
        self::assertSame(['How to paint'], $page->filter('ul a')->each(static fn (Crawler $link): string => $link->text()));
        self::assertStringContainsString('Where the &lt;b&gt; dice are', (string) $response->getContent());
        self::assertStringContainsString("Merged &lt;i&gt;twice&lt;/i&gt;<br />\nwith another", (string) $response->getContent());
        self::assertCount(1, $page->filter('a[href="#main"]'));
        self::assertCount(1, $page->filter('meta[name="robots"][content="noindex"]'));
        self::assertStringNotContainsString('bob', $page->text());
        self::assertStringNotContainsString('private', $page->filter('ul')->last()->text());

        // Closed since: the line stays, without its title or its address, for the member and for the moderator.
        $this->service(Subjects::class)->closed = ['answer:1'];

        foreach ([['/reputation/', 'ada'], ['/reputation/members/ada', 'mod']] as [$path, $reader]) {
            $content = (string) $this->get($path, $reader)->getContent();
            self::assertStringNotContainsString('dice', $content);
            self::assertStringNotContainsString('answer:1', $content);
            self::assertCount(3, $this->crawler()->filter('ol[data-slot=timeline] > li'));
        }

        // The signals are for the author alone.
        self::assertStringNotContainsString('not helpful', $this->crawler()->text());
    }

    public function testThePagesInFrench(): void
    {
        $this->service(Recognitions::class)->recognize('helpful', 'bob', 'ada', 'answer:1');
        $this->client->setServerParameter('HTTP_ACCEPT_LANGUAGE', 'fr');
        $this->get('/reputation/', 'ada');

        self::assertSame('fr', $this->crawler()->filter('html')->attr('lang'));
        self::assertSame('Mon aide reconnue', $this->crawler()->filter('h1')->text());
        self::assertStringContainsString('Jugé utile', $this->crawler()->filter('ol')->text());
    }

    /**
     * The library refuses an address: the application learns what to configure, and the page names nobody.
     */
    public function testAUserNamedByAnAddress(): void
    {
        $response = $this->get('/reputation/', 'zoe@example.org');

        self::assertSame(500, $response->getStatusCode());
        self::assertStringContainsString('phil_reputation.pages.current_member', (string) $response->getContent());
    }

    public function testAModeratorCorrectsAMember(): void
    {
        $response = $this->correct('ada', ' −20 ', "  Two answers\r\nmerged  ");
        self::assertSame([303, '/reputation/members/ada'], [$response->getStatusCode(), $response->headers->get('Location')]);
        $line = $this->service(Reputation::class)->historyOf('ada')[0];
        self::assertSame([-20, "Two answers\nmerged"], [$line->points, $line->reason]);

        self::assertSame(303, $this->correct('ada', '+100000', str_repeat('é', 500))->getStatusCode());
        self::assertSame(1 - 20 + 100_000, $this->service(Standings::class)->of('ada')->points);
    }

    public function testACorrectionSentTwiceIsRecordedOnce(): void
    {
        $form = ['_token' => $this->token('ada'), 'once' => $this->formKey(), 'points' => '20', 'reason' => 'Merged'];
        self::assertSame([303, 303], [$this->post('/reputation/members/ada', $form)->getStatusCode(), $this->post('/reputation/members/ada', $form)->getStatusCode()]);
        self::assertSame(21, $this->service(Standings::class)->of('ada')->points);

        // The page loaded again gives another form: the same correction is then meant.
        $form = ['_token' => $this->token('ada'), 'once' => $this->formKey()] + $form;
        $this->post('/reputation/members/ada', $form);
        self::assertSame(41, $this->service(Standings::class)->of('ada')->points);

        // A template of the application, copied before the field was there, still corrects.
        unset($form['once']);
        $this->post('/reputation/members/ada', $form);
        $this->post('/reputation/members/ada', ['once' => ''] + $form);
        self::assertSame(81, $this->service(Standings::class)->of('ada')->points);
    }

    /**
     * @param list<string> $errors
     */
    #[DataProvider('refused')]
    public function testACorrectionRefusedIsExplained(string $points, string $reason, array $errors): void
    {
        $response = $this->correct('ada', $points, $reason);
        self::assertSame(422, $response->getStatusCode());
        self::assertSame([], $this->service(Reputation::class)->historyOf('ada'));
        $page = $this->crawler();
        self::assertStringStartsWith('Error: ', $page->filter('title')->text());
        self::assertSame(array_map(static fn (string $field): string => '#phil-reputation-'.$field, $errors), $page->filter('[role=alert] a')->each(static fn (Crawler $link): string => (string) $link->attr('href')));

        foreach (['points', 'reason'] as $field) {
            $input = $page->filter('#phil-reputation-'.$field);
            self::assertSame(\in_array($field, $errors, true) ? 'true' : null, $input->attr('aria-invalid'));

            foreach (explode(' ', (string) $input->attr('aria-describedby')) as $id) {
                self::assertCount(1, $page->filter('#'.$id));
            }

            self::assertSame(\in_array($field, $errors, true), str_contains((string) $input->attr('aria-describedby'), $field.'-error'));
        }
    }

    /**
     * @return iterable<string, array{string, string, list<string>}>
     */
    public static function refused(): iterable
    {
        yield 'zero' => ['0', 'Merged', ['points']];
        yield 'an exponent' => ['1e3', 'Merged', ['points']];
        yield 'one too many' => ['100001', 'Merged', ['points']];
        yield 'one too few' => ['-100001', 'Merged', ['points']];
        yield 'seven digits' => ['9999999', 'Merged', ['points']];
        yield 'zeros before' => ['0000005', 'Merged', ['points']];
        yield 'letters before' => ['a5', 'Merged', ['points']];
        yield 'letters after' => ['5a', 'Merged', ['points']];
        yield 'nothing' => ['', '', ['points', 'reason']];
        yield 'spaces' => ['5', " \r\n ", ['reason']];
        yield '501 characters' => ['5', str_repeat('é', 501), ['reason']];
        yield 'a NUL byte' => ['5', "Mer\0ged", ['reason']];
        yield 'not UTF-8' => ['5', "Merged \xFF", ['reason']];
    }

    /**
     * What `max_input_vars` leaves of a form: its first fields.
     */
    public function testAFormCutShortChangesNothing(): void
    {
        $token = $this->token('ada');

        foreach ([['_token' => $token], ['_token' => $token, 'points' => '20']] as $fields) {
            self::assertSame(422, $this->post('/reputation/members/ada', $fields)->getStatusCode());
        }

        self::assertSame(400, $this->post('/reputation/members/ada', [])->getStatusCode());
        self::assertSame([], $this->service(Reputation::class)->historyOf('ada'));
    }

    public function testAForgedFormIsRefused(): void
    {
        $token = $this->token('ada');
        $form = ['_token' => $token, 'points' => '20', 'reason' => 'Merged'];
        self::assertSame(400, $this->post('/reputation/members/ada', ['_token' => 'wrong'] + $form)->getStatusCode());
        self::assertSame(400, $this->post('/reputation/members/ada', $form, server: ['HTTP_SEC_FETCH_SITE' => 'cross-site'])->getStatusCode());

        foreach (array_keys($form) as $field) {
            self::assertSame(400, $this->post('/reputation/members/ada', [$field => ['a']] + $form)->getStatusCode(), $field);
        }

        self::assertSame(403, $this->post('/reputation/members/ada', $form, 'bob')->getStatusCode());
        self::assertSame([], $this->service(Reputation::class)->historyOf('ada'));
        // The session of the last one had another user.
        $form['_token'] = $this->token('ada');
        self::assertSame(303, $this->post('/reputation/members/ada', $form, server: ['HTTP_SEC_FETCH_SITE' => 'same-origin'])->getStatusCode());
    }

    public function testAModeratorNeverCorrectsThemselves(): void
    {
        $this->get('/reputation/members/mod', 'mod');
        self::assertCount(0, $this->crawler()->filter('form'));

        self::assertSame(403, $this->post('/reputation/members/mod', ['_token' => $this->token('ada'), 'points' => '20', 'reason' => 'Me'])->getStatusCode());
        self::assertSame([], $this->service(Reputation::class)->historyOf('mod'));
    }

    #[DataProvider('members')]
    public function testAnIdentifierInTheAddress(string $path, int $status, ?string $title): void
    {
        self::assertSame($status, $this->get('/reputation/members/'.$path, 'mod')->getStatusCode());

        if (null !== $title) {
            self::assertSame($title, $this->crawler()->filter('dd')->first()->text(null, false));
            $action = (string) $this->crawler()->filter('form')->attr('action');
            self::assertSame(200, $this->get($action, 'mod')->getStatusCode());
            self::assertSame($title, $this->crawler()->filter('dd')->first()->text(null, false));
        }
    }

    /**
     * @return iterable<string, array{string, int, string|null}>
     */
    public static function members(): iterable
    {
        yield 'a slash' => ['team/ada', 200, 'team/ada'];
        yield 'a space and accents' => ['ada%20l%C3%A9a', 200, 'ada léa'];
        yield 'markup' => ['%3Cscript%3E', 200, '<script>'];
        yield 'a page number is no option' => ['ada?page=9999999', 200, 'ada'];
        yield 'a NUL byte' => ['ada%00', 404, null];
        yield 'an address' => ['ada@example.org', 404, null];
        yield 'not UTF-8' => ['%FF', 404, null];
        yield 'too long' => [str_repeat('a', 192), 404, null];
    }

    public function testSerialVotesAreAnnulledReportedAndListed(): void
    {
        self::assertStringContainsString('No serial votes', $this->text('/reputation/serial-votes'));

        foreach (range(1, 5) as $answer) {
            $this->service(Recognitions::class)->recognize('helpful', 'bob', 'ada', 'answer:'.$answer);
        }

        $this->get('/reputation/serial-votes', 'mod');
        self::assertSame(['2026-12-26', 'bob', 'ada', '5'], $this->crawler()->filter('td')->each(static fn (Crawler $cell): string => $cell->text()));
        self::assertSame(['/reputation/members/bob', '/reputation/members/ada'], $this->crawler()->filter('td a')->each(static fn (Crawler $link): string => (string) $link->attr('href')));

        $reports = $this->service(ReportRepository::class)->openOn(TargetReference::of('member', 'bob'));
        self::assertCount(1, $reports);
        self::assertSame(ReportSource::WatchedWords, $reports[0]->source);
        self::assertStringContainsString('5 recognitions of the same member on 2026-12-26', (string) $reports[0]->comment);

        // Once the account is erased, nothing names the peer anymore.
        $this->service(ReputationPrivacy::class)->erase(DataSubject::fromString('bob'));
        self::assertStringContainsString('No serial votes', $this->text('/reputation/serial-votes'));
    }

    /**
     * phil/qa-bundle calls the library itself: its recognitions run under the lock, and tell their events after the
     * commit, once each.
     */
    public function testAVoteOnAQuestionRecognizesItsAuthor(): void
    {
        $question = $this->service(Questions::class)->ask('ada', 'dice', 'Where are the dice?', 'I looked under the table and in the box.');
        self::assertSame(1, $this->service(Standings::class)->of('ada')->points);
        $this->service(Votes::class)->vote($question->id(), 'bob');
        self::assertSame(11, $this->service(Standings::class)->of('ada')->points);
        $this->service(Votes::class)->unvote($question->id(), 'bob');
        self::assertSame(1, $this->service(Standings::class)->of('ada')->points);
        self::assertSame([[ReputationChanged::class, false], [ReputationChanged::class, false]], $this->service(Heard::class)->events);
    }

    public function testTheReputationCountsForATrustLevel(): void
    {
        $recognitions = $this->service(Recognitions::class);
        $trust = $this->service(TrustLevels::class);
        $recognitions->recognize('helpful', 'bob', 'ada', 'answer:1');
        self::assertSame('visitor', $trust->levelOf('ada'));
        $recognitions->recognize('helpful', 'mod', 'ada', 'answer:1');
        self::assertSame('helper', $trust->levelOf('ada'));

        // Nobody the application measures.
        $recognitions->correct('stranger', 100, 'mod', 'Welcome');
        self::assertSame('visitor', $trust->levelOf('stranger'));
    }

    public function testTheEventsOfAChangeReachTheApplicationOnce(): void
    {
        $this->service(Recognitions::class)->recognize('helpful', 'bob', 'ada', 'answer:1');
        self::assertSame([[ReputationChanged::class, false]], $this->service(Heard::class)->events);
    }

    private function correct(string $member, string $points, string $reason): Response
    {
        return $this->post('/reputation/members/'.$member, ['_token' => $this->token($member), 'points' => $points, 'reason' => $reason]);
    }

    private function token(string $member): string
    {
        $this->get('/reputation/members/'.$member, 'mod');

        return (string) $this->crawler()->filter('input[name=_token]')->attr('value');
    }

    /** What tells the form of the page just read from any other. */
    private function formKey(): string
    {
        $once = (string) $this->crawler()->filter('input[name=once]')->attr('value');
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/D', $once);

        return $once;
    }

    private function text(string $path): string
    {
        $this->get($path, 'mod');

        return $this->crawler()->filter('main')->text();
    }

    private function crawler(): Crawler
    {
        $crawler = $this->client->getCrawler();
        self::assertInstanceOf(Crawler::class, $crawler);

        return $crawler;
    }

    private function get(string $path, string $name): Response
    {
        $this->client->request('GET', $path, server: $this->credentials($name));

        return $this->client->getResponse();
    }

    /**
     * @param array<string, mixed>  $fields
     * @param array<string, string> $server
     */
    private function post(string $path, array $fields, string $name = 'mod', array $server = []): Response
    {
        $this->client->request('POST', $path, $fields, server: $this->credentials($name) + $server);

        return $this->client->getResponse();
    }

    /**
     * @return array<string, string>
     */
    private function credentials(string $name): array
    {
        return '' === $name ? [] : ['PHP_AUTH_USER' => $name, 'PHP_AUTH_PW' => 'unused'];
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $class, ?string $id = null): object
    {
        $service = self::getContainer()->get($id ?? $class);
        self::assertInstanceOf($class, $service);

        return $service;
    }
}
