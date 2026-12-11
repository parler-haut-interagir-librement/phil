<?php

declare(strict_types=1);

namespace Phil\HelpdeskBundle\Tests\Unit\Domain;

use Phil\HelpdeskBundle\Domain\ValueObject\MessageId;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(MessageId::class)]
final class MessageIdTest extends TestCase
{
    #[TestWith(['<Abc.123@Mail.Example>', 'abc.123@mail.example'])]
    #[TestWith([" \t<a@b>\r\n", 'a@b'])]
    #[TestWith(['!#$%&\'*+-/=?^_`{|}~@x', '!#$%&\'*+-/=?^_`{|}~@x'])]
    public function testAnIdentifierIsReadWithoutBracketsInLowercase(string $header, string $value): void
    {
        self::assertSame($value, MessageId::fromHeader($header)?->value);
    }

    #[TestWith([''])]
    #[TestWith(['<>'])]
    #[TestWith(['a b@mail.example'])]
    #[TestWith(["a\x7F@mail.example"])]
    #[TestWith(["a\x00@mail.example"])]
    #[TestWith(['a<b@mail.example'])]
    #[TestWith(['a>b@mail.example'])]
    #[TestWith(['é@mail.example'])]
    #[TestWith(["a@mail.example\n".'b'])]
    public function testNoIdentifierAServerCouldNotHaveWritten(string $header): void
    {
        self::assertNull(MessageId::fromHeader($header));
    }

    public function testAnIdentifierHoldsUpTo250Characters(): void
    {
        self::assertSame(MessageId::MAX_LENGTH, \strlen(MessageId::fromHeader(str_repeat('a', 250))->value ?? ''));
        self::assertNull(MessageId::fromHeader(str_repeat('a', 251)));
    }
}
