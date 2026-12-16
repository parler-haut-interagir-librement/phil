<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Tests\Unit\Patreon;

use Phil\ExternalEntitlements\Exception\InvalidEntitlement;
use Phil\ExternalEntitlements\Exception\InvalidPayload;
use Phil\ExternalEntitlements\Exception\SourceUnavailable;
use Phil\ExternalEntitlements\Membership;
use Phil\ExternalEntitlements\Patreon\PatreonMembers;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(PatreonMembers::class)]
#[CoversClass(SourceUnavailable::class)]
final class PatreonMembersTest extends TestCase
{
    private const string FIRST_PAGE = 'https://www.patreon.com/api/oauth2/v2/campaigns/4242/members?include=currently_entitled_tiers&fields%5Bmember%5D=patron_status%2Clast_charge_date%2Clast_charge_status%2Cnext_charge_date%2Cpledge_cadence&page%5Bcount%5D=500';

    private const string SECOND_PAGE = 'https://www.patreon.com/api/oauth2/v2/campaigns/4242/members?page%5Bcursor%5D=abc';

    public function testEveryPageIsReadWithTheTokenAndWithoutRedirects(): void
    {
        $requests = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$method, $url, $options['headers'], $options['max_redirects'], $options['timeout']];

            return self::FIRST_PAGE === $url
                ? self::page([Members::resource('m-1'), Members::resource('m-2', tiers: [])], self::SECOND_PAGE)
                : self::page([Members::resource('m-3', ['patron_status' => 'former_patron'])]);
        });

        $members = iterator_to_array(new PatreonMembers($client, 'creator-token', '4242', 'patreon-fr', 2.5)->members(), false);

        self::assertSame(['m-1', 'm-2', 'm-3'], array_map(static fn (Membership $membership): string => $membership->memberId, $members));
        self::assertSame(['patreon-fr'], array_unique(array_map(static fn (Membership $membership): string => $membership->source, $members)));
        self::assertSame([[], ['101']], [$members[1]->levels, $members[2]->levels]);
        self::assertCount(2, $requests);
        self::assertSame(['GET', self::FIRST_PAGE], [$requests[0][0], $requests[0][1]]);
        self::assertSame(self::SECOND_PAGE, $requests[1][1]);
        self::assertIsArray($requests[0][2]);
        self::assertContains('Authorization: Bearer creator-token', $requests[0][2]);
        self::assertSame(0, $requests[0][3]);
        self::assertSame(2.5, $requests[0][4]);
    }

    public function testTheDefaultsArePatreonsAndTenSeconds(): void
    {
        $timeout = null;
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$timeout): MockResponse {
            $timeout = $options['timeout'];

            return self::page([Members::resource()]);
        });

        $members = iterator_to_array(new PatreonMembers($client, 'creator-token', '4242')->members(), false);

        self::assertSame('patreon', $members[0]->source);
        self::assertSame(10.0, $timeout);
    }

    public function testAnswersOtherThan200AreUnavailable(): void
    {
        $client = new MockHttpClient(new MockResponse('{"errors":[]}', ['http_code' => 429]));

        $this->expectExceptionObject(SourceUnavailable::because('patreon', 'Patreon answered 429'));

        iterator_to_array(new PatreonMembers($client, 'creator-token', '4242')->members());
    }

    public function testARedirectIsUnavailable(): void
    {
        $client = new MockHttpClient(new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location' => 'https://example.com/']]));

        $this->expectExceptionObject(SourceUnavailable::because('patreon', 'Patreon answered 302'));

        iterator_to_array(new PatreonMembers($client, 'creator-token', '4242')->members());
    }

    public function testATransportFailureIsUnavailable(): void
    {
        $client = new MockHttpClient(static fn (): MockResponse => throw new TransportException('Connection refused'));

        $this->expectExceptionObject(SourceUnavailable::because('patreon', 'Connection refused'));

        iterator_to_array(new PatreonMembers($client, 'creator-token', '4242')->members());
    }

    public function testATransportFailureWhileReadingTheBodyIsUnavailable(): void
    {
        $client = new MockHttpClient(new MockResponse([new TransportException('Connection reset')]));

        $this->expectException(SourceUnavailable::class);

        iterator_to_array(new PatreonMembers($client, 'creator-token', '4242')->members());
    }

    public function testANextPageOutsidePatreonsApiIsRefused(): void
    {
        $client = new MockHttpClient(self::page([Members::resource()], 'https://www.patreon.com.example.com/api/oauth2/v2/next'));
        $members = new PatreonMembers($client, 'creator-token', '4242')->members();

        self::assertSame('0f1e2d3c-aaaa-bbbb-cccc-000000000001', $members->current()->memberId);

        $this->expectExceptionObject(SourceUnavailable::because('patreon', "the next page is not on Patreon's API"));

        $members->next();
    }

    public function testANextPageThatIsNotAStringIsRefused(): void
    {
        $client = new MockHttpClient(new MockResponse(json_encode(['data' => [], 'links' => ['next' => 7]], \JSON_THROW_ON_ERROR)));

        $this->expectException(SourceUnavailable::class);

        iterator_to_array(new PatreonMembers($client, 'creator-token', '4242')->members());
    }

    public function testLinksWithoutANextPageEndTheListing(): void
    {
        $client = new MockHttpClient([
            new MockResponse(json_encode(['data' => [], 'links' => 'none'], \JSON_THROW_ON_ERROR)),
        ]);

        self::assertSame([], iterator_to_array(new PatreonMembers($client, 'creator-token', '4242')->members()));
    }

    public function testAListingThatNeverEndsStopsAfterAThousandPages(): void
    {
        $pages = 0;
        $client = new MockHttpClient(static function () use (&$pages): MockResponse {
            ++$pages;

            return self::page([], self::SECOND_PAGE);
        });

        try {
            iterator_to_array(new PatreonMembers($client, 'creator-token', '4242')->members());
            self::fail('The listing did not stop.');
        } catch (SourceUnavailable $sourceUnavailable) {
            self::assertSame('The source "patreon" could not be read: more than 1000 pages.', $sourceUnavailable->getMessage());
        }

        self::assertSame(1000, $pages);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidPages(): iterable
    {
        yield 'no data' => ['{"links":{}}', 'data'];
        yield 'data as an object' => ['{"data":{"type":"member","id":"m"}}', 'data'];
        yield 'a tier among the members' => ['{"data":[{"type":"member","id":"m"},{"type":"tier","id":"1"}]}', 'data[1]'];
    }

    #[DataProvider('invalidPages')]
    public function testAPageThatIsNotAListOfMembersIsInvalid(string $body, string $path): void
    {
        $client = new MockHttpClient(new MockResponse($body));

        try {
            iterator_to_array(new PatreonMembers($client, 'creator-token', '4242')->members());
            self::fail('The page was read.');
        } catch (InvalidPayload $invalidPayload) {
            self::assertSame($path, $invalidPayload->path);
        }
    }

    /**
     * @return iterable<string, array{string, string, float, string}>
     */
    public static function invalidSettings(): iterable
    {
        yield 'an empty token' => ['', '4242', 1.0, 'the access token is not printable ASCII without spaces'];
        yield 'a token with a space' => ['a b', '4242', 1.0, 'the access token is not printable ASCII without spaces'];
        yield 'a token with a line feed' => ["token\n", '4242', 1.0, 'the access token is not printable ASCII without spaces'];
        yield 'a campaign of letters' => ['token', 'abc', 1.0, 'the campaign id is not a number'];
        yield 'a campaign starting with 0' => ['token', '042', 1.0, 'the campaign id is not a number'];
        yield 'a campaign of 21 digits' => ['token', '1'.str_repeat('0', 20), 1.0, 'the campaign id is not a number'];
        yield 'a campaign with a slash' => ['token', '42/../x', 1.0, 'the campaign id is not a number'];
        yield 'a campaign with a line feed' => ['token', "42\n", 1.0, 'the campaign id is not a number'];
        yield 'a zero timeout' => ['token', '4242', 0.0, 'the wait for Patreon is not positive'];
    }

    #[DataProvider('invalidSettings')]
    public function testSettingsOutsideTheirShapeAreRefused(string $token, string $campaign, float $timeout, string $reason): void
    {
        $this->expectExceptionObject(InvalidEntitlement::because($reason));

        new PatreonMembers(new MockHttpClient(), $token, $campaign, 'patreon', $timeout);
    }

    public function testTheLongestCampaignIdIsTaken(): void
    {
        $url = null;
        $client = new MockHttpClient(static function (string $method, string $requested) use (&$url): MockResponse {
            $url = $requested;

            return self::page([]);
        });

        iterator_to_array(new PatreonMembers($client, '~token!', '1'.str_repeat('0', 19), timeout: 0.001)->members());

        self::assertStringStartsWith('https://www.patreon.com/api/oauth2/v2/campaigns/10000000000000000000/members?', (string) $url);
    }

    public function testTheSourceIsAKey(): void
    {
        $this->expectExceptionMessageIsOrContains('the source is not a key');

        new PatreonMembers(new MockHttpClient(), 'token', '4242', 'Patreon');
    }

    /**
     * @param list<array<string, mixed>> $members
     */
    private static function page(array $members, ?string $next = null): MockResponse
    {
        $document = ['data' => $members, 'included' => [], 'meta' => ['pagination' => ['total' => \count($members)]]];

        if (null !== $next) {
            $document['links'] = ['next' => $next];
        }

        return new MockResponse(json_encode($document, \JSON_THROW_ON_ERROR));
    }
}
