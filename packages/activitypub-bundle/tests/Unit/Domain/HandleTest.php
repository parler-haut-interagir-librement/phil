<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Domain;

use Phil\ActivitypubBundle\Domain\Exception\InvalidHandle;
use Phil\ActivitypubBundle\Domain\ValueObject\Handle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Handle::class)]
#[CoversClass(InvalidHandle::class)]
final class HandleTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function handles(): iterable
    {
        yield 'bare' => ['alice@example.com', 'alice', 'example.com'];
        yield 'WebFinger' => ['acct:alice@example.com', 'alice', 'example.com'];
        yield 'Mastodon' => ['@alice@example.com', 'alice', 'example.com'];
        yield 'Lemmy group' => ['!jdr@example.com', 'jdr', 'example.com'];
        yield 'upper case host' => ['Alice@Example.COM', 'Alice', 'example.com'];
        yield 'upper case prefix' => ['ACCT:alice@example.com', 'alice', 'example.com'];
        yield 'dots and dashes inside' => ['a.l-i_ce@example.com', 'a.l-i_ce', 'example.com'];
        yield 'one character' => ['a@b', 'a', 'b'];
        yield 'port' => ['alice@example.com:8443', 'alice', 'example.com:8443'];
        yield 'longest name' => [str_repeat('a', 64).'@example.com', str_repeat('a', 64), 'example.com'];
    }

    #[DataProvider('handles')]
    public function testAHandleIsRead(string $text, string $name, string $host): void
    {
        $handle = Handle::fromString($text);

        self::assertSame($name, $handle->name);
        self::assertSame($host, $handle->host);
        self::assertSame($name.'@'.$host, $handle->toString());
        self::assertSame('acct:'.$name.'@'.$host, $handle->acct());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refused(): iterable
    {
        yield 'no host' => ['alice'];
        yield 'empty name' => ['@example.com'];
        yield 'leading dot' => ['.alice@example.com'];
        yield 'trailing dash' => ['alice-@example.com'];
        yield 'too long' => [str_repeat('a', 65).'@example.com'];
        yield 'two prefixes' => ['acct:@alice@example.com'];
        yield 'space' => ['ali ce@example.com'];
        yield 'text before' => ['x alice@example.com'];
        yield 'text after' => ['alice@example.com x'];
        yield 'trailing newline' => ["alice@example.com\n"];
        yield 'path in host' => ['alice@example.com/x'];
        yield 'long port' => ['alice@example.com:123456'];
    }

    #[DataProvider('refused')]
    public function testWhatIsNotAHandleIsRefused(string $text): void
    {
        $this->expectException(InvalidHandle::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('"%s" is not a handle of the form name@host.', $text));

        Handle::fromString($text);
    }
}
