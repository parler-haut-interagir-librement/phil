<?php

declare(strict_types=1);

namespace Phil\SearchConsoleBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Phil\SearchConsole\Auth\GoogleTokens;
use Phil\SearchConsole\Auth\RefreshToken;
use Phil\SearchConsole\Dimension;
use Phil\SearchConsole\Exception\InvalidCredentials;
use Phil\SearchConsole\Exception\InvalidQuery;
use Phil\SearchConsole\Exception\RequestFailed;
use Phil\SearchConsole\Exception\UnreadableAnswer;
use Phil\SearchConsole\Property;
use Phil\SearchConsole\SearchConsoleClient;
use Phil\SearchConsole\SearchType;
use Phil\SearchConsoleBundle\Application\DailyCopy;
use Phil\SearchConsoleBundle\Application\Message\CopySearchConsole;
use Phil\SearchConsoleBundle\Application\Properties;
use Phil\SearchConsoleBundle\Domain\Exception\UnknownProperty;
use Phil\SearchConsoleBundle\Domain\ValueObject\PropertySettings;
use Phil\SearchConsoleBundle\Infrastructure\Console\CopyCommand;
use Phil\SearchConsoleBundle\Infrastructure\Memory\InMemoryFigureStore;
use Phil\SearchConsoleBundle\Infrastructure\Messenger\CopySearchConsoleHandler;
use Phil\SearchConsoleBundle\Infrastructure\Scheduler\CopyScheduleProvider;
use Phil\SearchConsoleBundle\Tests\Unit\Fixture\FakeGoogle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\Trigger\TriggerInterface;

#[CoversClass(CopySearchConsoleHandler::class)]
#[CoversClass(CopyScheduleProvider::class)]
#[CoversClass(CopyCommand::class)]
#[CoversClass(CopySearchConsole::class)]
final class WorkerTest extends TestCase
{
    private FakeGoogle $google;

    private InMemoryFigureStore $store;

    protected function setUp(): void
    {
        $this->google = new FakeGoogle();
        $this->store = new InMemoryFigureStore();
    }

    public function testTheHandlerCopiesThePropertyNamed(): void
    {
        $this->google->page([[['2026-12-04'], 1, 10]])->page([]);

        $report = new CopySearchConsoleHandler($this->copy())(new CopySearchConsole('site'));

        self::assertSame(['site', 3], [$report->property, $report->days()]);
    }

    public function testAnUnknownPropertyFailsForGood(): void
    {
        try {
            new CopySearchConsoleHandler($this->copy())(new CopySearchConsole('gone'));
            self::fail('The message would be tried again.');
        } catch (UnrecoverableMessageHandlingException $unrecoverableMessageHandlingException) {
            self::assertInstanceOf(UnknownProperty::class, $unrecoverableMessageHandlingException->getPrevious());
            self::assertSame('No Search Console property is configured under the name "gone".', $unrecoverableMessageHandlingException->getMessage());
        }
    }

    public function testARefusedTokenFailsForGood(): void
    {
        $tokens = new GoogleTokens($this->google->http(), new RefreshToken('client', 'secret', 'refresh'), new MockClock());
        $this->google->answer(FakeGoogle::json(['error' => 'invalid_grant'], 400));
        $client = new SearchConsoleClient($this->google->http(), $tokens);

        $this->expectException(UnrecoverableMessageHandlingException::class);

        new CopySearchConsoleHandler($this->copy($client))(new CopySearchConsole('site'));
    }

    public function testAKeyGoogleCannotReadFailsForGood(): void
    {
        $properties = new Properties([new PropertySettings('site', Property::of('sc-domain:example.com'))], new ServiceLocator(['site' => static fn (): never => throw new InvalidCredentials('A service account key is a JSON object.')]));

        try {
            new CopySearchConsoleHandler(new DailyCopy($properties, $this->store, new MockClock('2026-12-05 12:00:00 UTC')))(new CopySearchConsole('site'));
            self::fail('The message would be tried again.');
        } catch (UnrecoverableMessageHandlingException $unrecoverableMessageHandlingException) {
            self::assertSame('A service account key is a JSON object.', $unrecoverableMessageHandlingException->getMessage());
        }
    }

    public function testAQueryGoogleWouldRefuseFailsForGood(): void
    {
        $properties = new Properties([new PropertySettings('site', Property::of('sc-domain:example.com'))], new ServiceLocator(['site' => static fn (): never => throw new InvalidQuery('No.')]));

        $this->expectException(UnrecoverableMessageHandlingException::class);

        new CopySearchConsoleHandler(new DailyCopy($properties, $this->store, new MockClock('2026-12-05 12:00:00 UTC')))(new CopySearchConsole('site'));
    }

    #[TestWith([403, false])]
    #[TestWith([400, false])]
    #[TestWith([429, true])]
    #[TestWith([503, true])]
    public function testARefusalOfGoogleIsTriedAgainOnlyWhenItMayPass(int $status, bool $retried): void
    {
        $this->google->answer(FakeGoogle::json(['error' => ['code' => $status, 'message' => 'No.']], $status));

        try {
            new CopySearchConsoleHandler($this->copy())(new CopySearchConsole('site'));
            self::fail('The refusal went unnoticed.');
        } catch (RequestFailed $failed) {
            self::assertTrue($retried);
            self::assertSame($status, $failed->status);
        } catch (UnrecoverableMessageHandlingException $failed) {
            self::assertFalse($retried);
            self::assertInstanceOf(RequestFailed::class, $failed->getPrevious());
            self::assertSame($failed->getPrevious()->getMessage(), $failed->getMessage());
        }
    }

    public function testAnAnswerUnreadIsTriedAgain(): void
    {
        $this->google->answer(new MockResponse('{"rows": "none"}', ['response_headers' => ['content-type' => 'application/json']]));

        $this->expectException(UnreadableAnswer::class);

        new CopySearchConsoleHandler($this->copy())(new CopySearchConsole('site'));
    }

    public function testTheScheduleNamesEachProperty(): void
    {
        $schedule = new CopyScheduleProvider([
            'site' => ['every' => '1 day', 'from' => '2026-12-05 06:00 America/Los_Angeles'],
            'blog' => ['every' => '12 hours', 'from' => '2026-12-05 00:00 UTC'],
        ])->getSchedule();

        self::assertSame('phil_search_console', CopyScheduleProvider::NAME);
        $messages = $schedule->getRecurringMessages();
        self::assertCount(2, $messages);
        self::assertEquals(new CopySearchConsole('site'), iterator_to_array($messages[0]->getProvider()->getMessages(new MessageContext('phil_search_console', 'site', $messages[0]->getTrigger(), new DateTimeImmutable())))[0]);
        self::assertEquals(new CopySearchConsole('blog'), iterator_to_array($messages[1]->getProvider()->getMessages(new MessageContext('phil_search_console', 'blog', $messages[1]->getTrigger(), new DateTimeImmutable())))[0]);
        self::assertSame('2026-12-06T14:00:00+00:00', $this->next($messages[0]->getTrigger(), '2026-12-05 15:00 UTC'));
        self::assertSame('2026-12-05T12:00:00+00:00', $this->next($messages[1]->getTrigger(), '2026-12-05 01:00 UTC'));
    }

    public function testTheCommandCopiesEveryProperty(): void
    {
        $this->google
            ->page([[['2026-12-04'], 1, 10]], ['firstIncompleteDate' => '2026-12-04'])->page([])
            ->page([[['2026-12-04'], 1, 10]], ['firstIncompleteDate' => '2026-12-04'])->page([]);

        $tester = $this->command();
        $tester->execute([]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame("site, web: 2026-12-02 to 2026-12-04, 3 days and 0 rows written, final up to 2026-12-03.\n", $tester->getDisplay());

        $tester->execute(['properties' => ['site']]);

        self::assertSame("site, web: 2026-12-04 to 2026-12-04, 1 days and 0 rows written, final up to 2026-12-03.\n", $tester->getDisplay());
    }

    public function testTheCommandSaysWhatFailedAndGoesOn(): void
    {
        $this->google->page([])->page([[['2026-12-04', 'q', 'https://example.com/'], 1, 1], [['2026-12-04', 'r', 'https://example.com/'], 1, 1]]);

        $tester = $this->command(maxRows: 2);
        $tester->execute(['properties' => ['gone', 'site']]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('gone: No Search Console property is configured under the name "gone".', $tester->getDisplay());
        self::assertStringContainsString('site, web: 2026-12-02 to 2026-12-04, 3 days and 2 rows written, final up to 2026-12-04, rows cut at the limit.', $tester->getDisplay());

        $tester->execute(['properties' => ['site']]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame("site, web: up to date, 0 days and 0 rows written, final up to 2026-12-04.\n", $tester->getDisplay());
    }

    public function testTheCommandSaysWhatGoogleRefused(): void
    {
        $this->google->answer(FakeGoogle::json(['error' => ['code' => 403, 'message' => 'No access.']], 403));

        $tester = $this->command();
        $tester->execute([]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('site: ', $tester->getDisplay());
        self::assertStringContainsString('403', $tester->getDisplay());
    }

    public function testTheCommandWithoutAFinalDay(): void
    {
        $this->google->page([], ['firstIncompleteDate' => '2026-12-01'])->page([]);

        $tester = $this->command();
        $tester->execute([]);

        self::assertStringContainsString('final up to no day.', $tester->getDisplay());
    }

    private function command(int $maxRows = 50_000): CommandTester
    {
        $copy = $this->copy(maxRows: $maxRows);
        $application = new Application();
        $application->addCommand(new CopyCommand($this->properties(null, $maxRows), $copy));

        return new CommandTester($application->find('phil:search-console:copy'));
    }

    private function copy(?SearchConsoleClient $client = null, int $maxRows = 50_000): DailyCopy
    {
        return new DailyCopy($this->properties($client, $maxRows), $this->store, new MockClock('2026-12-05 12:00:00 UTC'));
    }

    private function properties(?SearchConsoleClient $client, int $maxRows): Properties
    {
        $client ??= $this->google->client();

        return new Properties([new PropertySettings('site', Property::of('sc-domain:example.com'), [SearchType::Web], [Dimension::Query, Dimension::Page], 3, $maxRows)], new ServiceLocator(['site' => static fn (): SearchConsoleClient => $client]));
    }

    private function next(TriggerInterface $trigger, string $now): string
    {
        return (string) $trigger->getNextRunDate(new DateTimeImmutable($now))?->setTimezone(new DateTimeZone('UTC'))->format(\DATE_ATOM);
    }
}
