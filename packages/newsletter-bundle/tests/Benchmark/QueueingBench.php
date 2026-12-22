<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Tests\Benchmark;

use Doctrine\DBAL\DriverManager;
use LogicException;
use Phil\Bench\Attribute\AfterMethods;
use Phil\Bench\Attribute\BeforeMethods;
use Phil\Bench\Attribute\Groups;
use Phil\Bench\Attribute\Iterations;
use Phil\Bench\Attribute\Revs;
use Phil\NewsletterBundle\Application\Message\SendDelivery;
use Phil\NewsletterBundle\Application\SendRuns;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Messenger\BatchDispatcher;
use Symfony\Component\Messenger\Bridge\Doctrine\Transport\Connection;
use Symfony\Component\Messenger\Bridge\Doctrine\Transport\DoctrineTransport;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\Middleware\SendMessageMiddleware;
use Symfony\Component\Messenger\Transport\Sender\SendersLocator;
use Symfony\Component\Messenger\Transport\Serialization\PhpSerializer;

/**
 * The messages of a campaign of 2,500 recipients queued on Messenger's Doctrine transport, on SQLite in a file: one
 * `dispatch()` per recipient, as before Messenger 8.2, against `BatchDispatcher` by pages of `SendRuns::PAGE`, as
 * `SendCampaignHandler` and `SendRuns::resume()` do now. One insert, and one transaction, per message is what the
 * batches save.
 */
#[BeforeMethods('setUp')]
#[AfterMethods('tearDown')]
#[Revs(1)]
#[Iterations(5)]
#[Groups('newsletter')]
final class QueueingBench
{
    private const int RECIPIENTS = 2_500;

    private string $file = '';

    private ?MessageBus $bus = null;

    /** @var list<SendDelivery> */
    private array $messages = [];

    public function setUp(): void
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'phil-newsletter-queue');
        // @phpstan-ignore new.internalClass, method.internalClass (the transport the factory builds, without the ConnectionRegistry it asks for)
        $connection = new Connection(['table_name' => 'messenger_messages'], DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $this->file]));
        $transport = new DoctrineTransport($connection, new PhpSerializer());
        $transport->setup();

        $this->bus = new MessageBus([new SendMessageMiddleware(new SendersLocator(['*' => ['queue']], new ServiceLocator(['queue' => static fn (): DoctrineTransport => $transport])))]);
        $this->messages = [];

        for ($i = 0; $i < self::RECIPIENTS; ++$i) {
            $this->messages[] = new SendDelivery(\sprintf('delivery-%05d', $i));
        }
    }

    public function tearDown(): void
    {
        @unlink($this->file);
    }

    public function benchOneDispatchPerMessage(): void
    {
        foreach ($this->messages as $message) {
            $this->bus?->dispatch($message);
        }
    }

    public function benchBatchesOfAPage(): void
    {
        $batches = new BatchDispatcher($this->bus ?? throw new LogicException('setUp() builds the bus.'));

        foreach (array_chunk($this->messages, SendRuns::PAGE) as $page) {
            $batches->dispatch($page);
        }
    }
}
