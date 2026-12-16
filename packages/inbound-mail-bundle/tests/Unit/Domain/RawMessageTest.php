<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\InboundMailBundle\Domain\Exception\InvalidStoredMessage;
use Phil\InboundMailBundle\Domain\RawMessage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RawMessage::class)]
#[CoversClass(InvalidStoredMessage::class)]
final class RawMessageTest extends TestCase
{
    public function testTheRecipientsAreNormalizedOnce(): void
    {
        $message = new RawMessage(str_repeat('a', 64), 'raw', ['A@Example.org', 'a@example.org', '<b@example.org>'], new DateTimeImmutable('@10'));

        self::assertSame(['a@example.org', 'b@example.org'], $message->recipients);
        self::assertSame('raw', $message->raw);
    }

    public function testAKeyIsASha256(): void
    {
        foreach ([str_repeat('A', 64), str_repeat('a', 63), str_repeat('a', 65), str_repeat('g', 64), str_repeat('a', 64)."\n"] as $key) {
            try {
                new RawMessage($key, 'raw', [], new DateTimeImmutable());
                self::fail('A key that is not a SHA-256 is refused.');
            } catch (InvalidStoredMessage $exception) {
                self::assertSame('The key of a stored message is a SHA-256 in lowercase hexadecimal.', $exception->getMessage());
            }
        }
    }

    public function testARecipientIsAnAddress(): void
    {
        $this->expectExceptionObject(InvalidStoredMessage::because('An envelope recipient is an email address.'));

        new RawMessage(str_repeat('a', 64), 'raw', ['nobody'], new DateTimeImmutable());
    }

    public function testRecipientsAreBounded(): void
    {
        $recipients = array_map(static fn (int $i): string => 'r'.$i.'@example.org', range(1, RawMessage::MAX_RECIPIENTS));
        self::assertCount(100, new RawMessage(str_repeat('a', 64), 'raw', $recipients, new DateTimeImmutable())->recipients);

        $this->expectExceptionObject(InvalidStoredMessage::because('A message is kept with 100 envelope recipients at most.'));

        new RawMessage(str_repeat('a', 64), 'raw', [...$recipients, 'one@example.org'], new DateTimeImmutable());
    }

    public function testTheKeyOfAMessageWithAnIdentifier(): void
    {
        $key = RawMessage::keyOf('<M1@Example.org>', ['b@example.org', 'A@example.org'], 'one');

        self::assertSame(hash('sha256', "id\0m1@example.org\0a@example.org,b@example.org"), $key);
        self::assertSame($key, RawMessage::keyOf(' m1@example.org ', ['a@example.org', 'b@example.org'], 'two'), 'fetched twice, with other trace fields');
        self::assertNotSame($key, RawMessage::keyOf('m1@example.org', ['a@example.org'], 'one'), 'another recipient of the same message');
    }

    public function testTheKeyOfAMessageWithoutIdentifier(): void
    {
        self::assertSame(hash('sha256', "raw\0one"), RawMessage::keyOf(null, ['a@example.org'], 'one'));
        self::assertSame(hash('sha256', "raw\0one"), RawMessage::keyOf(' <> ', [], 'one'));
    }
}
