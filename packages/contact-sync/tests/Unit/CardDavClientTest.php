<?php

declare(strict_types=1);

namespace Phil\ContactSync\Tests\Unit;

use Generator;
use InvalidArgumentException;
use Phil\ContactSync\AddressBook;
use Phil\ContactSync\CardDavClient;
use Phil\ContactSync\ChangePage;
use Phil\ContactSync\Conflict;
use Phil\ContactSync\Credentials;
use Phil\ContactSync\DeleteOutcome;
use Phil\ContactSync\Exception\CardDavError;
use Phil\ContactSync\Exception\ContactSyncException;
use Phil\ContactSync\Exception\InvalidSyncToken;
use Phil\ContactSync\Exception\WeakEntityTag;
use Phil\ContactSync\Multistatus;
use Phil\ContactSync\Pull;
use Phil\ContactSync\RemoteCard;
use Phil\ContactSync\Saved;
use Phil\ContactSync\SyncToken;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use RuntimeException;
use Symfony\Component\HttpClient\DecoratorTrait;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

#[CoversClass(CardDavClient::class)]
#[CoversClass(WeakEntityTag::class)]
#[CoversClass(Multistatus::class)]
#[CoversClass(ChangePage::class)]
#[CoversClass(Pull::class)]
#[CoversClass(RemoteCard::class)]
#[CoversClass(Saved::class)]
#[CoversClass(Conflict::class)]
#[CoversClass(DeleteOutcome::class)]
#[CoversClass(CardDavError::class)]
#[CoversClass(InvalidSyncToken::class)]
final class CardDavClientTest extends TestCase
{
    private const string BOOK = '/books/ada/';

    /** @var list<array{method: string, url: string, options: array<mixed>}> */
    private array $requests = [];

    public function testTheFirstSynchronizationListsEveryCard(): void
    {
        $client = $this->client($this->multistatus('<d:sync-token>tok-1</d:sync-token>', self::changed('a.vcf', '"1"'), self::changed('b.vcf', '"2"'), $this->own(200)));

        $page = $client->changes($this->book());

        self::assertSame(['/books/ada/a.vcf' => '"1"', '/books/ada/b.vcf' => '"2"'], $page->changed);
        self::assertSame([], $page->removed);
        self::assertSame('tok-1', $page->token->value);
        self::assertFalse($page->truncated);

        $request = $this->requests[0];
        self::assertSame('REPORT', $request['method']);
        self::assertSame('https://dav.example.com/books/ada/', $request['url']);
        self::assertContains('Depth: 0', $this->headers(0));
        self::assertContains('Authorization: Basic '.base64_encode('ada:app password'), $this->headers(0));
        self::assertSame('<?xml version="1.0" encoding="utf-8"?><d:sync-collection xmlns:d="DAV:"><d:sync-token></d:sync-token><d:sync-level>1</d:sync-level><d:prop><d:getetag/></d:prop></d:sync-collection>', $this->body(0));
        self::assertSame(10.0, $request['options']['timeout']);
        self::assertSame(60.0, $request['options']['max_duration']);
        self::assertSame(0, $request['options']['max_redirects']);
    }

    public function testAsynchronizationFromATokenListsTheChangesAndTheRemovals(): void
    {
        $client = $this->client($this->multistatus('<d:response><d:status>HTTP/1.1 404 Not Found</d:status></d:response>', '<d:response><d:href>/books/ada/f.vcf</d:href><d:propstat><d:prop><d:getetag>'."\n".' "5" </d:getetag></d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat></d:response>', self::changed('a.vcf', '"3"'), '<d:response><d:href>/books/ada/b.vcf</d:href><d:status>HTTP/1.1 404 Not Found</d:status></d:response>', '<d:response><d:href>/books/ada/c.vcf</d:href><d:status>HTTP/1.1 404 Not Found</d:status></d:response>', self::changed('c.vcf', '"4"'), '<d:response><d:href>/books/ada/a.vcf</d:href><d:status>HTTP/1.1 404 Not Found</d:status></d:response>', '<d:response><d:href>/books/ada/d.vcf</d:href><d:propstat><d:prop><d:getetag/></d:prop><d:status>HTTP/1.1 404 Not Found</d:status></d:propstat></d:response>', '<d:sync-token>tok&amp;2</d:sync-token>'));

        $page = $client->changes($this->book(), SyncToken::of('tok<1>"\'&'));

        self::assertSame(['/books/ada/f.vcf' => '"5"', '/books/ada/c.vcf' => '"4"'], $page->changed);
        self::assertSame(['/books/ada/b.vcf', '/books/ada/a.vcf'], $page->removed);
        self::assertSame('tok&2', $page->token->value);
        self::assertStringContainsString('<d:sync-token>tok&lt;1&gt;&quot;&apos;&amp;</d:sync-token>', $this->body(0));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function failedCards(): iterable
    {
        yield 'busy for now' => [self::answered('b.vcf', 'HTTP/1.1 503 Service Unavailable'), 503];
        yield 'forbidden' => [self::answered('b.vcf', 'HTTP/1.1 403 Forbidden'), 403];
        yield 'just below a success' => [self::answered('b.vcf', 'HTTP/1.1 199 Early'), 199];
        yield 'just above a success' => [self::answered('b.vcf', 'HTTP/1.1 300 Multiple Choices'), 300];
        yield 'its entity tag' => [self::property('b.vcf', '<d:getetag/>', 503), 503];
        yield 'the first of its failures' => [self::property('b.vcf', '<d:getetag/>', 503, self::propstat('<d:getetag/>', 500)), 503];
        yield 'the second of its cards' => ['<d:response><d:href>/books/ada/b.vcf</d:href><d:href>/books/ada/c.vcf</d:href><d:status>HTTP/1.1 503 Service Unavailable</d:status></d:response>', 503];
    }

    #[DataProvider('failedCards')]
    public function testACardTheServerCouldNotReportFailsTheReport(string $failed, int $status): void
    {
        foreach ([[$failed, self::changed('a.vcf', '"1"')], [self::changed('a.vcf', '"1"'), $failed]] as $responses) {
            try {
                $this->client($this->multistatus('<d:sync-token>t</d:sync-token>', ...$responses))->changes($this->book(), SyncToken::of('t0'));
                self::fail('The report was read.');
            } catch (CardDavError $cardDavError) {
                self::assertSame([$status, 'one card of a synchronization report'], [$cardDavError->status, $cardDavError->operation]);
                self::assertStringNotContainsString('b.vcf', $cardDavError->getMessage());
            }
        }
    }

    #[DataProvider('failedBooks')]
    public function testABookTheServerCouldNotReportFailsTheReport(int $status): void
    {
        $this->expectException(CardDavError::class);
        $this->expectExceptionMessageIs(\sprintf('The CardDAV server answered %d to a synchronization report.', $status));

        $this->client($this->multistatus($this->own($status), '<d:sync-token>t</d:sync-token>'))->changes($this->book());
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function failedBooks(): iterable
    {
        yield 'busy for now' => [503];
        yield 'not found' => [404];
        yield 'just below a success' => [199];
        yield 'just above a success' => [300];
    }

    public function testWhatIsNoFailureOfACardIsLeftAside(): void
    {
        $page = $this->client($this->multistatus(
            self::property('a.vcf', '<d:getetag>"1"</d:getetag>', 200, self::propstat('', 418), self::propstat('<d:displayname/>', 503)),
            self::property('b.vcf', '<d:getetag>"2"</d:getetag>', 299),
            self::property('folder/', '<d:getetag/>', 404),
            self::property('', '<d:getetag/>', 403),
            $this->own(200),
            $this->own(299),
            '<d:sync-token>t</d:sync-token>',
        ))->changes($this->book());

        self::assertSame(['/books/ada/a.vcf' => '"1"', '/books/ada/b.vcf' => '"2"'], $page->changed);
        self::assertSame([], $page->removed);
        self::assertFalse($page->truncated);
    }

    public function testARemovalIsSaidByA404OrA410ForOnePathOrSeveral(): void
    {
        $page = $this->client($this->multistatus(
            self::answered('a.vcf', 'HTTP/1.1  410 Gone'),
            '<d:response><d:href>/books/ada/b.vcf</d:href><d:href> /books/ada/c.vcf </d:href><d:href/><d:status>HTTP/1.1 404 Not Found</d:status></d:response>',
            '<d:sync-token>t</d:sync-token>',
        ))->changes($this->book(), SyncToken::of('t0'));

        self::assertSame(['/books/ada/a.vcf', '/books/ada/b.vcf', '/books/ada/c.vcf'], $page->removed);
    }

    public function testATruncatedAnswerSaysSo(): void
    {
        $page = $this->client($this->multistatus(self::changed('a.vcf', '"1"'), $this->own(507), '<d:sync-token>t</d:sync-token>'))->changes($this->book());

        self::assertTrue($page->truncated);
        self::assertTrue($this->client($this->multistatus($this->own(507), $this->own(200), '<d:sync-token>t</d:sync-token>'))->changes($this->book())->truncated);
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function expiredTokens(): iterable
    {
        yield 'forbidden' => [403, '<d:error xmlns:d="DAV:"><d:valid-sync-token/></d:error>'];
        yield 'conflict' => [409, '<?xml version="1.0"?><error xmlns="DAV:"><valid-sync-token/></error>'];
    }

    #[DataProvider('expiredTokens')]
    public function testAnExpiredTokenAsksForAFullSynchronization(int $status, string $body): void
    {
        $this->expectException(InvalidSyncToken::class);
        $this->expectExceptionMessageIs('The server no longer accepts the synchronization token: read the address book again without one.');

        $this->client(new MockResponse($body, ['http_code' => $status]))->changes($this->book(), SyncToken::of('old'));
    }

    /**
     * @return iterable<string, array{int, string, ?SyncToken}>
     */
    public static function refusedReports(): iterable
    {
        yield 'no token sent' => [403, '<d:error xmlns:d="DAV:"><d:valid-sync-token/></d:error>', null];
        yield 'another precondition' => [403, '<d:error xmlns:d="DAV:"><d:need-privileges/></d:error>', SyncToken::of('old')];
        yield 'a nested precondition' => [403, '<d:error xmlns:d="DAV:"><d:x><d:valid-sync-token/></d:x></d:error>', SyncToken::of('old')];
        yield 'not an error document' => [409, '<d:multistatus xmlns:d="DAV:"><d:valid-sync-token/></d:multistatus>', SyncToken::of('old')];
        yield 'not XML' => [403, 'Forbidden', SyncToken::of('old')];
        yield 'another status' => [400, '<d:error xmlns:d="DAV:"><d:valid-sync-token/></d:error>', SyncToken::of('old')];
        yield 'a success that is no multistatus' => [200, '<d:multistatus xmlns:d="DAV:"/>', null];
    }

    #[DataProvider('refusedReports')]
    public function testARefusedReportIsAnError(int $status, string $body, ?SyncToken $token): void
    {
        $this->expectException(CardDavError::class);
        $this->expectExceptionMessageIs(\sprintf('The CardDAV server answered %d to a synchronization report.', $status));

        $this->client(new MockResponse($body, ['http_code' => $status]))->changes($this->book(), $token);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function malformedReports(): iterable
    {
        yield 'no token' => [self::document(self::changed('a.vcf', '"1"')), 'the answer holds no valid synchronization token.'];
        yield 'a token with a space' => [self::document('<d:sync-token>a b</d:sync-token>'), 'the answer holds no valid synchronization token.'];
        yield 'a path elsewhere' => [self::document('<d:response><d:href>/books/bob/a.vcf</d:href></d:response>', '<d:sync-token>t</d:sync-token>'), 'a path leaves the address book.'];
        yield 'a status that cannot be read' => [self::document(self::answered('a.vcf', 'BROKEN HTTP/1.1 404'), '<d:sync-token>t</d:sync-token>'), 'a status cannot be read.'];
        yield 'a status of the book that cannot be read' => [self::document(self::answered('', '404'), '<d:sync-token>t</d:sync-token>'), 'a status cannot be read.'];
        yield 'a status of four digits' => [self::document(self::answered('a.vcf', 'HTTP/1.1 2000'), '<d:sync-token>t</d:sync-token>'), 'a status cannot be read.'];
        yield 'an entity tag without a status' => [self::document('<d:response><d:href>/books/ada/a.vcf</d:href><d:propstat><d:prop><d:getetag>"1"</d:getetag></d:prop></d:propstat></d:response>', '<d:sync-token>t</d:sync-token>'), 'a status cannot be read.'];
        yield 'a DTD' => ['<!DOCTYPE d [<!ENTITY x "y">]><d:multistatus xmlns:d="DAV:"/>', 'the answer declares a DTD.'];
        yield 'a DTD in lowercase' => ['<!doctype d><d:multistatus xmlns:d="DAV:"/>', 'the answer declares a DTD.'];
        yield 'a DTD in UTF-16' => ["\xFF\xFE".implode("\0", str_split('<!DOCTYPE d [<!ENTITY x "y">]><d:multistatus xmlns:d="DAV:"/>'))."\0", 'the answer declares a DTD.'];
        yield 'an entity' => ['<d:multistatus xmlns:d="DAV:"><!ENTITY x "y"></d:multistatus>', 'the answer declares a DTD.'];
        yield 'not XML' => ['<d:multistatus xmlns:d="DAV:">', 'the answer is not well-formed XML.'];
        yield 'empty' => ['', 'the answer is not well-formed XML.'];
        yield 'another root' => ['<d:error xmlns:d="DAV:"/>', 'the answer is not a DAV:multistatus document.'];
        yield 'another namespace' => ['<multistatus xmlns="urn:x"/>', 'the answer is not a DAV:multistatus document.'];
    }

    #[DataProvider('malformedReports')]
    public function testAMalformedReportIsAnError(string $body, string $why): void
    {
        $internal = libxml_use_internal_errors(false);

        try {
            $this->client(new MockResponse($body, ['http_code' => 207]))->changes($this->book());
            self::fail('The report was read.');
        } catch (CardDavError $cardDavError) {
            self::assertSame('The CardDAV server answered a synchronization report with what cannot be read: '.$why, $cardDavError->getMessage());
            self::assertSame('a synchronization report', $cardDavError->operation);
            self::assertSame(207, $cardDavError->status);
            self::assertFalse(libxml_use_internal_errors());
            self::assertSame([], libxml_get_errors());
        } finally {
            libxml_use_internal_errors($internal);
        }
    }

    public function testCardsAreReadByTheirPaths(): void
    {
        $client = $this->client($this->multistatus('<d:response><d:href>/books/ada/a.vcf</d:href><d:propstat><d:prop><d:getetag>"1"</d:getetag><c:address-data>BEGIN:VCARD&#13;'."\n".'END:VCARD&#13;'."\n".'</c:address-data></d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat></d:response>', '<d:response><d:href>/books/ada/b%20c.vcf</d:href><d:propstat><d:prop><d:getetag>"2"</d:getetag><c:address-data><![CDATA[BEGIN:VCARD]]></c:address-data></d:prop><d:status>HTTP/1.1 200</d:status></d:propstat></d:response>', '<d:response><d:href>/books/ada/gone.vcf</d:href><d:status>HTTP/1.1 404 Not Found</d:status></d:response>', '<d:response><d:href>/books/ada/no-data.vcf</d:href><d:propstat><d:prop><d:getetag>"3"</d:getetag></d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat></d:response>', '<d:response><d:href>/books/ada/no-tag.vcf</d:href><d:propstat><d:prop><c:address-data>x</c:address-data></d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat></d:response>', '<d:response xmlns:card="urn:ietf:params:xml:ns:carddav"><d:href>/books/ada/d.vcf</d:href><d:propstat><d:prop><d:getetag>"4"</d:getetag><card:address-data> BEGIN:VCARD </card:address-data></d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat></d:response>'));

        $cards = $client->cards($this->book(), ['/books/ada/a.vcf', '/books/ada/b%20c.vcf', 'https://dav.example.com/books/ada/x&y.vcf']);

        self::assertEquals([
            new RemoteCard('/books/ada/a.vcf', '"1"', "BEGIN:VCARD\r\nEND:VCARD\r\n"),
            new RemoteCard('/books/ada/b%20c.vcf', '"2"', 'BEGIN:VCARD'),
            new RemoteCard('/books/ada/d.vcf', '"4"', ' BEGIN:VCARD '),
        ], $cards);
        self::assertContains('Depth: 1', $this->headers(0));
        self::assertSame('<?xml version="1.0" encoding="utf-8"?><c:addressbook-multiget xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:carddav"><d:prop><d:getetag/><c:address-data/></d:prop><d:href>/books/ada/a.vcf</d:href><d:href>/books/ada/b%20c.vcf</d:href><d:href>/books/ada/x&amp;y.vcf</d:href></c:addressbook-multiget>', $this->body(0));
    }

    public function testTheCardDavNamespaceIsKnownWhateverItsPrefix(): void
    {
        $cards = $this->client(new MockResponse('<m:multistatus xmlns:m="DAV:"><m:response><m:href>/books/ada/a.vcf</m:href><m:propstat><m:prop><m:getetag>"1"</m:getetag><x:address-data xmlns:x="urn:ietf:params:xml:ns:carddav">BEGIN:VCARD</x:address-data></m:prop><m:status>HTTP/1.1 200 OK</m:status></m:propstat></m:response></m:multistatus>', ['http_code' => 207]))->cards($this->book(), ['/books/ada/a.vcf']);

        self::assertEquals([new RemoteCard('/books/ada/a.vcf', '"1"', 'BEGIN:VCARD')], $cards);
    }

    public function testTheErrorsOfTheXmlParserAreClearedAndItsModeRestored(): void
    {
        $internal = libxml_use_internal_errors(true);

        try {
            $this->client(new MockResponse('<d:multistatus xmlns:d="DAV:">', ['http_code' => 207]))->changes($this->book());
            self::fail('The report was read.');
        } catch (CardDavError) {
            self::assertTrue(libxml_use_internal_errors());
            self::assertSame([], libxml_get_errors());
        } finally {
            libxml_use_internal_errors($internal);
        }
    }

    public function testNoPathReadsNothing(): void
    {
        self::assertSame([], $this->client()->cards($this->book(), []));
        self::assertSame([], $this->requests);
    }

    public function testAReportReadsFiftyCardsAtMost(): void
    {
        self::assertSame([], $this->client($this->multistatus())->cards($this->book(), array_fill(0, 50, '/books/ada/a.vcf')));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('A report reads 50 cards at most.');

        $this->client()->cards($this->book(), array_fill(0, 51, '/books/ada/a.vcf'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function foreignPaths(): iterable
    {
        yield 'another book' => ['/books/bob/a.vcf'];
        yield 'the book itself' => ['/books/ada/'];
    }

    #[DataProvider('foreignPaths')]
    public function testOnlyCardsOfTheBookAreAskedFor(string $href): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The path is not a card of the address book.');

        $this->client()->cards($this->book(), [$href]);
    }

    public function testAMultigetAnswerLeavingTheBookIsAnError(): void
    {
        $this->expectException(CardDavError::class);
        $this->expectExceptionMessageIs('The CardDAV server answered a multiget report with what cannot be read: a path leaves the address book.');

        $this->client($this->multistatus('<d:response><d:href>https://evil.example/books/ada/a.vcf</d:href></d:response>'))->cards($this->book(), ['/books/ada/a.vcf']);
    }

    public function testARefusedMultigetIsAnError(): void
    {
        $this->expectException(CardDavError::class);
        $this->expectExceptionMessageIs('The CardDAV server answered 403 to a multiget report.');

        $this->client(new MockResponse('', ['http_code' => 403]))->cards($this->book(), ['/books/ada/a.vcf']);
    }

    public function testAMalformedMultigetIsAnError(): void
    {
        $this->expectException(CardDavError::class);
        $this->expectExceptionMessageIs('The CardDAV server answered a multiget report with what cannot be read: the answer is not well-formed XML.');

        $this->client(new MockResponse('<', ['http_code' => 207]))->cards($this->book(), ['/books/ada/a.vcf']);
    }

    public function testAPullFollowsTruncatedPagesThenReadsTheCards(): void
    {
        $paths = array_map(static fn (int $index): string => 'c'.$index.'.vcf', range(1, 51));
        $client = $this->client(
            $this->multistatus(...[...array_map(static fn (string $path): string => self::changed($path, '"1"'), $paths), self::changed('gone.vcf', '"1"'), $this->removed('old.vcf'), $this->own(507), '<d:sync-token>t1</d:sync-token>']),
            $this->multistatus($this->removed('gone.vcf'), self::changed('old.vcf', '"2"'), self::changed('c1.vcf', '"3"'), '<d:sync-token>t2</d:sync-token>'),
            $this->multistatus(...array_map(static fn (string $path): string => self::card($path, '"9"'), \array_slice($paths, 0, 50))),
            $this->multistatus(self::card('old.vcf', '"9"'), $this->removed('c51.vcf')),
        );

        $pull = $client->pull($this->book(), SyncToken::of('t0'));

        self::assertCount(51, $pull->cards);
        self::assertSame('/books/ada/c1.vcf', $pull->cards[0]->href);
        self::assertSame(['/books/ada/gone.vcf', '/books/ada/c51.vcf'], $pull->removed);
        self::assertSame('t2', $pull->token->value);
        self::assertTrue($pull->complete);
        self::assertCount(4, $this->requests);
        self::assertStringContainsString('<d:sync-token>t0</d:sync-token>', $this->body(0));
        self::assertStringContainsString('<d:sync-token>t1</d:sync-token>', $this->body(1));
        self::assertSame(50, substr_count($this->body(2), '<d:href>'));
        self::assertSame('<d:href>/books/ada/c51.vcf</d:href><d:href>/books/ada/old.vcf</d:href>', substr($this->body(3), (int) strpos($this->body(3), '<d:href>'), -\strlen('</c:addressbook-multiget>')));
        self::assertSame('/books/ada/old.vcf', $pull->cards[50]->href);
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function failedReadings(): iterable
    {
        yield 'busy for now' => [self::answered('b.vcf', 'HTTP/1.1 503 Service Unavailable'), 503, 'one card of a multiget report'];
        yield 'its address data' => [self::property('b.vcf', '<d:getetag>"1"</d:getetag>', 200, self::propstat('<c:address-data/>', 503)), 503, 'one card of a multiget report'];
        yield 'an answer cut by the server' => [self::answered('', 'HTTP/1.1 507 Insufficient Storage'), 507, 'a multiget report'];
        yield 'nothing said of it' => ['', 207, 'a multiget report'];
        yield 'no entity tag' => [self::property('b.vcf', '<c:address-data>x</c:address-data>', 200), 207, 'a multiget report'];
    }

    /**
     * The card is neither read nor removed: the pull fails, and the token of before gives it once the server can.
     */
    #[DataProvider('failedReadings')]
    public function testACardTheServerCouldNotGiveIsNeverCountedAsRemoved(string $failed, int $status, string $operation): void
    {
        $changes = $this->multistatus(self::changed('a.vcf', '"1"'), self::changed('b.vcf', '"1"'), '<d:sync-token>t1</d:sync-token>');
        $client = $this->client(
            $changes,
            $this->multistatus(self::card('a.vcf', '"1"'), $failed),
            clone $changes,
            $this->multistatus(self::card('a.vcf', '"1"'), self::card('b.vcf', '"1"')),
        );

        try {
            $client->pull($this->book(), SyncToken::of('t0'));
            self::fail('The cards were read.');
        } catch (CardDavError $cardDavError) {
            self::assertSame([$status, $operation], [$cardDavError->status, $cardDavError->operation]);
            self::assertStringNotContainsString('b.vcf', $cardDavError->getMessage());
        }

        $pull = $client->pull($this->book(), SyncToken::of('t0'));
        self::assertSame(['/books/ada/a.vcf', '/books/ada/b.vcf'], array_column($pull->cards, 'href'));
        self::assertSame([], $pull->removed);
    }

    public function testACardWhosePropertiesComeApartIsRead(): void
    {
        foreach ([['<d:getetag>"1"</d:getetag>', '<c:address-data>BEGIN:VCARD</c:address-data>'], ['<c:address-data>BEGIN:VCARD</c:address-data>', '<d:getetag>"1"</d:getetag>']] as [$first, $second]) {
            $cards = $this->client($this->multistatus(self::property('a.vcf', $first, 200, self::propstat($second, 200))))->cards($this->book(), ['/books/ada/a.vcf']);

            self::assertEquals([new RemoteCard('/books/ada/a.vcf', '"1"', 'BEGIN:VCARD')], $cards);
        }
    }

    public function testACardMissingFromTheAnswerIsSaidSo(): void
    {
        $this->expectException(CardDavError::class);
        $this->expectExceptionMessageIs('The CardDAV server answered a multiget report with what cannot be read: a card asked for is missing from the answer.');

        $this->client($this->multistatus(self::changed('a.vcf', '"1"'), '<d:sync-token>t1</d:sync-token>'), $this->multistatus())->pull($this->book());
    }

    public function testAFailureInTheLastBatchFailsThePull(): void
    {
        [$page, $batch] = $this->fiftyOneCards();

        $this->expectException(CardDavError::class);
        $this->expectExceptionMessageIs('The CardDAV server answered 503 to one card of a multiget report.');

        $this->client($page, $batch, $this->multistatus(self::answered('c51.vcf', 'HTTP/1.1 503 Service Unavailable')))->pull($this->book());
    }

    public function testACardTheServerSaysIsGoneWhenItIsReadIsRemoved(): void
    {
        $names = ['kept.vcf', 'not-found.vcf', 'gone.vcf', 'no-data.vcf', 'twice.vcf'];
        $pull = $this->client(
            $this->multistatus(...[...array_map(static fn (string $name): string => self::changed($name, '"1"'), $names), '<d:sync-token>t1</d:sync-token>']),
            $this->multistatus(
                self::card('kept.vcf', '"1"'),
                $this->removed('not-found.vcf'),
                self::answered('gone.vcf', 'HTTP/1.1 410 Gone'),
                self::property('no-data.vcf', '<d:getetag>"1"</d:getetag>', 200, self::propstat('<c:address-data/>', 404)),
                $this->removed('twice.vcf'),
                self::card('twice.vcf', '"1"'),
                $this->removed('unasked.vcf'),
            ),
        )->pull($this->book());

        self::assertSame(['/books/ada/kept.vcf', '/books/ada/twice.vcf'], array_column($pull->cards, 'href'));
        self::assertSame(['/books/ada/not-found.vcf', '/books/ada/gone.vcf', '/books/ada/no-data.vcf'], $pull->removed);
    }

    public function testAPathEscapedOtherwiseIsTheSameCard(): void
    {
        $pull = $this->client(
            $this->multistatus(self::changed('ada%40example.vcf', '"1"'), self::changed('bob%40example.vcf', '"1"'), '<d:sync-token>t1</d:sync-token>'),
            $this->multistatus(self::card('ada@example.vcf', '"1"'), $this->removed('bob@example.vcf')),
        )->pull($this->book());

        self::assertCount(1, $pull->cards);
        self::assertSame(['/books/ada/bob%40example.vcf'], $pull->removed, 'under the path the application knows');
    }

    public function testCardsLeavesOutWhatTheAnswerDoesNotGiveButNotAFailure(): void
    {
        $asked = ['/books/ada/a.vcf', '/books/ada/b.vcf'];

        self::assertCount(1, $this->client($this->multistatus(self::card('a.vcf', '"1"')))->cards($this->book(), $asked), 'nothing said of the other');

        $this->expectException(CardDavError::class);
        $this->expectExceptionMessageIs('The CardDAV server answered 403 to one card of a multiget report.');

        $this->client($this->multistatus(self::card('a.vcf', '"1"'), self::property('b.vcf', '<c:address-data/>', 403)))->cards($this->book(), $asked);
    }

    public function testAPullStopsAtTheClientsLimit(): void
    {
        $truncated = $this->multistatus($this->removed('a.vcf'), $this->own(507), '<d:sync-token>t</d:sync-token>');
        $pull = $this->clientWith([$truncated, $truncated, $truncated], 2)->pull($this->book());

        self::assertFalse($pull->complete);
        self::assertSame(['/books/ada/a.vcf'], $pull->removed);
        self::assertSame([], $pull->cards);
        self::assertCount(2, $this->requests);
    }

    public function testAPullReadsTwentyPagesByDefault(): void
    {
        $truncated = $this->multistatus($this->removed('a.vcf'), $this->own(507), '<d:sync-token>t</d:sync-token>');
        $pull = $this->client(...array_fill(0, 21, $truncated))->pull($this->book());

        self::assertFalse($pull->complete);
        self::assertCount(20, $this->requests);
    }

    public function testAPullKeepsTheRemovalsOfEveryPage(): void
    {
        $pull = $this->clientWith([
            $this->multistatus($this->removed('first.vcf'), $this->removed('a.vcf'), $this->own(507), '<d:sync-token>t1</d:sync-token>'),
            $this->multistatus($this->removed('a.vcf'), $this->removed('b.vcf'), '<d:sync-token>t2</d:sync-token>'),
        ], 5)->pull($this->book());

        self::assertSame(['/books/ada/first.vcf', '/books/ada/a.vcf', '/books/ada/b.vcf'], $pull->removed);
    }

    public function testAPagePastTheLimitsIsLeftToTheNextPull(): void
    {
        $first = $this->multistatus(self::changed('a.vcf', '"1"'), $this->removed('b.vcf'), $this->own(507), '<d:sync-token>t1</d:sync-token>');
        $second = $this->multistatus(self::changed('c.vcf', '"1"'), $this->removed('d.vcf'), '<d:sync-token>t2</d:sync-token>');
        // Two paths on each page, and the entity tag of the change.
        $weight = 2 * (2 * \strlen(self::BOOK.'a.vcf') + 3);

        foreach ([['maxCards' => 3], ['maxBytes' => $weight - 1]] as $limits) {
            $pull = $this->limited([$first, $second, $this->multistatus(self::card('a.vcf', '"1"'))], ...$limits)->pull($this->book());

            self::assertFalse($pull->complete);
            self::assertSame('t1', $pull->token->value);
            self::assertSame(['/books/ada/a.vcf'], array_column($pull->cards, 'href'));
            self::assertSame(['/books/ada/b.vcf'], $pull->removed);
        }

        $pull = $this->limited([$first, $second, $this->multistatus(self::card('a.vcf', '"1"'), self::card('c.vcf', '"1"'))], maxCards: 4)->pull($this->book());
        self::assertTrue($pull->complete);
        self::assertSame('t2', $pull->token->value);
        self::assertCount(2, $pull->cards);
    }

    public function testAFirstPagePastTheLimitsIsAnError(): void
    {
        $page = $this->multistatus(self::changed('a.vcf', '"1"'), $this->removed('b.vcf'), '<d:sync-token>t1</d:sync-token>');
        $weight = 2 * \strlen(self::BOOK.'a.vcf') + 3;
        $refused = [];

        foreach ([null, SyncToken::of('t0')] as $token) {
            foreach ([['maxCards' => 1], ['maxBytes' => $weight - 1]] as $limits) {
                try {
                    $this->limited([$page], ...$limits)->pull($this->book(), $token);
                } catch (CardDavError $cardDavError) {
                    $refused[] = $cardDavError->operation;
                    self::assertSame(207, $cardDavError->status);
                    self::assertStringNotContainsString('a.vcf', $cardDavError->getMessage());
                }
            }
        }

        self::assertSame(array_fill(0, 4, 'a synchronization report'), $refused);
        self::assertSame('t1', $this->limited([$page, $this->multistatus($this->removed('a.vcf'))], maxCards: 2, maxBytes: $weight)->pull($this->book())->token->value);
    }

    public function testTheCardsAreCountedBatchAfterBatchEvenThoseNotAskedFor(): void
    {
        [$page, $batch, $last] = $this->fiftyOneCards();
        $more = $this->multistatus(self::card('c51.vcf', '"1"'), self::card('unasked.vcf', '"1"'));

        self::assertCount(51, $this->limited([$page, $batch, $last], maxCards: 51)->pull($this->book())->cards);
        self::assertCount(52, $this->limited([$page, $batch, $more], maxCards: 52)->pull($this->book())->cards);

        $this->expectException(CardDavError::class);
        $this->expectExceptionMessageIs('The CardDAV server answered a multiget report with more than one pull gathers, 51 cards or 67108864 bytes: read the address book page by page with changes() and cards(), or raise the limits.');

        $this->limited([$page, $batch, $more], maxCards: 51)->pull($this->book());
    }

    public function testTheBytesOfTheCardsAreCountedOverTheWholePull(): void
    {
        $answers = $this->fiftyOneCards();
        $cards = $this->limited($answers)->pull($this->book())->cards;
        $weight = array_sum(array_map(static fn (RemoteCard $card): int => \strlen($card->href.$card->etag.$card->vcard), $cards));

        self::assertCount(51, $this->limited($answers, maxBytes: $weight)->pull($this->book())->cards);

        $this->expectException(CardDavError::class);
        $this->limited($answers, maxBytes: $weight - 1)->pull($this->book());
    }

    public function testTheLimitsOfAPullHaveDefaultsAndAreAtLeastOne(): void
    {
        $parameters = new ReflectionMethod(CardDavClient::class, '__construct')->getParameters();
        self::assertSame([20, 50_000, 67_108_864], [$parameters[1]->getDefaultValue(), $parameters[2]->getDefaultValue(), $parameters[3]->getDefaultValue()]);
        $this->limited([], maxCards: 1, maxBytes: 1);

        foreach ([['maxCards' => 0], ['maxBytes' => 0]] as $limits) {
            try {
                $this->limited([], ...$limits);
                self::fail('A limit of 0 is accepted.');
            } catch (InvalidArgumentException $invalidArgumentException) {
                self::assertSame('A pull gathers one card and one byte or more.', $invalidArgumentException->getMessage());
            }
        }
    }

    public function testAPullOfOnePageReadsOnce(): void
    {
        $pull = $this->clientWith([$this->multistatus('<d:sync-token>t</d:sync-token>')], 1)->pull($this->book());

        self::assertTrue($pull->complete);
        self::assertCount(1, $this->requests);
    }

    public function testAClientReadsOnePageOrMore(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('A pull reads one page of changes or more.');

        new CardDavClient(new MockHttpClient(), 0);
    }

    public function testANewCardIsWrittenOnlyIfItIsNew(): void
    {
        $outcome = $this->client(new MockResponse('', ['http_code' => 201, 'response_headers' => ['ETag' => '"7"']]))->save($this->book(), '/books/ada/a.vcf', 'BEGIN:VCARD');

        self::assertEquals(new Saved('/books/ada/a.vcf', '"7"'), $outcome);
        $request = $this->requests[0];
        self::assertSame('PUT', $request['method']);
        self::assertSame('https://dav.example.com/books/ada/a.vcf', $request['url']);
        self::assertContains('If-None-Match: *', $this->headers(0));
        self::assertContains('Content-Type: text/vcard; charset=utf-8', $this->headers(0));
        self::assertSame('BEGIN:VCARD', $this->body(0));
    }

    /**
     * @return iterable<string, array{int, array<string, string>, ?string}>
     */
    public static function saved(): iterable
    {
        yield 'a tag' => [204, ['ETag' => '"8"'], '"8"'];
        yield 'no tag' => [204, [], null];
        yield 'a weak tag' => [200, ['ETag' => 'W/"8"'], null];
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('saved')]
    public function testAChangedCardIsWrittenOnlyOverTheVersionTheApplicationKnew(int $status, array $headers, ?string $etag): void
    {
        $outcome = $this->client(new MockResponse('', ['http_code' => $status, 'response_headers' => $headers]))->save($this->book(), '/books/ada/a.vcf', 'BEGIN:VCARD', '"7"');

        self::assertEquals(new Saved('/books/ada/a.vcf', $etag), $outcome);
        self::assertContains('If-Match: "7"', $this->headers(0));
    }

    /**
     * RFC 9110, 13.1.1: `If-Match` compares strongly, and a weak tag never matches. Sent, it gave a conflict without end.
     */
    public function testACardIsNeitherWrittenNorDeletedOverAWeakEntityTag(): void
    {
        $client = $this->client(new MockResponse('', ['http_code' => 412]));
        $calls = [
            fn (): mixed => $client->save($this->book(), '/books/ada/a.vcf', 'BEGIN:VCARD', 'W/"8"'),
            fn (): mixed => $client->delete($this->book(), '/books/ada/a.vcf', 'W/"8"'),
        ];

        foreach ($calls as $call) {
            try {
                $call();
                self::fail('A weak entity tag was accepted.');
            } catch (ContactSyncException $exception) {
                self::assertInstanceOf(WeakEntityTag::class, $exception);
                self::assertSame('A card is written or deleted over a strong entity tag: the server gave a weak one, which matches no version.', $exception->getMessage());
            }
        }

        self::assertSame([], $this->requests);
    }

    public function testATagWhoseValueStartsLikeAWeakOneIsStrong(): void
    {
        $this->client(new MockResponse('', ['http_code' => 204]))->save($this->book(), '/books/ada/a.vcf', 'BEGIN:VCARD', '"W/8"');

        self::assertContains('If-Match: "W/8"', $this->headers(0));
        self::assertTrue(new RemoteCard('/a.vcf', '"W/8"', '')->hasStrongEtag());
        self::assertFalse(new RemoteCard('/a.vcf', 'W/"8"', '')->hasStrongEtag());
    }

    public function testAConflictWithAVersionOfAWeakEntityTagIsStillAConflict(): void
    {
        $outcome = $this->client(new MockResponse('', ['http_code' => 412]), $this->multistatus(self::card('a.vcf', 'W/"9"')))->save($this->book(), '/books/ada/a.vcf', 'OURS', '"7"');

        self::assertInstanceOf(Conflict::class, $outcome);
        self::assertFalse($outcome->theirs?->hasStrongEtag());
    }

    public function testAConflictKeepsBothVersions(): void
    {
        $outcome = $this->client(new MockResponse('', ['http_code' => 412]), $this->multistatus(self::card('a.vcf', '"9"')))->save($this->book(), '/books/ada/a.vcf', 'OURS', '"7"');

        self::assertEquals(new Conflict('/books/ada/a.vcf', 'OURS', new RemoteCard('/books/ada/a.vcf', '"9"', 'BEGIN:VCARD a.vcf')), $outcome);
        self::assertSame('REPORT', $this->requests[1]['method']);
    }

    public function testAConflictOnACardTheServerNoLongerHas(): void
    {
        $outcome = $this->client(new MockResponse('', ['http_code' => 412]), $this->multistatus($this->removed('a.vcf')))->save($this->book(), '/books/ada/a.vcf', 'OURS', '"7"');

        self::assertEquals(new Conflict('/books/ada/a.vcf', 'OURS', null), $outcome);
    }

    public function testAConflictOnACardTheServerLeavesOutOfItsAnswer(): void
    {
        $outcome = $this->client(new MockResponse('', ['http_code' => 412]), $this->multistatus())->save($this->book(), '/books/ada/a.vcf', 'OURS', '"7"');

        self::assertEquals(new Conflict('/books/ada/a.vcf', 'OURS', null), $outcome);
    }

    public function testAConflictWhoseOtherVersionCannotBeReadIsAnError(): void
    {
        $this->expectException(CardDavError::class);
        $this->expectExceptionMessageIs('The CardDAV server answered 503 to one card of a multiget report.');

        $this->client(new MockResponse('', ['http_code' => 412]), $this->multistatus(self::answered('a.vcf', 'HTTP/1.1 503 Service Unavailable')))->save($this->book(), '/books/ada/a.vcf', 'OURS', '"7"');
    }

    public function testARefusedWriteIsAnError(): void
    {
        $this->expectException(CardDavError::class);
        $this->expectExceptionMessageIs('The CardDAV server answered 415 to a card written.');

        $this->client(new MockResponse('', ['http_code' => 415]))->save($this->book(), '/books/ada/a.vcf', 'BEGIN:VCARD');
    }

    public function testOnlyACardOfTheBookIsWritten(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->client()->save($this->book(), '/books/bob/a.vcf', 'BEGIN:VCARD');
    }

    /**
     * @return iterable<string, array{int, DeleteOutcome}>
     */
    public static function deletions(): iterable
    {
        yield 'no content' => [204, DeleteOutcome::Deleted];
        yield 'ok' => [200, DeleteOutcome::Deleted];
        yield 'not found' => [404, DeleteOutcome::AlreadyGone];
        yield 'gone' => [410, DeleteOutcome::AlreadyGone];
        yield 'changed' => [412, DeleteOutcome::Conflict];
    }

    #[DataProvider('deletions')]
    public function testACardIsDeletedOnlyAtTheVersionTheApplicationKnew(int $status, DeleteOutcome $outcome): void
    {
        self::assertSame($outcome, $this->client(new MockResponse('', ['http_code' => $status]))->delete($this->book(), '/books/ada/a.vcf', '"7"'));
        self::assertSame('DELETE', $this->requests[0]['method']);
        self::assertSame('https://dav.example.com/books/ada/a.vcf', $this->requests[0]['url']);
        self::assertContains('If-Match: "7"', $this->headers(0));
        self::assertArrayNotHasKey('body', array_filter($this->requests[0]['options'], static fn (mixed $value): bool => '' !== $value));
    }

    public function testARefusedDeletionIsAnError(): void
    {
        $this->expectException(CardDavError::class);
        $this->expectExceptionMessageIs('The CardDAV server answered 423 to a card deleted.');

        $this->client(new MockResponse('', ['http_code' => 423]))->delete($this->book(), '/books/ada/a.vcf', '"7"');
    }

    public function testAnUnreachableServerIsAnError(): void
    {
        try {
            $this->client(new MockResponse('', ['error' => 'Connection refused']))->delete($this->book(), '/books/ada/a.vcf', '"7"');
            self::fail('The server was reached.');
        } catch (CardDavError $cardDavError) {
            self::assertSame('The CardDAV server could not be reached for a card deleted.', $cardDavError->getMessage());
            self::assertSame(0, $cardDavError->status);
            self::assertNotNull($cardDavError->getPrevious());
        }
    }

    public function testAServerLostWhileAnsweringIsAnError(): void
    {
        $this->expectException(CardDavError::class);
        $this->expectExceptionMessageIs('The CardDAV server could not be reached for a synchronization report.');

        $this->client(new MockResponse(['<d:multi', new RuntimeException('lost')], ['http_code' => 207]))->changes($this->book());
    }

    public function testAnAnswerTooLargeIsGivenUp(): void
    {
        $chunk = str_repeat('a', 1_048_576);
        $response = new MockResponse((static function () use ($chunk): Generator {
            for ($index = 0; $index <= 16; ++$index) {
                yield $chunk;
            }

            yield 'x';
        })(), ['http_code' => 207]);

        $recorder = new class(new MockHttpClient($response)) implements HttpClientInterface {
            use DecoratorTrait;

            public ?ResponseInterface $last = null;

            /**
             * @param array<mixed> $options
             */
            public function request(string $method, string $url, array $options = []): ResponseInterface
            {
                return $this->last = $this->client->request($method, $url, $options);
            }
        };

        try {
            new CardDavClient($recorder)->changes($this->book());
            self::fail('The answer was read.');
        } catch (CardDavError $cardDavError) {
            self::assertSame('The CardDAV server answered a synchronization report with what cannot be read: the answer is too large.', $cardDavError->getMessage());
            self::assertSame(207, $cardDavError->status);
            self::assertTrue($recorder->last?->getInfo('canceled'));
        }
    }

    public function testAnAnswerOfTheLimitIsRead(): void
    {
        $this->expectException(CardDavError::class);
        $this->expectExceptionMessageIs('The CardDAV server answered a synchronization report with what cannot be read: the answer is not well-formed XML.');

        $this->client(new MockResponse(str_split(str_repeat('a', CardDavClient::MAX_ANSWER_BYTES), 1_048_576), ['http_code' => 207]))->changes($this->book());
    }

    public function testABearerTokenSignsTheRequest(): void
    {
        $this->client(new MockResponse('', ['http_code' => 204]))->delete(new AddressBook('https://dav.example.com/books/ada/', Credentials::bearer('tok')), '/books/ada/a.vcf', '"1"');

        self::assertContains('Authorization: Bearer tok', $this->headers(0));
    }

    private function client(MockResponse ...$responses): CardDavClient
    {
        return $this->clientWith(array_values($responses));
    }

    /**
     * @param list<MockResponse> $responses
     */
    private function clientWith(array $responses, ?int $maxPages = null): CardDavClient
    {
        $this->requests = [];
        $http = new MockHttpClient(function (string $method, string $url, array $options) use (&$responses): MockResponse {
            $this->requests[] = ['method' => $method, 'url' => $url, 'options' => $options];

            return array_shift($responses) ?? new MockResponse('', ['http_code' => 500]);
        });

        return null === $maxPages ? new CardDavClient($http) : new CardDavClient($http, $maxPages);
    }

    /**
     * @param list<MockResponse> $responses
     */
    private function limited(array $responses, int $maxCards = 50_000, int $maxBytes = 67_108_864): CardDavClient
    {
        return new CardDavClient(new MockHttpClient($responses), maxCards: $maxCards, maxBytes: $maxBytes);
    }

    /**
     * @return array{MockResponse, MockResponse, MockResponse} a page of 51 changes, then their cards in two batches
     */
    private function fiftyOneCards(): array
    {
        $paths = array_map(static fn (int $index): string => 'c'.$index.'.vcf', range(1, 51));

        return [
            $this->multistatus(...[...array_map(static fn (string $path): string => self::changed($path, '"1"'), $paths), '<d:sync-token>t1</d:sync-token>']),
            $this->multistatus(...array_map(static fn (string $path): string => self::card($path, '"1"'), \array_slice($paths, 0, 50))),
            $this->multistatus(self::card('c51.vcf', '"1"')),
        ];
    }

    /**
     * @return array<mixed>
     */
    private function headers(int $index): array
    {
        $headers = $this->requests[$index]['options']['headers'] ?? null;
        self::assertIsArray($headers);

        return $headers;
    }

    private function body(int $index): string
    {
        $body = $this->requests[$index]['options']['body'] ?? null;
        self::assertIsString($body);

        return $body;
    }

    private function book(): AddressBook
    {
        return new AddressBook('https://dav.example.com'.self::BOOK, Credentials::basic('ada', 'app password'));
    }

    private function multistatus(string ...$parts): MockResponse
    {
        return new MockResponse(self::document(...$parts), ['http_code' => 207]);
    }

    private static function document(string ...$parts): string
    {
        return '<?xml version="1.0" encoding="utf-8"?><d:multistatus xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:carddav">'.implode('', $parts).'</d:multistatus>';
    }

    private static function changed(string $path, string $etag): string
    {
        return '<d:response><d:href>'.self::BOOK.$path.'</d:href><d:propstat><d:prop><d:getetag>'.$etag.'</d:getetag></d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat></d:response>';
    }

    private static function card(string $path, string $etag): string
    {
        return '<d:response><d:href>'.self::BOOK.$path.'</d:href><d:propstat><d:prop><d:getetag>'.$etag.'</d:getetag><c:address-data>BEGIN:VCARD '.$path.'</c:address-data></d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat></d:response>';
    }

    private static function answered(string $path, string $line): string
    {
        return '<d:response><d:href>'.self::BOOK.$path.'</d:href><d:status>'.$line.'</d:status></d:response>';
    }

    private static function property(string $path, string $property, int $status, string ...$others): string
    {
        return '<d:response><d:href>'.self::BOOK.$path.'</d:href>'.self::propstat($property, $status).implode('', $others).'</d:response>';
    }

    private static function propstat(string $property, int $status): string
    {
        return '<d:propstat><d:prop>'.$property.'</d:prop><d:status>HTTP/1.1 '.$status.' Status</d:status></d:propstat>';
    }

    private function removed(string $path): string
    {
        return '<d:response><d:href>'.self::BOOK.$path.'</d:href><d:status>HTTP/1.1 404 Not Found</d:status></d:response>';
    }

    private function own(int $status): string
    {
        return '<d:response><d:href>'.self::BOOK.'</d:href><d:status>HTTP/1.1 '.$status.' Status</d:status></d:response>';
    }
}
