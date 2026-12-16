<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Tests\Unit\Domain;

use Phil\InboundMailBundle\Domain\Exception\InvalidReplyAddress;
use Phil\InboundMailBundle\Domain\ReplyAddresses;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReplyAddresses::class)]
#[CoversClass(InvalidReplyAddress::class)]
final class ReplyAddressesTest extends TestCase
{
    private const string SECRET = 'a secret of thirty-two bytes!!!!';

    public function testAReplyAddressCarriesItsThread(): void
    {
        $addresses = new ReplyAddresses(self::SECRET);
        $address = $addresses->for('Support@Example.com', 'thread-42');
        $signature = substr(hash_hmac('sha256', "support@example.com\0thread-42", hash_hkdf('sha256', self::SECRET, 32, 'phil_inbound_mail.reply_address')), 0, 16);

        self::assertSame('support+r-thread-42-'.$signature.'@example.com', $address);
        self::assertSame('thread-42', $addresses->thread($address));
        self::assertSame('thread-42', $addresses->thread(strtoupper($address)), 'servers may change the case');
        self::assertTrue($addresses->isToken('r-thread-42-'.$signature));
        self::assertFalse($addresses->isToken('thread'));
        self::assertFalse($addresses->isToken(null));
    }

    public function testAForgedAddressCarriesNoThread(): void
    {
        $addresses = new ReplyAddresses(self::SECRET);
        $address = $addresses->for('support@example.com', 'thread-42');

        self::assertNull($addresses->thread(str_replace('thread-42', 'thread-43', $address)), 'another thread');
        self::assertNull($addresses->thread(str_replace('support+', 'sales+', $address)), 'another base address');
        self::assertNull($addresses->thread(str_replace('@example.com', '@example.org', $address)), 'another domain');
        self::assertNull(new ReplyAddresses(str_repeat('b', 32))->thread($address), 'another secret');
        self::assertNull($addresses->thread('support@example.com'));
        self::assertNull($addresses->thread('support+r-thread-0123456789abcdef@example.com'), 'no thread');
        self::assertNull($addresses->thread('support+r-thread-42-0123456789abcdeg@example.com'));
        self::assertNull($addresses->thread('support+x'.substr($address, 8)));
        self::assertNull($addresses->thread($address.'x'));
        self::assertNull($addresses->thread(str_replace('@', 'x@', $address)), 'more after the signature');
        self::assertNull($addresses->thread(str_replace('@', '+x@', $address)), 'another sub-address after the signature');
        self::assertNull($addresses->thread('not an address'));
    }

    public function testTheRules(): void
    {
        $addresses = new ReplyAddresses(self::SECRET);
        $thread = str_repeat('a', 36);

        self::assertSame($thread, $addresses->thread($addresses->for('abc@example.com', $thread)));
        self::assertSame(64, \strlen(explode('@', $addresses->for('abcdefgh@example.com', $thread))[0]));

        foreach ([
            ['support+x@example.com', 't', 'A reply address is built on an address without sub-address.'],
            ['support', 't', 'A reply address is built on an address without sub-address.'],
            ['support@example.com', 'Thread', 'A thread is 1 to 36 lowercase letters, digits and hyphens.'],
            ['support@example.com', '-t', 'A thread is 1 to 36 lowercase letters, digits and hyphens.'],
            ['support@example.com', "t\n", 'A thread is 1 to 36 lowercase letters, digits and hyphens.'],
            ['support@example.com', '', 'A thread is 1 to 36 lowercase letters, digits and hyphens.'],
            ['support@example.com', $thread.'a', 'A thread is 1 to 36 lowercase letters, digits and hyphens.'],
            ['abcdefghi@example.com', $thread, 'The local part of the reply address is longer than 64 characters: shorten the base address or the thread.'],
        ] as [$base, $candidate, $message]) {
            try {
                $addresses->for($base, $candidate);
                self::fail($message);
            } catch (InvalidReplyAddress $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
    }

    public function testTheSecretIsLongEnough(): void
    {
        self::assertNull(new ReplyAddresses(str_repeat('s', 32))->thread('a@example.com'));

        $this->expectExceptionObject(InvalidReplyAddress::because('The secret of reply addresses is at least 32 bytes.'));

        new ReplyAddresses(str_repeat('s', 31));
    }
}
