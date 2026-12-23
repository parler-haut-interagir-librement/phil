<?php

declare(strict_types=1);

namespace Phil\Indexnow\Tests\Unit;

use Phil\Indexnow\Exception\InvalidIndexNow;
use Phil\Indexnow\IndexNow;
use Phil\Indexnow\IndexNowListener;
use Phil\Indexnow\Key;
use Phil\Indexnow\Outcome;
use Phil\Indexnow\Site;
use Phil\Indexnow\Submission;
use Phil\Indexnow\SubmissionResult;
use Phil\Indexnow\Tests\Unit\Fixture\RecordingLogger;
use Phil\Indexnow\Tests\Unit\Fixture\RecordingSender;
use Phil\Publishing\PagePublished;
use Phil\Publishing\PageRetired;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;
use RuntimeException;
use Stringable;

#[CoversClass(IndexNow::class)]
#[CoversClass(IndexNowListener::class)]
final class IndexNowTest extends TestCase
{
    private RecordingSender $sender;

    private RecordingLogger $logger;

    private IndexNow $indexNow;

    protected function setUp(): void
    {
        $this->sender = new RecordingSender();
        $this->logger = new RecordingLogger();
        $this->indexNow = $this->indexNow($this->sender);
    }

    public function testAPublishedIndexablePageIsQueuedAndSubmittedOnFlush(): void
    {
        self::assertTrue($this->indexNow->queue($this->published('https://ph-il.ca/fr/news/opening')));
        self::assertSame(1, $this->indexNow->pending());

        $results = $this->indexNow->flush();

        self::assertCount(1, $this->sender->sent);
        self::assertSame(['https://ph-il.ca/fr/news/opening'], $this->sender->sent[0]->urls);
        self::assertSame('ph-il.ca', $this->sender->sent[0]->site->host);
        self::assertCount(1, $results);
        self::assertSame(Outcome::Accepted, $results[0]->outcome);
        self::assertSame(0, $this->indexNow->pending());
        self::assertSame([], $this->indexNow->flush());
    }

    public function testQueueingSendsNothing(): void
    {
        $this->indexNow->queue($this->published('https://ph-il.ca/fr/news/opening'));

        self::assertSame([], $this->sender->sent);
    }

    public function testARetiredPageIsToldSoTheEnginesFindItGone(): void
    {
        self::assertTrue($this->indexNow->queue(new PageRetired(Url::fromString('https://ph-il.ca/fr/old'), 'fr', true, 'news:1')));
    }

    public function testAPageThatMayNotBeIndexedIsNeverTold(): void
    {
        self::assertFalse($this->indexNow->queue(new PagePublished(Url::fromString('https://ph-il.ca/fr/draft'), 'fr', false, 'news:2')));
        self::assertFalse($this->indexNow->queue(new PageRetired(Url::fromString('https://ph-il.ca/fr/draft'), 'fr', false, 'news:2')));
        self::assertSame(0, $this->indexNow->pending());
    }

    public function testAnAddressOfAnUndeclaredHostIsNotQueued(): void
    {
        self::assertFalse($this->indexNow->queue($this->published('https://example.org/page')));
        self::assertSame(0, $this->indexNow->pending());
    }

    public function testAnAddressOutOfTheKeysFolderIsNotQueued(): void
    {
        self::assertFalse($this->indexNow->queueUrl(Url::fromString('https://tilttek.com/en/page')));
        self::assertTrue($this->indexNow->queueUrl(Url::fromString('https://tilttek.com/fr/page')));
    }

    public function testABurstOfChangesToOnePageMakesOneAddressInOneRequest(): void
    {
        for ($i = 0; $i < 5; ++$i) {
            self::assertTrue($this->indexNow->queue($this->published('https://ph-il.ca/fr/news/opening')));
        }

        self::assertSame(1, $this->indexNow->pending());

        $this->indexNow->flush();

        self::assertCount(1, $this->sender->sent);
        self::assertSame(['https://ph-il.ca/fr/news/opening'], $this->sender->sent[0]->urls);
    }

    public function testEachHostIsSubmittedApartWithItsOwnKey(): void
    {
        $this->indexNow->queueUrl(Url::fromString('https://ph-il.ca/a'));
        $this->indexNow->queueUrl(Url::fromString('https://tilttek.com/fr/b'));
        $this->indexNow->queueUrl(Url::fromString('https://ph-il.ca/c'));

        $results = $this->indexNow->flush();

        self::assertCount(2, $this->sender->sent);
        self::assertSame('ph-il.ca', $this->sender->sent[0]->site->host);
        self::assertSame(['https://ph-il.ca/a', 'https://ph-il.ca/c'], $this->sender->sent[0]->urls);
        self::assertSame('tilttek.com', $this->sender->sent[1]->site->host);
        self::assertSame('tilttekkey1', $this->sender->sent[1]->site->key->value);
        self::assertSame(['ph-il.ca', 'tilttek.com'], [$results[0]->host, $results[1]->host]);
    }

    public function testMoreThanTenThousandAddressesGoInSeveralRequests(): void
    {
        for ($i = 0; $i <= Submission::MAX_URLS; ++$i) {
            $this->indexNow->queueUrl(Url::fromString('https://ph-il.ca/p/'.$i));
        }

        $this->indexNow->flush();

        self::assertCount(2, $this->sender->sent);
        self::assertCount(10_000, $this->sender->sent[0]->urls);
        self::assertSame(['https://ph-il.ca/p/10000'], $this->sender->sent[1]->urls);
    }

    public function testWhatTheEndpointCouldNotTakeForNowStaysQueued(): void
    {
        $sender = new RecordingSender(Outcome::Throttled, Outcome::Accepted);
        $indexNow = $this->indexNow($sender);
        $indexNow->queueUrl(Url::fromString('https://ph-il.ca/a'));
        $indexNow->queueUrl(Url::fromString('https://ph-il.ca/b'));

        self::assertSame(Outcome::Throttled, $indexNow->flush()[0]->outcome);
        self::assertSame(2, $indexNow->pending());

        $indexNow->queueUrl(Url::fromString('https://ph-il.ca/a'));
        $indexNow->queueUrl(Url::fromString('https://ph-il.ca/c'));
        self::assertSame(3, $indexNow->pending());

        self::assertSame(Outcome::Accepted, $indexNow->flush()[0]->outcome);
        self::assertSame(['https://ph-il.ca/a', 'https://ph-il.ca/b', 'https://ph-il.ca/c'], $sender->sent[1]->urls);
        self::assertSame(0, $indexNow->pending());
    }

    public function testOnlyTheChunkTheEndpointCouldNotTakeStaysQueued(): void
    {
        $sender = new RecordingSender(Outcome::Accepted, Outcome::Failed, Outcome::Accepted);
        $indexNow = $this->indexNow($sender);

        for ($i = 0; $i <= Submission::MAX_URLS; ++$i) {
            $indexNow->queueUrl(Url::fromString('https://ph-il.ca/p/'.$i));
        }

        $indexNow->queueUrl(Url::fromString('https://tilttek.com/fr/x'));
        $indexNow->flush();

        self::assertSame(1, $indexNow->pending());
        $indexNow->flush();
        self::assertSame(['https://ph-il.ca/p/10000'], $sender->sent[3]->urls);
    }

    public function testEveryChunkOfAHostTheEndpointCouldNotTakeStaysQueued(): void
    {
        $sender = new RecordingSender(Outcome::Failed, Outcome::Failed, Outcome::Accepted);
        $indexNow = $this->indexNow($sender);

        for ($i = 0; $i <= Submission::MAX_URLS; ++$i) {
            $indexNow->queueUrl(Url::fromString('https://ph-il.ca/p/'.$i));
        }

        self::assertCount(2, $indexNow->flush());
        self::assertSame(10_001, $indexNow->pending());
        $indexNow->flush();

        self::assertCount(4, $sender->sent);
        self::assertCount(10_000, $sender->sent[2]->urls);
        self::assertCount(1, $sender->sent[3]->urls);
        self::assertSame(0, $indexNow->pending());
    }

    /**
     * Every host is submitted to the same endpoint: once it is out of reach or asks to wait, the rest would only wait
     * for it again, or look like spam.
     */
    #[TestWith([Outcome::Unreachable])]
    #[TestWith([Outcome::Throttled])]
    public function testAFlushStopsAtAnEndpointThatTakesNothingForNow(Outcome $outcome): void
    {
        $sender = new RecordingSender($outcome, Outcome::Accepted);
        $indexNow = $this->indexNow($sender);
        $indexNow->queueUrl(Url::fromString('https://ph-il.ca/a'));
        $indexNow->queueUrl(Url::fromString('https://tilttek.com/fr/b'));

        $first = $indexNow->flush();
        self::assertSame(2, $indexNow->pending());
        $second = $indexNow->flush();
        self::assertSame(0, $indexNow->pending());

        self::assertCount(1, $first);
        self::assertCount(2, $second);
        self::assertSame(
            [['https://ph-il.ca/a'], ['https://tilttek.com/fr/b'], ['https://ph-il.ca/a']],
            array_map(static fn (Submission $submission): array => $submission->urls, $sender->sent),
            'What was refused goes last.',
        );
    }

    public function testAFlushStoppedMidwayTellsOfEachRequestSent(): void
    {
        $indexNow = $this->indexNow(new RecordingSender(Outcome::Accepted, Outcome::Throttled));
        $indexNow->queueUrl(Url::fromString('https://ph-il.ca/a'));
        $indexNow->queueUrl(Url::fromString('https://tilttek.com/fr/b'));

        self::assertSame([Outcome::Accepted, Outcome::Throttled], array_map(static fn (SubmissionResult $result): Outcome => $result->outcome, $indexNow->flush()));
    }

    public function testTheChunksLeftOfAHostGoBeforeTheOneRefused(): void
    {
        $sender = new RecordingSender(Outcome::Throttled, Outcome::Accepted);
        $indexNow = $this->indexNow($sender);

        for ($i = 0; $i <= Submission::MAX_URLS; ++$i) {
            $indexNow->queueUrl(Url::fromString('https://ph-il.ca/p/'.$i));
        }

        self::assertCount(1, $indexNow->flush());
        self::assertSame(10_001, $indexNow->pending());
        $indexNow->flush();

        self::assertSame('https://ph-il.ca/p/10000', $sender->sent[1]->urls[0]);
        self::assertSame(0, $indexNow->pending());
    }

    public function testALogThatFailsLosesNoAddress(): void
    {
        $logger = new class extends AbstractLogger {
            public function log(mixed $level, string|Stringable $message, array $context = []): void
            {
                throw new RuntimeException('The disk is full.');
            }
        };
        $indexNow = new IndexNow([new Site('ph-il.ca', new Key('philkey01')), new Site('example.org', new Key('orgkey001'))], new RecordingSender(Outcome::Failed), $logger);
        $indexNow->queueUrl(Url::fromString('https://ph-il.ca/a'));
        $indexNow->queueUrl(Url::fromString('https://example.org/b'));

        try {
            $indexNow->flush();
            self::fail('The logger fails.');
        } catch (RuntimeException) {
            self::assertSame(2, $indexNow->pending());
        }
    }

    public function testWhatTheEndpointRefusedIsDropped(): void
    {
        $indexNow = $this->indexNow(new RecordingSender(Outcome::UrlsRefused));
        $indexNow->queueUrl(Url::fromString('https://ph-il.ca/a'));
        $indexNow->flush();

        self::assertSame(0, $indexNow->pending());
    }

    public function testTheQueueStopsAtItsCeilingAndSaysSo(): void
    {
        $indexNow = $this->indexNow(new RecordingSender(Outcome::Unreachable));

        for ($i = 0; $i < IndexNow::MAX_PENDING; ++$i) {
            $indexNow->queueUrl(Url::fromString('https://ph-il.ca/p/'.$i));
        }

        self::assertTrue($indexNow->queueUrl(Url::fromString('https://ph-il.ca/p/0')));
        self::assertFalse($indexNow->queueUrl(Url::fromString('https://ph-il.ca/one-more')));
        self::assertSame(IndexNow::MAX_PENDING, $indexNow->pending());
        self::assertSame([LogLevel::WARNING, 'The IndexNow queue is full, {max} addresses: an address of {host} is not queued.', ['max' => 100_000, 'host' => 'ph-il.ca']], $this->logger->records[0]);

        $indexNow->flush();
        self::assertSame(IndexNow::MAX_PENDING, $indexNow->pending());
    }

    public function testEachSubmissionIsLoggedWithoutAnythingOfAVisitor(): void
    {
        $indexNow = $this->indexNow(new RecordingSender(Outcome::Accepted, Outcome::KeyInvalid));
        $indexNow->queueUrl(Url::fromString('https://ph-il.ca/a'));
        $indexNow->queueUrl(Url::fromString('https://tilttek.com/fr/b'));
        $indexNow->flush();

        self::assertSame([
            [LogLevel::INFO, 'IndexNow took {urls} addresses of {host}: {outcome}.', ['host' => 'ph-il.ca', 'urls' => 1, 'outcome' => 'accepted', 'status' => 200]],
            [LogLevel::WARNING, 'IndexNow did not take {urls} addresses of {host}: {outcome}.', ['host' => 'tilttek.com', 'urls' => 1, 'outcome' => 'key_invalid', 'status' => 200]],
        ], $this->logger->records);
    }

    public function testWithoutALoggerNothingIsLoggedAndAllStillWorks(): void
    {
        $sender = new RecordingSender();
        $indexNow = new IndexNow([new Site('ph-il.ca', new Key('philkey01'))], $sender);
        $indexNow->queueUrl(Url::fromString('https://ph-il.ca/a'));

        self::assertCount(1, $indexNow->flush());
    }

    public function testTwoSitesOnOneHostAreRefused(): void
    {
        $this->expectException(InvalidIndexNow::class);
        $this->expectExceptionMessageIs('ph-il.ca is declared twice: a host has one key.');

        new IndexNow([new Site('ph-il.ca', new Key('philkey01')), new Site('ph-il.ca', new Key('philkey02'))], $this->sender);
    }

    public function testTheKeyFileIsServedOnlyAtItsPathOnItsHost(): void
    {
        self::assertSame('philkey01', $this->indexNow->keyFile('ph-il.ca', '/philkey01.txt'));
        self::assertSame('philkey01', $this->indexNow->keyFile('PH-IL.ca', '/philkey01.txt'));
        self::assertSame('tilttekkey1', $this->indexNow->keyFile('tilttek.com', '/fr/tilttekkey1.txt'));
        self::assertNull($this->indexNow->keyFile('tilttek.com', '/tilttekkey1.txt'));
        self::assertNull($this->indexNow->keyFile('ph-il.ca', '/tilttekkey1.txt'));
        self::assertNull($this->indexNow->keyFile('example.org', '/philkey01.txt'));
    }

    public function testTheListenerQueuesEachEventItHears(): void
    {
        $listener = new IndexNowListener($this->indexNow);
        $listener($this->published('https://ph-il.ca/a'));
        $listener(new PageRetired(Url::fromString('https://ph-il.ca/b'), 'fr', true, 'news:3'));
        $listener(new PagePublished(Url::fromString('https://ph-il.ca/c'), 'fr', false, 'news:4'));

        self::assertSame(2, $this->indexNow->pending());
    }

    private function indexNow(RecordingSender $sender): IndexNow
    {
        return new IndexNow(
            (static function (): iterable {
                yield new Site('ph-il.ca', new Key('philkey01'));
                yield new Site('tilttek.com', new Key('tilttekkey1', Url::fromString('https://tilttek.com/fr/tilttekkey1.txt')));
            })(),
            $sender,
            $this->logger,
        );
    }

    private function published(string $url): PagePublished
    {
        return new PagePublished(Url::fromString($url), 'fr', true, 'news:42');
    }
}
