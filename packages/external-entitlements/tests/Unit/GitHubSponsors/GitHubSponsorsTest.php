<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Tests\Unit\GitHubSponsors;

use Phil\ExternalEntitlements\Exception\InvalidEntitlement;
use Phil\ExternalEntitlements\Exception\InvalidPayload;
use Phil\ExternalEntitlements\Exception\SourceUnavailable;
use Phil\ExternalEntitlements\GitHubSponsors\GitHubSponsors;
use Phil\ExternalEntitlements\Internal\GraphQl;
use Phil\ExternalEntitlements\Membership;
use Phil\ExternalEntitlements\MembershipStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(GitHubSponsors::class)]
#[CoversClass(GraphQl::class)]
#[CoversClass(SourceUnavailable::class)]
final class GitHubSponsorsTest extends TestCase
{
    public function testEveryPageIsReadWithTheTokenAndWithoutRedirects(): void
    {
        $requests = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$method, $url, $options['headers'], $options['body'], $options['max_redirects'], $options['timeout']];

            return 1 === \count($requests)
                ? self::json(Sponsorships::page([Sponsorships::node(2), Sponsorships::node(3, oneTime: true), Sponsorships::node(4, 'T2', type: 'Organization')], 'Y3Vyc29yOjM='))
                : self::json(Sponsorships::page([Sponsorships::node(5)]));
        });

        $members = iterator_to_array(new GitHubSponsors($client, 'ghp_token', 'ph-il', 'sponsors', 2.5)->members(), false);

        self::assertSame(['2', '4', '5'], array_map(static fn (Membership $membership): string => $membership->memberId, $members));
        self::assertSame([[Sponsorships::TIER], ['T2']], [$members[0]->levels, $members[1]->levels]);
        self::assertSame(MembershipStatus::Active, $members[0]->status);
        self::assertNull($members[0]->paidThrough);
        self::assertSame('sponsors', $members[0]->source);
        self::assertCount(2, $requests);
        self::assertSame(['POST', 'https://api.github.com/graphql'], [$requests[0][0], $requests[0][1]]);
        self::assertIsArray($requests[0][2]);
        self::assertContains('Authorization: Bearer ghp_token', $requests[0][2]);
        self::assertSame(['login' => 'ph-il', 'first' => 100, 'after' => null], $this->variables($requests[0][3]));
        self::assertSame(['login' => 'ph-il', 'first' => 100, 'after' => 'Y3Vyc29yOjM='], $this->variables($requests[1][3]));
        self::assertStringContainsString('sponsorshipsAsMaintainer(first: $first, after: $after, activeOnly: true, includePrivate: true)', $this->query($requests[0][3]));
        self::assertSame(0, $requests[0][4]);
        self::assertSame(2.5, $requests[0][5]);
    }

    public function testTheDefaultsAreGitHubSponsorsAndTenSeconds(): void
    {
        $timeout = null;
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$timeout): MockResponse {
            $timeout = $options['timeout'];

            return self::json(Sponsorships::page([Sponsorships::node(1)]));
        });

        $members = iterator_to_array(new GitHubSponsors($client, 'ghp_token', 'ph-il')->members(), false);

        self::assertSame('github-sponsors', $members[0]->source);
        self::assertSame('1', $members[0]->memberId);
        self::assertSame(10.0, $timeout);
    }

    public function testAPageWithoutPageInfoIsTheLast(): void
    {
        $client = new MockHttpClient([self::json(['data' => ['repositoryOwner' => ['sponsorshipsAsMaintainer' => ['nodes' => []]]]])]);

        self::assertSame([], iterator_to_array(new GitHubSponsors($client, 'ghp_token', 'ph-il')->members()));
    }

    /**
     * @return iterable<string, array{MockResponse, SourceUnavailable}>
     */
    public static function unavailable(): iterable
    {
        yield 'an answer other than 200' => [new MockResponse('{}', ['http_code' => 401]), SourceUnavailable::because('github-sponsors', 'GitHub answered 401')];
        yield 'a redirect' => [new MockResponse('', ['http_code' => 301, 'response_headers' => ['Location' => 'https://example.com/']]), SourceUnavailable::because('github-sponsors', 'GitHub answered 301')];
        yield 'errors' => [self::json(['data' => Sponsorships::page([])['data'], 'errors' => [['message' => 'rate limited']]]), SourceUnavailable::because('github-sponsors', 'GitHub answered with errors')];
        yield 'an empty list of errors' => [self::json(['errors' => []]), SourceUnavailable::because('github-sponsors', 'GitHub answered with errors')];
        yield 'an unknown login' => [self::json(['data' => ['repositoryOwner' => null]]), SourceUnavailable::because('github-sponsors', 'GitHub knows no "ph-il"')];
    }

    #[DataProvider('unavailable')]
    public function testWhatIsNotAnAnswerIsUnavailable(MockResponse $response, SourceUnavailable $expected): void
    {
        $this->expectExceptionObject($expected);

        iterator_to_array(new GitHubSponsors(new MockHttpClient($response), 'ghp_token', 'ph-il')->members());
    }

    public function testATransportFailureIsUnavailable(): void
    {
        $client = new MockHttpClient(static fn (): MockResponse => throw new TransportException('Connection refused'));

        $this->expectExceptionObject(SourceUnavailable::because('github-sponsors', 'Connection refused'));

        iterator_to_array(new GitHubSponsors($client, 'ghp_token', 'ph-il')->members());
    }

    public function testATransportFailureWhileReadingTheBodyIsUnavailable(): void
    {
        $client = new MockHttpClient(new MockResponse([new TransportException('Connection reset')]));

        $this->expectException(SourceUnavailable::class);

        iterator_to_array(new GitHubSponsors($client, 'ghp_token', 'ph-il')->members());
    }

    public function testPagesThatNeverEndAreUnavailable(): void
    {
        $requests = 0;
        $client = new MockHttpClient(static function () use (&$requests): MockResponse {
            ++$requests;

            return self::json(Sponsorships::page([], 'again'));
        });

        try {
            iterator_to_array(new GitHubSponsors($client, 'ghp_token', 'ph-il')->members());
            self::fail('The listing ended.');
        } catch (SourceUnavailable $sourceUnavailable) {
            self::assertSame('The source "github-sponsors" could not be read: more than 1000 pages.', $sourceUnavailable->getMessage());
        }

        self::assertSame(GitHubSponsors::MAX_PAGES, $requests);
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>|string, string, string}>
     */
    public static function invalidPages(): iterable
    {
        $nodes = 'data.repositoryOwner.sponsorshipsAsMaintainer.nodes';

        yield 'not JSON' => ['{', '', 'not JSON'];
        yield 'no data' => [['extensions' => []], 'data', 'not an object'];
        yield 'no sponsorships' => [['data' => ['repositoryOwner' => []]], 'data.repositoryOwner.sponsorshipsAsMaintainer', 'not an object'];
        yield 'no nodes' => [['data' => ['repositoryOwner' => ['sponsorshipsAsMaintainer' => []]]], $nodes, 'not a list'];
        yield 'nodes keyed' => [['data' => ['repositoryOwner' => ['sponsorshipsAsMaintainer' => ['nodes' => ['a' => Sponsorships::node()]]]]], $nodes, 'not a list'];
        yield 'a node that is a string' => [Sponsorships::page(['node']), $nodes.'[0]', 'not an object'];
        yield 'a sponsor without an id' => [Sponsorships::page([['tier' => ['id' => 'T'], 'sponsorEntity' => []]]), $nodes.'[0].sponsorEntity.databaseId', 'not a positive integer'];
        yield 'no sponsor' => [Sponsorships::page([['tier' => ['id' => 'T']]]), $nodes.'[0].sponsorEntity.databaseId', 'not a positive integer'];
        yield 'a sponsor id of zero' => [Sponsorships::page([Sponsorships::node(0)]), $nodes.'[0].sponsorEntity.databaseId', 'not a positive integer'];
        yield 'a sponsor id that is a string' => [Sponsorships::page([['tier' => ['id' => 'T'], 'sponsorEntity' => ['databaseId' => '2']]]), $nodes.'[0].sponsorEntity.databaseId', 'not a positive integer'];
        yield 'no tier' => [Sponsorships::page([['sponsorEntity' => ['databaseId' => 2]]]), $nodes.'[0].tier.id', 'not a string'];
        yield 'a tier without an id' => [Sponsorships::page([['tier' => [], 'sponsorEntity' => ['databaseId' => 2]]]), $nodes.'[0].tier.id', 'not a string'];
        yield 'a next page without a cursor' => [Sponsorships::page([], ''), 'data.repositoryOwner.sponsorshipsAsMaintainer.pageInfo.endCursor', 'not a cursor'];
        yield 'a next page with a cursor that is a number' => [['data' => ['repositoryOwner' => ['sponsorshipsAsMaintainer' => ['pageInfo' => ['hasNextPage' => true, 'endCursor' => 3], 'nodes' => []]]]], 'data.repositoryOwner.sponsorshipsAsMaintainer.pageInfo.endCursor', 'not a cursor'];
    }

    /**
     * @param array<array-key, mixed>|string $page
     */
    #[DataProvider('invalidPages')]
    public function testAPageOutsideGitHubsShapeIsRefusedWithItsPlace(array|string $page, string $path, string $reason): void
    {
        $client = new MockHttpClient(\is_string($page) ? new MockResponse($page) : self::json($page));

        $this->expectExceptionObject(InvalidPayload::at($path, $reason));

        iterator_to_array(new GitHubSponsors($client, 'ghp_token', 'ph-il')->members());
    }

    public function testATierIdOutsideTheShapeOfAnIdIsRefused(): void
    {
        $client = new MockHttpClient(self::json(Sponsorships::page([Sponsorships::node(2, 'a/b')])));

        $this->expectException(InvalidPayload::class);
        $this->expectExceptionMessageIsOrContains('The platform document is invalid at data.repositoryOwner.sponsorshipsAsMaintainer.nodes[0]: The entitlement is invalid: the level');

        iterator_to_array(new GitHubSponsors($client, 'ghp_token', 'ph-il')->members());
    }

    /**
     * @return iterable<string, array{string, string, string, float, string}>
     */
    public static function invalidSettings(): iterable
    {
        yield 'empty token' => ['', 'ph-il', 'github-sponsors', 1.0, 'the token is not printable ASCII without spaces'];
        yield 'token with a space' => ['ghp token', 'ph-il', 'github-sponsors', 1.0, 'the token is not printable ASCII without spaces'];
        yield 'token with a line feed' => ["ghp_token\n", 'ph-il', 'github-sponsors', 1.0, 'the token is not printable ASCII without spaces'];
        yield 'empty login' => ['t', '', 'github-sponsors', 1.0, 'the login is not a GitHub login'];
        yield 'login starting with a dash' => ['t', '-ph-il', 'github-sponsors', 1.0, 'the login is not a GitHub login'];
        yield 'login with an underscore' => ['t', 'ph_il', 'github-sponsors', 1.0, 'the login is not a GitHub login'];
        yield 'login of 40 characters' => ['t', str_repeat('a', 40), 'github-sponsors', 1.0, 'the login is not a GitHub login'];
        yield 'login with a trailing line feed' => ['t', "ph-il\n", 'github-sponsors', 1.0, 'the login is not a GitHub login'];
        yield 'zero timeout' => ['t', 'ph-il', 'github-sponsors', 0.0, 'the wait for GitHub is not positive'];
    }

    #[DataProvider('invalidSettings')]
    public function testInvalidSettingsAreRefused(string $token, string $login, string $source, float $timeout, string $reason): void
    {
        $this->expectExceptionObject(InvalidEntitlement::because($reason));

        new GitHubSponsors(new MockHttpClient(), $token, $login, $source, $timeout);
    }

    public function testTheLongestLoginIsTaken(): void
    {
        $client = new MockHttpClient(self::json(Sponsorships::page([])));

        self::assertSame([], iterator_to_array(new GitHubSponsors($client, 't', 'A'.str_repeat('b-', 19), timeout: 0.001)->members()));
    }

    public function testASourceThatIsNotAKeyIsRefused(): void
    {
        $this->expectException(InvalidEntitlement::class);

        new GitHubSponsors(new MockHttpClient(), 't', 'ph-il', 'GitHub');
    }

    /**
     * @param array<array-key, mixed> $document
     */
    private static function json(array $document): MockResponse
    {
        return new MockResponse(json_encode($document, \JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<array-key, mixed>
     */
    private function variables(mixed $body): array
    {
        self::assertIsString($body);
        $request = json_decode($body, true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($request);
        self::assertIsArray($request['variables']);

        return $request['variables'];
    }

    private function query(mixed $body): string
    {
        self::assertIsString($body);
        $request = json_decode($body, true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($request);
        self::assertIsString($request['query']);

        return $request['query'];
    }
}
