<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\GitHubSponsors;

use Generator;
use Phil\ExternalEntitlements\Exception\InvalidEntitlement;
use Phil\ExternalEntitlements\Exception\InvalidPayload;
use Phil\ExternalEntitlements\Exception\SourceUnavailable;
use Phil\ExternalEntitlements\Internal\GraphQl;
use Phil\ExternalEntitlements\Internal\Name;
use Phil\ExternalEntitlements\Membership;
use Phil\ExternalEntitlements\MembershipStatus;
use SensitiveParameter;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Reads every active monthly sponsor of a user or an organization from GitHub's GraphQL API, page after page, for
 * `Ledger::reconcile()`. Each is active with no known end: GitHub renews until a cancellation, which its webhook
 * announces. One-time sponsorships are left out, as the webhook leaves them.
 *
 * The token must be the maintainer's, or an organization owner's, for private sponsorships to be listed.
 *
 * @see https://docs.github.com/en/graphql/reference/interfaces#sponsorable
 */
final readonly class GitHubSponsors
{
    public const string API = 'https://api.github.com/graphql';

    public const float DEFAULT_TIMEOUT = 10.0;

    /** GitHub's largest page. */
    public const int PAGE_SIZE = 100;

    /** 100 000 sponsors: past that, a listing that keeps giving a next page is a loop. */
    public const int MAX_PAGES = 1000;

    private const string QUERY = <<<'GRAPHQL'
        query ($login: String!, $first: Int!, $after: String) {
          repositoryOwner(login: $login) {
            ... on Sponsorable {
              sponsorshipsAsMaintainer(first: $first, after: $after, activeOnly: true, includePrivate: true) {
                pageInfo { hasNextPage endCursor }
                nodes {
                  isOneTimePayment
                  tier { id }
                  sponsorEntity { ... on User { databaseId } ... on Organization { databaseId } }
                }
              }
            }
          }
        }
        GRAPHQL;

    private string $source;

    private GraphQl $graphQl;

    /**
     * @param string $login the user or organization sponsored
     *
     * @throws InvalidEntitlement when the token is empty, the login is not a GitHub login, the source is not a key or
     *                            the timeout is not positive
     */
    public function __construct(
        HttpClientInterface $client,
        #[SensitiveParameter]
        string $token,
        private string $login,
        string $source = GitHubSponsorship::SOURCE,
        float $timeout = self::DEFAULT_TIMEOUT,
    ) {
        if (1 !== preg_match('/^[\x21-\x7E]+$/D', $token)) {
            throw InvalidEntitlement::because('the token is not printable ASCII without spaces');
        }

        if (1 !== preg_match('/^[A-Za-z0-9](?:[A-Za-z0-9-]{0,38})$/D', $login)) {
            throw InvalidEntitlement::because('the login is not a GitHub login');
        }

        if ($timeout <= 0.0) {
            throw InvalidEntitlement::because('the wait for GitHub is not positive');
        }

        $this->source = Name::key($source, 'source');
        $this->graphQl = new GraphQl($client, self::API, ['Authorization' => 'Bearer '.$token], $timeout, $this->source, 'GitHub');
    }

    /**
     * @return Generator<int, Membership>
     *
     * @throws SourceUnavailable when a page cannot be read, GitHub answers other than 200 or with errors, the login is
     *                           unknown, or the pages do not end
     * @throws InvalidPayload    when a page is not a list of sponsorships
     */
    public function members(): Generator
    {
        $cursor = null;

        for ($page = 0; 0 === $page || null !== $cursor; ++$page) {
            if ($page >= self::MAX_PAGES) {
                throw SourceUnavailable::because($this->source, \sprintf('more than %d pages', self::MAX_PAGES));
            }

            $data = $this->graphQl->query(self::QUERY, ['login' => $this->login, 'first' => self::PAGE_SIZE, 'after' => $cursor]);
            $owner = $data['repositoryOwner'] ?? null;

            if (!\is_array($owner)) {
                throw SourceUnavailable::because($this->source, \sprintf('GitHub knows no "%s"', $this->login));
            }

            $sponsorships = $owner['sponsorshipsAsMaintainer'] ?? null;

            if (!\is_array($sponsorships)) {
                throw InvalidPayload::at('data.repositoryOwner.sponsorshipsAsMaintainer', 'not an object');
            }

            $nodes = $sponsorships['nodes'] ?? null;

            if (!\is_array($nodes) || !array_is_list($nodes)) {
                throw InvalidPayload::at('data.repositoryOwner.sponsorshipsAsMaintainer.nodes', 'not a list');
            }

            foreach ($nodes as $index => $node) {
                $membership = $this->membership($node, \sprintf('data.repositoryOwner.sponsorshipsAsMaintainer.nodes[%d]', $index));

                if ($membership instanceof Membership) {
                    yield $membership;
                }
            }

            $cursor = $this->next($sponsorships);
        }
    }

    private function membership(mixed $node, string $path): ?Membership
    {
        if (!\is_array($node)) {
            throw InvalidPayload::at($path, 'not an object');
        }

        if (true === ($node['isOneTimePayment'] ?? null)) {
            return null;
        }

        $sponsor = $node['sponsorEntity'] ?? null;
        $sponsorId = \is_array($sponsor) ? $sponsor['databaseId'] ?? null : null;

        if (!\is_int($sponsorId) || $sponsorId < 1) {
            throw InvalidPayload::at($path.'.sponsorEntity.databaseId', 'not a positive integer');
        }

        $tier = $node['tier'] ?? null;
        $tierId = \is_array($tier) ? $tier['id'] ?? null : null;

        if (!\is_string($tierId)) {
            throw InvalidPayload::at($path.'.tier.id', 'not a string');
        }

        try {
            return Membership::of($this->source, (string) $sponsorId, MembershipStatus::Active, [$tierId]);
        } catch (InvalidEntitlement $invalidEntitlement) {
            throw InvalidPayload::at($path, $invalidEntitlement->getMessage());
        }
    }

    /**
     * @param array<array-key, mixed> $sponsorships
     */
    private function next(array $sponsorships): ?string
    {
        $pageInfo = $sponsorships['pageInfo'] ?? null;

        if (!\is_array($pageInfo) || true !== ($pageInfo['hasNextPage'] ?? null)) {
            return null;
        }

        $cursor = $pageInfo['endCursor'] ?? null;

        if (!\is_string($cursor) || '' === $cursor) {
            throw InvalidPayload::at('data.repositoryOwner.sponsorshipsAsMaintainer.pageInfo.endCursor', 'not a cursor');
        }

        return $cursor;
    }
}
