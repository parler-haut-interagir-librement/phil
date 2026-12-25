<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\NewsletterBundle\Application\Contract\SegmentResolver;
use Phil\NewsletterBundle\Application\Handler\SendCampaignHandler;
use Phil\NewsletterBundle\Application\Message\SendCampaign;
use Phil\NewsletterBundle\Application\Message\SendDelivery;
use Phil\NewsletterBundle\Application\SendRuns;
use Phil\NewsletterBundle\Domain\Enum\CampaignStatus;
use Phil\NewsletterBundle\Domain\Enum\SendRunStatus;
use Phil\NewsletterBundle\Domain\Model\Campaign;
use Phil\NewsletterBundle\Domain\Model\Delivery;
use Phil\NewsletterBundle\Domain\Model\SendRun;
use Phil\NewsletterBundle\Domain\ValueObject\Site;
use Phil\NewsletterBundle\Tests\Unit\Fixture\BatchingSender;
use Phil\NewsletterBundle\Tests\Unit\Fixture\Newsletter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Exception\BatchSendFailedException;

#[CoversClass(SendCampaignHandler::class)]
#[CoversClass(SendRuns::class)]
final class BatchQueueingTest extends TestCase
{
    private Newsletter $newsletter;

    private BatchingSender $transport;

    private SendRuns $runs;

    protected function setUp(): void
    {
        $this->newsletter = new Newsletter();
        $this->transport = new BatchingSender();
        $this->runs = new SendRuns($this->newsletter->runs, $this->newsletter->deliveries, $this->transport->bus(), $this->newsletter->events, $this->newsletter->clock);
    }

    public function testACampaignQueuesItsMessagesByBatchesOfAPage(): void
    {
        $this->handler(2 * SendRuns::PAGE + 1)(new SendCampaign('c1'));

        self::assertSame([SendRuns::PAGE, SendRuns::PAGE, 1], $this->transport->sizes());
        self::assertCount(2 * SendRuns::PAGE + 1, array_unique($this->queued()));
        self::assertSame(Delivery::idFor('c1', 's0'), $this->queued()[0]);
        self::assertSame(CampaignStatus::Sent, $this->newsletter->campaigns->get('c1')?->status);
        self::assertNotNull($this->sendRun()->queuedAt);
    }

    public function testACampaignOfAWholeNumberOfPagesSendsNoEmptyBatch(): void
    {
        $this->handler(SendRuns::PAGE)(new SendCampaign('c1'));

        self::assertSame([SendRuns::PAGE], $this->transport->sizes());
    }

    public function testACampaignSentAlreadyQueuesNothingMore(): void
    {
        $this->handler(3)(new SendCampaign('c1'));
        $this->handler(5)(new SendCampaign('c1'));

        self::assertSame([3], $this->transport->sizes(), 'The campaign is sent already.');
    }

    public function testATransportDownLeavesTheRunToBeResumed(): void
    {
        $this->transport->down = true;

        try {
            $this->handler(3)(new SendCampaign('c1'));
            self::fail('The batch was sent.');
        } catch (BatchSendFailedException $batchSendFailedException) {
            self::assertCount(3, $batchSendFailedException->getExceptions());
        }

        $run = $this->sendRun();
        self::assertSame([CampaignStatus::Sending, null], [$this->newsletter->campaigns->get('c1')?->status, $run->queuedAt]);

        $this->transport->down = false;
        $this->runs->pause($run->id);
        $this->runs->resume($run->id);

        self::assertSame([3], $this->transport->sizes());
        self::assertSame(SendRunStatus::Running, $this->runs->get($run->id)->status);
        self::assertEquals([new SendCampaign('c1', $run->id)], $this->transport->campaigns, 'A worker queues the recipients the refusal stopped before.');
    }

    public function testANewAttemptQueuesAgainWhatARefusedBatchLeftUnqueued(): void
    {
        $this->transport->down = true;

        try {
            $this->handler(SendRuns::PAGE + 1)(new SendCampaign('c1'));
            self::fail('The batch was sent.');
        } catch (BatchSendFailedException) {
        }

        $this->transport->down = false;
        $this->handler(SendRuns::PAGE + 2)(new SendCampaign('c1'));

        self::assertSame([SendRuns::PAGE, 2], $this->transport->sizes(), 'The deliveries left unqueued first, then the recipients the refusal stopped before.');
        self::assertCount(SendRuns::PAGE + 2, array_unique($this->queued()));
        self::assertSame(Delivery::idFor('c1', 's'.(SendRuns::PAGE + 1)), array_last($this->queued()));
        self::assertSame(CampaignStatus::Sent, $this->newsletter->campaigns->get('c1')?->status);
        self::assertSame(SendRuns::PAGE + 2, $this->sendRun()->queued);
    }

    public function testAResumedRunQueuesWhatItHoldsByBatchesOfAPage(): void
    {
        $this->handler(SendRuns::PAGE + 1)(new SendCampaign('c1'));
        $run = $this->sendRun();
        $this->transport->batches = [];

        $this->runs->pause($run->id);
        $this->runs->resume($run->id);

        self::assertSame([SendRuns::PAGE, 1], $this->transport->sizes());
        self::assertCount(SendRuns::PAGE + 1, array_unique($this->queued()));
    }

    /**
     * @return list<string>
     */
    private function queued(): array
    {
        $ids = [];

        foreach ($this->transport->batches as $batch) {
            foreach ($batch as $envelope) {
                $message = $envelope->getMessage();
                self::assertInstanceOf(SendDelivery::class, $message);
                $ids[] = $message->deliveryId;
            }
        }

        return $ids;
    }

    private function sendRun(): SendRun
    {
        $runs = $this->runs->ofCampaign('c1');
        self::assertCount(1, $runs);

        return $runs[0];
    }

    private function handler(int $recipients): SendCampaignHandler
    {
        if (!$this->newsletter->campaigns->get('c1') instanceof Campaign) {
            $this->newsletter->campaigns->save(new Campaign('c1', Site::default(), 'news', 'Hello', 'Hi'));
        }

        $segment = new readonly class($recipients) implements SegmentResolver {
            public function __construct(private int $count)
            {
            }

            #[Override]
            public function recipients(Campaign $campaign, DateTimeImmutable $now): iterable
            {
                for ($i = 0; $i < $this->count; ++$i) {
                    yield 's'.$i;
                }
            }
        };

        return new SendCampaignHandler($this->newsletter->campaigns, $this->newsletter->deliveries, $segment, $this->transport->bus(), $this->newsletter->clock, $this->runs, false);
    }
}
