<?php

declare(strict_types=1);

namespace Phil\Indexnow\Tests\Benchmark;

use Override;
use Phil\Bench\Attribute\Groups;
use Phil\Indexnow\Contract\SubmissionSender;
use Phil\Indexnow\IndexNow;
use Phil\Indexnow\Key;
use Phil\Indexnow\Outcome;
use Phil\Indexnow\Site;
use Phil\Indexnow\Submission;
use Phil\Indexnow\SubmissionResult;
use Phil\Publishing\PagePublished;
use Phil\Url\Url;

/**
 * What a site asks most, with a sender that sends nothing, so that the library's own work shows: queueing the events
 * of a burst of edits to the same pages, and building the submissions of a full queue on two hosts.
 */
#[Groups('indexnow')]
final readonly class IndexNowBench
{
    /** @var list<PagePublished> */
    private array $events;

    /** @var list<Url> */
    private array $urls;

    public function __construct()
    {
        $events = [];
        $urls = [];

        for ($i = 0; $i < 1_000; ++$i) {
            $events[] = new PagePublished(Url::fromString('https://example.org/fr/news/'.($i % 50)), 'fr', true, 'news:'.($i % 50));
        }

        for ($i = 0; $i < 20_000; ++$i) {
            $urls[] = Url::fromString('https://'.(0 === $i % 2 ? 'example.org' : 'example.com').'/page/'.$i);
        }

        $this->events = $events;
        $this->urls = $urls;
    }

    public function benchQueueABurstOfAThousandEditsToFiftyPages(): void
    {
        $indexNow = $this->indexNow();

        foreach ($this->events as $event) {
            $indexNow->queue($event);
        }
    }

    public function benchFlushTwentyThousandAddressesOnTwoHosts(): void
    {
        $indexNow = $this->indexNow();

        foreach ($this->urls as $url) {
            $indexNow->queueUrl($url);
        }

        $indexNow->flush();
    }

    private function indexNow(): IndexNow
    {
        return new IndexNow(
            [new Site('example.org', new Key('orgkey0001')), new Site('example.com', new Key('comkey0001'))],
            new class implements SubmissionSender {
                #[Override]
                public function send(Submission $submission): SubmissionResult
                {
                    return new SubmissionResult($submission->site->host, \count($submission->urls), Outcome::Accepted, 200);
                }
            },
        );
    }
}
