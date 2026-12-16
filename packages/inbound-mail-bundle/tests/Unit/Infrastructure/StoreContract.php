<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\InboundMailBundle\Domain\Contract\RawMessageStoreInterface;
use Phil\InboundMailBundle\Domain\RawMessage;
use PHPUnit\Framework\TestCase;

/**
 * What every raw message store does.
 */
abstract class StoreContract extends TestCase
{
    abstract protected function store(): RawMessageStoreInterface;

    public function testAMessageIsKeptOnceUnderItsKey(): void
    {
        $store = $this->store();
        $message = new RawMessage(str_repeat('a', 64), "From: a@example.org\r\n\r\nbody\0\xff", ['a@example.com', 'b@example.com'], new DateTimeImmutable('2026-12-04 10:00:00.250000'));

        self::assertTrue($store->add($message));
        self::assertFalse($store->add(new RawMessage(str_repeat('a', 64), 'other', [], new DateTimeImmutable())));
        self::assertEquals($message, $store->get(str_repeat('a', 64)));
        self::assertNull($store->get(str_repeat('b', 64)));
        self::assertNull($store->get('../../etc/passwd'));
    }

    public function testAMessageWithoutRecipients(): void
    {
        $store = $this->store();
        $message = new RawMessage(str_repeat('c', 64), '', [], new DateTimeImmutable('@1000'));
        $store->add($message);

        self::assertEquals($message, $store->get(str_repeat('c', 64)));
    }

    public function testTheOlderMessagesAreIncinerated(): void
    {
        $store = $this->store();
        $store->add(new RawMessage(str_repeat('a', 64), 'old', [], new DateTimeImmutable('2026-11-01 00:00:00')));
        $store->add(new RawMessage(str_repeat('b', 64), 'edge', [], new DateTimeImmutable('2026-11-15 00:00:00')));
        $store->add(new RawMessage(str_repeat('c', 64), 'new', [], new DateTimeImmutable('2026-12-01 00:00:00')));

        self::assertSame(1, $store->incinerate(new DateTimeImmutable('2026-11-15 00:00:00')));
        self::assertNull($store->get(str_repeat('a', 64)));
        self::assertNotNull($store->get(str_repeat('b', 64)));
        self::assertSame(0, $store->incinerate(new DateTimeImmutable('2026-11-15 00:00:00')));
        self::assertSame(2, $store->incinerate(new DateTimeImmutable('2026-12-02 00:00:00')));
        self::assertNull($store->get(str_repeat('c', 64)));
        self::assertTrue($store->add(new RawMessage(str_repeat('a', 64), 'again', [], new DateTimeImmutable())), 'a key incinerated is free again');
    }

    public function testWhatWasProcessedIsNoted(): void
    {
        $store = $this->store();
        $store->add(new RawMessage(str_repeat('a', 64), 'first', [], new DateTimeImmutable('2026-12-01 10:00:00')));
        $store->add(new RawMessage(str_repeat('c', 64), 'second', [], new DateTimeImmutable('2026-12-01 09:00:00')));
        $store->add(new RawMessage(str_repeat('b', 64), 'third', [], new DateTimeImmutable('2026-12-01 11:00:00')));

        self::assertFalse($store->isProcessed(str_repeat('a', 64)));
        self::assertSame([str_repeat('c', 64), str_repeat('a', 64)], $store->unprocessed(new DateTimeImmutable('2026-12-01 11:00:00'), 10), 'oldest first, the moment excluded');
        self::assertSame([str_repeat('c', 64)], $store->unprocessed(new DateTimeImmutable('2026-12-02'), 1));

        $store->markProcessed(str_repeat('c', 64));
        $store->markProcessed(str_repeat('d', 64));
        $store->markProcessed('../../etc/passwd');

        self::assertTrue($store->isProcessed(str_repeat('c', 64)));
        self::assertFalse($store->isProcessed(str_repeat('d', 64)), 'a key without a message is not noted');
        self::assertFalse($store->isProcessed('../../etc/passwd'));
        self::assertSame([str_repeat('a', 64), str_repeat('b', 64)], $store->unprocessed(new DateTimeImmutable('2026-12-02'), 10));

        $store->add(new RawMessage(str_repeat('e', 64), 'fourth', [], new DateTimeImmutable('2026-12-05')));
        self::assertSame(3, $store->incinerate(new DateTimeImmutable('2026-12-02')));
        self::assertFalse($store->isProcessed(str_repeat('e', 64)), 'a message left by the incineration keeps its own state');
        self::assertTrue($store->add(new RawMessage(str_repeat('c', 64), 'again', [], new DateTimeImmutable('2026-12-03'))));
        self::assertFalse($store->isProcessed(str_repeat('c', 64)), 'an incinerated message takes its note with it');
    }
}
