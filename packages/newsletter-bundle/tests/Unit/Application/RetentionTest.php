<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Tests\Unit\Application;

use Doctrine\DBAL\Connection;
use Phil\NewsletterBundle\Application\Consents;
use Phil\NewsletterBundle\Application\Handler\PurgeExpiredHandler;
use Phil\NewsletterBundle\Application\Message\PurgeExpired;
use Phil\NewsletterBundle\Application\Retention;
use Phil\NewsletterBundle\Domain\Model\Delivery;
use Phil\NewsletterBundle\Domain\Model\Subscriber;
use Phil\NewsletterBundle\Domain\ValueObject\Site;
use Phil\NewsletterBundle\Infrastructure\Console\PurgeCommand;
use Phil\NewsletterBundle\Tests\Unit\Fixture\Newsletter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(Retention::class)]
#[CoversClass(PurgeExpired::class)]
#[CoversClass(PurgeExpiredHandler::class)]
#[CoversClass(PurgeCommand::class)]
final class RetentionTest extends TestCase
{
    private Newsletter $newsletter;

    protected function setUp(): void
    {
        $this->newsletter = new Newsletter();
    }

    public function testASubscriptionNobodyConfirmsIsDeletedAfterThirtyDays(): void
    {
        $this->subscribe('ada@example.com');
        $handler = new PurgeExpiredHandler($this->retention());

        $this->newsletter->clock->modify('+30 days');
        $handler(new PurgeExpired());
        self::assertSame(1, $this->subscribers());

        $this->newsletter->clock->sleep(1);
        $handler(new PurgeExpired());
        self::assertSame(0, $this->subscribers());

        // The proof of the request goes in its turn, three years after its end.
        $consents = new Consents($this->newsletter->consents, $this->newsletter->clock);
        self::assertSame(0, $consents->purge(10));
        $this->newsletter->clock->modify('+3 years +1 second');
        self::assertSame(1, $consents->purge(10));
    }

    public function testTheMessagesAndClicksOfEachPersonAreDeletedAfterThirteenMonths(): void
    {
        $n = $this->newsletter;
        $n->deliveries->create(new Delivery('d1', 's1', 'c1', null, $n->clock->now()));
        $n->engagement->recordRecipientClick('c1', 0, 's1', $n->clock->now());

        $retention = $this->retention(null);

        $n->clock->modify('+13 months');
        self::assertSame(['subscriptions' => 0, 'ended' => 0, 'messages' => 0, 'clicks' => 0], $retention->purge(10));
        $n->clock->sleep(1);
        self::assertSame(['subscriptions' => 0, 'ended' => 0, 'messages' => 0, 'clicks' => 0], $this->retention(null, null)->purge(10));
        self::assertSame(['subscriptions' => 0, 'ended' => 0, 'messages' => 1, 'clicks' => 1], $retention->purge(10));
    }

    public function testAnEndedSubscriptionIsDeletedOnlyWhenADurationIsGiven(): void
    {
        $n = $this->newsletter;
        $n->subscriptions->subscribe($n->list('news', false), 'ada@example.com', Newsletter::consent());

        $ada = $n->subscribers->byEmail(Site::default(), 'ada@example.com');
        self::assertInstanceOf(Subscriber::class, $ada);
        $n->subscriptions->leave($ada->id);

        $n->clock->modify('+30 days');
        self::assertSame(0, $this->retention(ended: '30 days')->purge(10)['ended']);
        $n->clock->sleep(1);
        self::assertSame(0, $this->retention()->purge(10)['ended']);
        self::assertSame(1, $this->retention(ended: '30 days')->purge(10)['ended']);
        self::assertSame(0, $this->subscribers());
    }

    public function testNothingExpiresWhenItIsKeptForEver(): void
    {
        $this->subscribe('ada@example.com');
        $this->newsletter->clock->modify('+9 years');

        self::assertSame(0, $this->retention(null, null)->purge(10)['subscriptions']);
        self::assertSame(1, $this->subscribers());
    }

    public function testMoreThanABatchIsDeletedUpToTheLimit(): void
    {
        $membership = ['list_id' => 'l1', 'status' => 'pending', 'changed_at' => 0];
        $this->newsletter->connection->transactional(static function (Connection $connection) use ($membership): void {
            foreach (range(1, 2 * Retention::BATCH + 2) as $i) {
                $connection->insert('phil_newsletter_membership', ['subscriber_id' => 's'.$i] + $membership);
            }
        });

        self::assertSame(Retention::BATCH + 1, $this->retention()->purge(Retention::BATCH + 1)['subscriptions']);
        self::assertSame(1, $this->retention()->purge(0)['subscriptions'], 'One at least.');
        self::assertSame(Retention::BATCH, $this->retention()->purge(5 * Retention::BATCH)['subscriptions']);
        self::assertSame(0, $this->retention()->purge(10)['subscriptions']);
    }

    public function testTheCommandDeletesForAnApplicationWithoutTheScheduler(): void
    {
        $this->subscribe('ada@example.com');
        $this->subscribe('bob@example.com');
        $this->newsletter->clock->modify('+31 days');
        $application = new Application();
        $application->addCommand(new PurgeCommand($this->retention()));

        $command = $application->find('phil:newsletter:purge');
        self::assertSame(10_000, $command->getDefinition()->getArgument('limit')->getDefault());
        $tester = new CommandTester($command);

        self::assertSame(0, $tester->execute(['limit' => 1]));
        self::assertStringContainsString('Deleted: 1 unconfirmed subscriptions, 0 ended subscriptions, 0 messages, 0 clicks.', $tester->getDisplay());
        self::assertSame(1, $this->subscribers());
    }

    private function retention(?string $unconfirmed = '30 days', ?string $recipients = '13 months', ?string $ended = null): Retention
    {
        return new Retention($this->newsletter->subscriptions, $this->newsletter->deliveries, $this->newsletter->engagement, $this->newsletter->clock, $unconfirmed, $recipients, $ended);
    }

    private function subscribe(string $email): void
    {
        $this->newsletter->subscriptions->subscribe($this->newsletter->list(), $email, Newsletter::consent());
    }

    private function subscribers(): int
    {
        return \count($this->newsletter->connection->fetchFirstColumn('SELECT id FROM phil_newsletter_subscriber'));
    }
}
