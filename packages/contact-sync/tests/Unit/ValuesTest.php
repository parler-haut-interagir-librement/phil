<?php

declare(strict_types=1);

namespace Phil\ContactSync\Tests\Unit;

use InvalidArgumentException;
use Phil\ContactSync\AddressBook;
use Phil\ContactSync\Credentials;
use Phil\ContactSync\SyncToken;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(AddressBook::class)]
#[CoversClass(Credentials::class)]
#[CoversClass(SyncToken::class)]
final class ValuesTest extends TestCase
{
    public function testAnAddressBookPathEndsWithASlash(): void
    {
        $book = new AddressBook('https://dav.example.com/books/ada/contacts', Credentials::basic('ada', 'secret'));

        self::assertSame('/books/ada/contacts/', $book->path);
        self::assertSame('/books/ada/contacts/', new AddressBook(Url::fromString('https://dav.example.com/books/ada/contacts/'), $book->credentials)->path);
        self::assertSame('https://dav.example.com/books/ada/contacts/', $book->url->toString().'/');
        self::assertSame('https://dav.example.com/books/ada/contacts/a.vcf', $book->address('/books/ada/contacts/a.vcf'));
        self::assertSame('https://dav.example.com:8443/x/a.vcf', new AddressBook('https://dav.example.com:8443/x/', $book->credentials)->address('/x/a.vcf'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedBooks(): iterable
    {
        yield 'not an address' => ['dav.example.com'];
        yield 'plain HTTP' => ['http://dav.example.com/books/'];
        yield 'a query' => ['https://dav.example.com/books/?a=b'];
        yield 'a fragment' => ['https://dav.example.com/books/#a'];
        yield 'an IP address' => ['https://192.0.2.1/books/'];
    }

    #[DataProvider('refusedBooks')]
    public function testAnAddressBookIsAnHttpsAddress(string $url): void
    {
        $this->expectException(InvalidArgumentException::class);

        new AddressBook($url, Credentials::bearer('token'));
    }

    public function testAPathTheServerAnswersMustStayInTheBook(): void
    {
        $book = new AddressBook('https://dav.example.com:8443/books/ada/', Credentials::bearer('token'));

        self::assertSame('/books/ada/a.vcf', $book->href('/books/ada/a.vcf'));
        self::assertSame('/books/ada/a%20b.vcf', $book->href('https://dav.example.com:8443/books/ada/a%20b.vcf'));
        self::assertSame('/books/ada/', $book->href('/books/ada/'));
        self::assertNull($book->href('/books/ada'));
        self::assertNull($book->href('/books/ada/../bob/a.vcf'));
        self::assertNull($book->href('/books/bob/a.vcf'));
        self::assertNull($book->href('a.vcf'));
        self::assertNull($book->href('https://dav.example.com/books/ada/a.vcf'));
        self::assertNull($book->href('https://dav.example.com:8443.evil.example/books/ada/a.vcf'));
        self::assertNull($book->href('http://dav.example.com:8443/books/ada/a.vcf'));
        self::assertNull($book->href('/books/ada/a.vcf?x=1'));
        self::assertNull($book->href('/books/ada/a.vcf#x'));
        self::assertNull($book->href('//evil.example/books/ada/a.vcf'));

        $plain = new AddressBook('https://dav.example.com/books/ada/', Credentials::bearer('token'));
        self::assertNull($plain->href('https://dav.example.com.evil.example/books/ada/a.vcf'));
        self::assertNull($plain->href('https://dav.example.com:8443/books/ada/a.vcf'));
    }

    public function testANewCardIsNamedAfterItsUid(): void
    {
        $book = new AddressBook('https://dav.example.com/books/ada/', Credentials::bearer('token'));

        self::assertSame('/books/ada/4fbe8971-0bc3_424c.9c26.vcf', $book->cardHref('4fbe8971-0bc3_424c.9c26'));
        self::assertSame('/books/ada/'.str_repeat('a', 200).'.vcf', $book->cardHref(str_repeat('a', 200)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedUids(): iterable
    {
        yield 'empty' => [''];
        yield 'a slash' => ['a/b'];
        yield 'a leading dot' => ['.hidden'];
        yield 'too long' => [str_repeat('a', 201)];
        yield 'a newline' => ["a\n"];
    }

    #[DataProvider('refusedUids')]
    public function testACardIsNamedAfterASafeUid(string $uid): void
    {
        $this->expectException(InvalidArgumentException::class);

        new AddressBook('https://dav.example.com/books/ada/', Credentials::bearer('token'))->cardHref($uid);
    }

    public function testCredentialsSignARequestWithoutShowingTheirSecret(): void
    {
        $basic = Credentials::basic('ada', 'app password');
        $bearer = Credentials::bearer('a.b-c_d~e+f/g==');

        self::assertSame(['auth_basic' => ['ada', 'app password']], $basic->options());
        self::assertSame(['auth_bearer' => 'a.b-c_d~e+f/g=='], $bearer->options());
        self::assertSame(['scheme' => 'auth_basic'], $basic->__debugInfo());
        self::assertStringNotContainsString('app password', print_r($basic, true));
    }

    /**
     * @return iterable<string, array{callable(): Credentials}>
     */
    public static function refusedCredentials(): iterable
    {
        yield 'no user' => [static fn (): Credentials => Credentials::basic('', 'secret')];
        yield 'a colon in the user' => [static fn (): Credentials => Credentials::basic('a:b', 'secret')];
        yield 'no password' => [static fn (): Credentials => Credentials::basic('ada', '')];
        yield 'an empty token' => [static fn (): Credentials => Credentials::bearer('')];
        yield 'a space in the token' => [static fn (): Credentials => Credentials::bearer('a b')];
        yield 'a newline after the token' => [static fn (): Credentials => Credentials::bearer("ab\n")];
        yield 'padding before the end' => [static fn (): Credentials => Credentials::bearer('a=b')];
        yield 'padding first' => [static fn (): Credentials => Credentials::bearer('=ab')];
    }

    /**
     * @param callable(): Credentials $credentials
     */
    #[DataProvider('refusedCredentials')]
    public function testCredentialsAreChecked(callable $credentials): void
    {
        $this->expectException(InvalidArgumentException::class);

        $credentials();
    }

    public function testASyncTokenIsPrintableAscii(): void
    {
        self::assertSame('http://sabre.io/ns/sync/42', (string) SyncToken::of('http://sabre.io/ns/sync/42'));
        self::assertSame(str_repeat('a', 1024), SyncToken::of(str_repeat('a', 1024))->value);

        foreach (['', 'a b', "a\n", 'é', str_repeat('a', 1025)] as $value) {
            try {
                SyncToken::of($value);
                self::fail('The token was taken.');
            } catch (InvalidArgumentException $invalidArgumentException) {
                self::assertSame('A synchronization token is 1 to 1024 printable ASCII characters.', $invalidArgumentException->getMessage());
            }
        }
    }
}
