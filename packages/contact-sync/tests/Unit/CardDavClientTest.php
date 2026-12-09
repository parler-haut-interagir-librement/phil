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
use Phil\ContactSync\Exception\InvalidSyncToken;
use Phil\ContactSync\Multistatus;
use Phil\ContactSync\Pull;
use Phil\ContactSync\RemoteCard;
use Phil\ContactSync\Saved;
use Phil\ContactSync\SyncToken;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\DecoratorTrait;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

#[CoversClass(CardDavClient::class)]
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
        $client = $this->client($this->multistatus('<d:response><d:status>HTTP/1.1 404 Not Found</d:status></d:response>', '<d:response><d:href>/books/ada/f.vcf</d:href><d:propstat><d:prop><d:getetag>'."\n".' "5" </d:getetag></d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat></d:response>', self::changed('a.vcf', '"3"'), '<d:response><d:href>/books/ada/b.vcf</d:href><d:status>HTTP/1.1 404 Not Found</d:status></d:response>', '<d:response><d:href>/books/ada/c.vcf</d:href><d:status>HTTP/1.1 404 Not Found</d:status></d:response>', self::changed('c.vcf', '"4"'), '<d:response><d:href>/books/ada/a.vcf</d:href><d:status>HTTP/1.1 404 Not Found</d:status></d:response>', '<d:response><d:href>/books/ada/d.vcf</d:href><d:propstat><d:prop><d:getetag/></d:prop><d:status>HTTP/1.1 404 Not Found</d:status></d:propstat></d:response>', '<d:response><d:href>/books/ada/e.vcf</d:href><d:status>BROKEN HTTP/1.1 404</d:status></d:response>', '<d:sync-token>tok&amp;2</d:sync-token>'));

        $page = $client->changes($this->book(), SyncToken::of('tok<1>"\'&'));

        self::assertSame(['/books/ada/f.vcf' => '"5"', '/books/ada/c.vcf' => '"4"'], $page->changed);
        self::assertSame(['/books/ada/b.vcf', '/books/ada/a.vcf'], $page->removed);
        self::assertSame('tok&2', $page->token->value);
        self::assertStringContainsString('<d:sync-token>tok&lt;1&gt;&quot;&apos;&amp;</d:sync-token>', $this->body(0));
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
        yield 'a DTD' => ['<!DOCTYPE d [<!ENTITY x "y">]><d:multistatus xmlns:d="DAV:"/>', 'the answer declares a DTD.'];
        yield 'a DTD in lowercase' => ['<!doctype d><d:multistatus xmlns:d="DAV:"/>', 'the answer declares a DTD.'];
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
        $client = $this->client($this->multistatus('<d:response><d:href>/books/ada/a.vcf</d:href><d:propstat><d:prop><d:getetag>"1"</d:getetag><c:address-data>BEGIN:VCARD&#13;'."\n".'END:VCARD&#13;'."\n".'</c:address-data></d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat></d:response>', '<d:response><d:href>/books/ada/b%20c.vcf</d:href><d:propstat><d:prop><d:getetag>"2"</d:getetag><c:address-data><![CDATA[BEGIN:VCARD]]></c:address-data></d:prop><d:status>HTTP/1.1 200</d:status></d:propstat></d:response>', '<d:response><d:href>/books/ada/gone.vcf</d:href><d:status>HTTP/1.1 404 Not Found</d:status></d:response>', '<d:response><d:href>/books/ada/no-data.vcf</d:href><d:propstat><d:prop><d:getetag>"3"</d:getetag></d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat><d:propstat><d:prop><c:address-data>x</c:address-data></d:prop><d:status>HTTP/1.1 403 Forbidden</d:status></d:propstat></d:response>', '<d:response><d:href>/books/ada/no-tag.vcf</d:href><d:propstat><d:prop><c:address-data>x</c:address-data></d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat></d:response>', '<d:response xmlns:card="urn:ietf:params:xml:ns:carddav"><d:href>/books/ada/d.vcf</d:href><d:propstat><d:prop><d:getetag>"4"</d:getetag><card:address-data> BEGIN:VCARD </card:address-data></d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat></d:response>'));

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
            $this->multistatus(self::card('old.vcf', '"9"')),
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

    private function removed(string $path): string
    {
        return '<d:response><d:href>'.self::BOOK.$path.'</d:href><d:status>HTTP/1.1 404 Not Found</d:status></d:response>';
    }

    private function own(int $status): string
    {
        return '<d:response><d:href>'.self::BOOK.'</d:href><d:status>HTTP/1.1 '.$status.' Status</d:status></d:response>';
    }
}
