<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Tests\Unit\OpenCollective;

use DateTimeImmutable;
use Phil\ExternalEntitlements\Exception\InvalidEntitlement;
use Phil\ExternalEntitlements\Exception\InvalidPayload;
use Phil\ExternalEntitlements\Exception\SourceUnavailable;
use Phil\ExternalEntitlements\FeatureMap;
use Phil\ExternalEntitlements\InMemoryEntitlementStore;
use Phil\ExternalEntitlements\Internal\GraphQl;
use Phil\ExternalEntitlements\Ledger;
use Phil\ExternalEntitlements\Membership;
use Phil\ExternalEntitlements\MembershipStatus;
use Phil\ExternalEntitlements\OpenCollective\OpenCollectiveMembers;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(OpenCollectiveMembers::class)]
#[CoversClass(GraphQl::class)]
#[CoversClass(SourceUnavailable::class)]
final class OpenCollectiveMembersTest extends TestCase
{
    public function testEveryPageIsReadAndEachContributorIsOneMembership(): void
    {
        $requests = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$method, $url, $options['headers'], $options['body'], $options['max_redirects'], $options['timeout']];

            return 1 === \count($requests)
                ? self::page(4, [
                    self::order('acc-1', 'tier-gold', '2027-01-10T00:00:00.000Z'),
                    self::order('acc-2', null, null),
                    self::order('acc-3', 'tier-gold', '2027-01-01T00:00:00.000Z', 'ONETIME'),
                ])
                : self::page(4, [self::order('acc-1', 'tier-silver', '2027-01-05T00:00:00.000Z', 'YEARLY')]);
        });

        $members = iterator_to_array(new OpenCollectiveMembers($client, 'phil', 'oc-token', 'oc', 2.5)->members(), false);

        self::assertSame(['acc-1', 'acc-2'], array_map(static fn (Membership $membership): string => $membership->memberId, $members));
        self::assertSame(['tier-gold', 'tier-silver'], $members[0]->levels);
        self::assertSame('2027-01-10T00:00:00+00:00', $members[0]->paidThrough?->format(\DATE_ATOM));
        self::assertSame([], $members[1]->levels);
        self::assertNull($members[1]->paidThrough);
        self::assertSame(MembershipStatus::Active, $members[0]->status);
        self::assertSame('oc', $members[0]->source);
        self::assertCount(2, $requests);
        self::assertSame(['POST', 'https://api.opencollective.com/graphql/v2'], [$requests[0][0], $requests[0][1]]);
        self::assertIsArray($requests[0][2]);
        self::assertContains('Personal-Token: oc-token', $requests[0][2]);
        self::assertSame(['slug' => 'phil', 'limit' => 100, 'offset' => 0], $this->variables($requests[0][3]));
        self::assertSame(['slug' => 'phil', 'limit' => 100, 'offset' => 3], $this->variables($requests[1][3]));
        self::assertStringContainsString('orders(account: {slug: $slug}, filter: INCOMING, onlyActiveSubscriptions: true, limit: $limit, offset: $offset)', $this->query($requests[0][3]));
        self::assertSame(0, $requests[0][4]);
        self::assertSame(2.5, $requests[0][5]);
    }

    public function testTheLatestNextChargeHoldsWhateverTheOrder(): void
    {
        $client = new MockHttpClient(self::page(6, [
            self::order('acc-1', 'a', '2027-01-10T00:00:00Z'),
            self::order('acc-1', 'b', null),
            self::order('acc-1', 'c', '2027-01-05T00:00:00Z'),
            self::order('acc-2', 'a', null),
            self::order('acc-2', 'b', '2027-01-05T00:00:00Z'),
            self::order('acc-2', 'c', '2027-01-10T00:00:00Z'),
        ]));

        $members = iterator_to_array(new OpenCollectiveMembers($client, 'phil')->members(), false);

        self::assertSame('2027-01-10T00:00:00+00:00', $members[0]->paidThrough?->format(\DATE_ATOM));
        self::assertSame('2027-01-10T00:00:00+00:00', $members[1]->paidThrough?->format(\DATE_ATOM));
    }

    public function testTwoContributionsToOneTierGiveTheLevelOnce(): void
    {
        $client = new MockHttpClient(self::page(3, [self::order('acc-1', 'b', null), self::order('acc-1', 'b', null), self::order('acc-1', 'a', null)]));

        self::assertSame(['b', 'a'], iterator_to_array(new OpenCollectiveMembers($client, 'phil')->members(), false)[0]->levels);
    }

    public function testWithoutATokenNoneIsSentAndTheDefaultsHold(): void
    {
        $options = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $sent) use (&$options): MockResponse {
            $options = $sent;

            return self::page(1, [self::order('12345', '678', null)]);
        });

        $members = iterator_to_array(new OpenCollectiveMembers($client, 'phil')->members(), false);

        self::assertSame('open-collective', $members[0]->source);
        self::assertSame('12345', $members[0]->memberId);
        self::assertSame(['678'], $members[0]->levels);
        self::assertSame(10.0, $options['timeout']);
        self::assertIsArray($options['headers']);
        self::assertSame([], preg_grep('/^Personal-Token/i', $options['headers']));
    }

    public function testAnEmptyPageEndsTheListing(): void
    {
        $requests = 0;
        $client = new MockHttpClient(static function () use (&$requests): MockResponse {
            ++$requests;

            return self::page(50, []);
        });

        self::assertSame([], iterator_to_array(new OpenCollectiveMembers($client, 'phil')->members()));
        self::assertSame(1, $requests);
    }

    public function testPagesThatNeverEndAreUnavailable(): void
    {
        $requests = 0;
        $client = new MockHttpClient(static function () use (&$requests): MockResponse {
            ++$requests;

            return self::page(\PHP_INT_MAX, [self::order('acc-'.$requests, null, null)]);
        });

        try {
            iterator_to_array(new OpenCollectiveMembers($client, 'phil')->members());
            self::fail('The listing ended.');
        } catch (SourceUnavailable $sourceUnavailable) {
            self::assertSame('The source "open-collective" could not be read: more than 1000 pages.', $sourceUnavailable->getMessage());
        }

        self::assertSame(OpenCollectiveMembers::MAX_PAGES, $requests);
    }

    public function testTheListingIsReadWholeBeforeAnyMembershipIsGiven(): void
    {
        $client = new MockHttpClient([self::page(2, [self::order('acc-1', null, null)]), new MockResponse('', ['http_code' => 503])]);
        $members = new OpenCollectiveMembers($client, 'phil')->members();

        $this->expectExceptionObject(SourceUnavailable::because('open-collective', 'Open Collective answered 503'));

        $members->current();
    }

    public function testATransportFailureIsUnavailable(): void
    {
        $client = new MockHttpClient(static fn (): MockResponse => throw new TransportException('Connection refused'));

        $this->expectExceptionObject(SourceUnavailable::because('open-collective', 'Connection refused'));

        iterator_to_array(new OpenCollectiveMembers($client, 'phil')->members());
    }

    public function testErrorsAreUnavailable(): void
    {
        $client = new MockHttpClient(new MockResponse(json_encode(['data' => ['orders' => null], 'errors' => [['message' => 'No account found']]], \JSON_THROW_ON_ERROR)));

        $this->expectExceptionObject(SourceUnavailable::because('open-collective', 'Open Collective answered with errors'));

        iterator_to_array(new OpenCollectiveMembers($client, 'phil')->members());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidPages(): iterable
    {
        yield 'no orders' => [['data' => []], 'data.orders', 'not an object'];
        yield 'no nodes' => [['data' => ['orders' => ['totalCount' => 0]]], 'data.orders.nodes', 'not a list'];
        yield 'nodes keyed' => [['data' => ['orders' => ['totalCount' => 1, 'nodes' => ['a' => []]]]], 'data.orders.nodes', 'not a list'];
        yield 'no total' => [['data' => ['orders' => ['nodes' => []]]], 'data.orders.totalCount', 'not an integer'];
        yield 'a total that is a string' => [['data' => ['orders' => ['totalCount' => '1', 'nodes' => []]]], 'data.orders.totalCount', 'not an integer'];
        yield 'an order that is a string' => [['data' => ['orders' => ['totalCount' => 1, 'nodes' => ['order']]]], 'data.orders.nodes[0]', 'not an object'];
        yield 'no account' => [['data' => ['orders' => ['totalCount' => 1, 'nodes' => [['tier' => null]]]]], 'data.orders.nodes[0].fromAccount.id', 'not a string'];
        yield 'an account id that is a number' => [['data' => ['orders' => ['totalCount' => 1, 'nodes' => [['fromAccount' => ['id' => 1]]]]]], 'data.orders.nodes[0].fromAccount.id', 'not a string'];
        yield 'a tier id that is a number' => [['data' => ['orders' => ['totalCount' => 1, 'nodes' => [['fromAccount' => ['id' => 'a'], 'tier' => ['id' => 1]]]]]], 'data.orders.nodes[0].tier.id', 'not a string'];
        yield 'a next charge that is a number' => [['data' => ['orders' => ['totalCount' => 1, 'nodes' => [['fromAccount' => ['id' => 'a'], 'nextChargeDate' => 1]]]]], 'data.orders.nodes[0].nextChargeDate', 'not a string'];
        yield 'a next charge that is not a moment' => [['data' => ['orders' => ['totalCount' => 1, 'nodes' => [['fromAccount' => ['id' => 'a'], 'nextChargeDate' => '2027-01-01']]]]], 'data.orders.nodes[0].nextChargeDate', 'not an RFC 3339 moment'];
    }

    /**
     * @param array<string, mixed> $page
     */
    #[DataProvider('invalidPages')]
    public function testAPageOutsideOpenCollectivesShapeIsRefusedWithItsPlace(array $page, string $path, string $reason): void
    {
        $client = new MockHttpClient(new MockResponse(json_encode($page, \JSON_THROW_ON_ERROR)));

        $this->expectExceptionObject(InvalidPayload::at($path, $reason));

        iterator_to_array(new OpenCollectiveMembers($client, 'phil')->members());
    }

    public function testAnAccountIdOutsideTheShapeOfAnIdIsRefused(): void
    {
        $client = new MockHttpClient(self::page(1, [self::order('a b', null, null)]));

        $this->expectException(InvalidPayload::class);
        $this->expectExceptionMessageIsOrContains('The platform document is invalid at data.orders: The entitlement is invalid: the member id');

        iterator_to_array(new OpenCollectiveMembers($client, 'phil')->members());
    }

    /**
     * @return iterable<string, array{string, ?string, float, string}>
     */
    public static function invalidSettings(): iterable
    {
        yield 'empty token' => ['phil', '', 1.0, 'the token is not printable ASCII without spaces'];
        yield 'token with a space' => ['phil', 'a b', 1.0, 'the token is not printable ASCII without spaces'];
        yield 'token with a trailing line feed' => ['phil', "oc-token\n", 1.0, 'the token is not printable ASCII without spaces'];
        yield 'empty collective' => ['', null, 1.0, 'the collective is not a slug of lowercase letters, digits and dashes'];
        yield 'collective in uppercase' => ['Phil', null, 1.0, 'the collective is not a slug of lowercase letters, digits and dashes'];
        yield 'collective starting with a dash' => ['-phil', null, 1.0, 'the collective is not a slug of lowercase letters, digits and dashes'];
        yield 'collective with a slash' => ['phil/x', null, 1.0, 'the collective is not a slug of lowercase letters, digits and dashes'];
        yield 'collective of 256 characters' => [str_repeat('a', 256), null, 1.0, 'the collective is not a slug of lowercase letters, digits and dashes'];
        yield 'collective with a trailing line feed' => ["phil\n", null, 1.0, 'the collective is not a slug of lowercase letters, digits and dashes'];
        yield 'zero timeout' => ['phil', null, 0.0, 'the wait for Open Collective is not positive'];
    }

    #[DataProvider('invalidSettings')]
    public function testInvalidSettingsAreRefused(string $collective, ?string $token, float $timeout, string $reason): void
    {
        $this->expectExceptionObject(InvalidEntitlement::because($reason));

        new OpenCollectiveMembers(new MockHttpClient(), $collective, $token, timeout: $timeout);
    }

    public function testTheLongestCollectiveIsTaken(): void
    {
        $client = new MockHttpClient(self::page(0, []));

        self::assertSame([], iterator_to_array(new OpenCollectiveMembers($client, '1'.str_repeat('a-', 127), timeout: 0.001)->members()));
    }

    public function testASourceThatIsNotAKeyIsRefused(): void
    {
        $this->expectException(InvalidEntitlement::class);

        new OpenCollectiveMembers(new MockHttpClient(), 'phil', source: 'OC');
    }

    public function testTheLedgerEndsTheContributorsNoLongerListed(): void
    {
        $ledger = new Ledger(new InMemoryEntitlementStore(), FeatureMap::of('open-collective', ['tier-gold' => ['early-access']], ['backer']));
        $now = new DateTimeImmutable('2026-12-21T00:00:00Z');
        $first = new OpenCollectiveMembers(new MockHttpClient(self::page(2, [self::order('acc-1', 'tier-gold', null), self::order('acc-2', null, '2027-01-10T00:00:00Z')])), 'phil');
        $ledger->reconcile('open-collective', $first->members(), $now);

        self::assertSame(['backer', 'early-access'], $ledger->features('open-collective', 'acc-1', $now));
        self::assertSame(['backer'], $ledger->features('open-collective', 'acc-2', new DateTimeImmutable('2027-01-09T23:59:59Z')));

        $second = new OpenCollectiveMembers(new MockHttpClient(self::page(1, [self::order('acc-2', null, '2027-01-10T00:00:00Z')])), 'phil');
        $ledger->reconcile('open-collective', $second->members(), $now);

        self::assertSame([], $ledger->features('open-collective', 'acc-1', $now));
        self::assertSame(['backer'], $ledger->features('open-collective', 'acc-2', $now));
    }

    /**
     * @param list<mixed> $nodes
     */
    private static function page(int $total, array $nodes): MockResponse
    {
        return new MockResponse(json_encode(['data' => ['orders' => ['totalCount' => $total, 'nodes' => $nodes]]], \JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    private static function order(string $account, ?string $tier, ?string $nextCharge, string $frequency = 'MONTHLY'): array
    {
        return [
            'frequency' => $frequency,
            'nextChargeDate' => $nextCharge,
            'fromAccount' => ['id' => $account],
            'tier' => null === $tier ? null : ['id' => $tier],
        ];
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
