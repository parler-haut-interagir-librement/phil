<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\OpenCollective;

use DateTimeImmutable;
use Generator;
use Phil\ExternalEntitlements\Exception\InvalidEntitlement;
use Phil\ExternalEntitlements\Exception\InvalidPayload;
use Phil\ExternalEntitlements\Exception\SourceUnavailable;
use Phil\ExternalEntitlements\Internal\GraphQl;
use Phil\ExternalEntitlements\Internal\Moment;
use Phil\ExternalEntitlements\Internal\Name;
use Phil\ExternalEntitlements\Membership;
use Phil\ExternalEntitlements\MembershipStatus;
use SensitiveParameter;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Reads every contributor with an active recurring contribution to a collective from Open Collective's GraphQL API
 * v2, for `Ledger::reconcile()`. The member is the contributing account's id, the levels the tiers of its
 * contributions, the paid period runs to the next charge.
 *
 * Open Collective signs none of its webhooks, so this rereading is the adapter's only way in: an application that
 * receives a webhook rereads rather than trusting its body.
 *
 * @see https://graphql-docs-v2.opencollective.com/queries/orders
 */
final readonly class OpenCollectiveMembers
{
    public const string API = 'https://api.opencollective.com/graphql/v2';

    public const string SOURCE = 'open-collective';

    public const float DEFAULT_TIMEOUT = 10.0;

    /** Open Collective allows 1000; 100 keeps each answer small. */
    public const int PAGE_SIZE = 100;

    /** 100 000 contributions: past that, a listing that keeps giving more is a loop. */
    public const int MAX_PAGES = 1000;

    private const string QUERY = <<<'GRAPHQL'
        query ($slug: String!, $limit: Int!, $offset: Int!) {
          orders(account: {slug: $slug}, filter: INCOMING, onlyActiveSubscriptions: true, limit: $limit, offset: $offset) {
            totalCount
            nodes {
              frequency
              nextChargeDate
              fromAccount { id }
              tier { id }
            }
          }
        }
        GRAPHQL;

    private string $source;

    private GraphQl $graphQl;

    /**
     * @param string  $collective the slug of the collective contributed to
     * @param ?string $token      a personal token; contributions are public, the token raises the rate limit
     *
     * @throws InvalidEntitlement when the token is empty, the collective is not a slug, the source is not a key or
     *                            the timeout is not positive
     */
    public function __construct(
        HttpClientInterface $client,
        private string $collective,
        #[SensitiveParameter]
        ?string $token = null,
        string $source = self::SOURCE,
        float $timeout = self::DEFAULT_TIMEOUT,
    ) {
        if (null !== $token && 1 !== preg_match('/^[\x21-\x7E]+$/D', $token)) {
            throw InvalidEntitlement::because('the token is not printable ASCII without spaces');
        }

        if (1 !== preg_match('/^[a-z0-9](?:[a-z0-9-]{0,254})$/D', $collective)) {
            throw InvalidEntitlement::because('the collective is not a slug of lowercase letters, digits and dashes');
        }

        if ($timeout <= 0.0) {
            throw InvalidEntitlement::because('the wait for Open Collective is not positive');
        }

        $this->source = Name::key($source, 'source');
        $this->graphQl = new GraphQl($client, self::API, null === $token ? [] : ['Personal-Token' => $token], $timeout, $this->source, 'Open Collective');
    }

    /**
     * One membership per contributor, its contributions read whole first: one account may fund several tiers.
     *
     * @return Generator<int, Membership>
     *
     * @throws SourceUnavailable when a page cannot be read, Open Collective answers other than 200 or with errors, or
     *                           the pages do not end
     * @throws InvalidPayload    when a page is not a list of contributions
     */
    public function members(): Generator
    {
        /** @var array<array-key, array{levels: list<string>, paidThrough: ?DateTimeImmutable}> $members */
        $members = [];

        for ($page = 0, $offset = 0;; ++$page) {
            if ($page >= self::MAX_PAGES) {
                throw SourceUnavailable::because($this->source, \sprintf('more than %d pages', self::MAX_PAGES));
            }

            [$nodes, $total] = $this->page($offset);

            foreach ($nodes as $index => $node) {
                $this->add($members, $node, \sprintf('data.orders.nodes[%d]', $index));
            }

            $offset += \count($nodes);

            if ([] === $nodes || $offset >= $total) {
                break;
            }
        }

        foreach ($members as $memberId => $member) {
            try {
                yield Membership::of($this->source, (string) $memberId, MembershipStatus::Active, array_values(array_unique($member['levels'])), $member['paidThrough']);
            } catch (InvalidEntitlement $invalidEntitlement) {
                throw InvalidPayload::at('data.orders', $invalidEntitlement->getMessage());
            }
        }
    }

    /**
     * @return array{list<mixed>, int}
     */
    private function page(int $offset): array
    {
        $data = $this->graphQl->query(self::QUERY, ['slug' => $this->collective, 'limit' => self::PAGE_SIZE, 'offset' => $offset]);
        $orders = $data['orders'] ?? null;

        if (!\is_array($orders)) {
            throw InvalidPayload::at('data.orders', 'not an object');
        }

        $nodes = $orders['nodes'] ?? null;

        if (!\is_array($nodes) || !array_is_list($nodes)) {
            throw InvalidPayload::at('data.orders.nodes', 'not a list');
        }

        $total = $orders['totalCount'] ?? null;

        if (!\is_int($total)) {
            throw InvalidPayload::at('data.orders.totalCount', 'not an integer');
        }

        return [$nodes, $total];
    }

    /**
     * @param array<array-key, array{levels: list<string>, paidThrough: ?DateTimeImmutable}> $members
     */
    private function add(array &$members, mixed $node, string $path): void
    {
        if (!\is_array($node)) {
            throw InvalidPayload::at($path, 'not an object');
        }

        // A one-time contribution pays once and is no membership, as on the other platforms.
        if ('ONETIME' === ($node['frequency'] ?? null)) {
            return;
        }

        $account = $node['fromAccount'] ?? null;
        $memberId = \is_array($account) ? $account['id'] ?? null : null;

        if (!\is_string($memberId)) {
            throw InvalidPayload::at($path.'.fromAccount.id', 'not a string');
        }

        $tier = $node['tier'] ?? null;
        $tierId = \is_array($tier) ? $tier['id'] ?? null : null;

        if (null !== $tierId && !\is_string($tierId)) {
            throw InvalidPayload::at($path.'.tier.id', 'not a string');
        }

        $nextCharge = $node['nextChargeDate'] ?? null;

        if (null !== $nextCharge && !\is_string($nextCharge)) {
            throw InvalidPayload::at($path.'.nextChargeDate', 'not a string');
        }

        $member = $members[$memberId] ?? ['levels' => [], 'paidThrough' => null];

        if (null !== $tierId) {
            $member['levels'][] = $tierId;
        }

        if (null !== $nextCharge) {
            $paidThrough = Moment::parse($nextCharge, $path.'.nextChargeDate');
            // Several contributions renew on their own dates: the member holds every level until the latest.
            $member['paidThrough'] = null === $member['paidThrough'] ? $paidThrough : max($member['paidThrough'], $paidThrough);
        }

        $members[$memberId] = $member;
    }
}
