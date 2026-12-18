<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Patreon;

use Generator;
use Phil\ExternalEntitlements\Exception\InvalidEntitlement;
use Phil\ExternalEntitlements\Exception\InvalidPayload;
use Phil\ExternalEntitlements\Exception\SourceUnavailable;
use Phil\ExternalEntitlements\Internal\Json;
use Phil\ExternalEntitlements\Internal\Name;
use Phil\ExternalEntitlements\Membership;
use SensitiveParameter;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Reads every member of a campaign from Patreon's API v2, page after page, for `Ledger::reconcile()`.
 *
 * The creator's access token needs the `campaigns.members` scope. A redirect is not followed and the wait is
 * bounded; a next page outside Patreon's API is refused, so a document cannot send the token elsewhere.
 *
 * @see https://docs.patreon.com/#get-api-oauth2-v2-campaigns-campaign_id-members
 */
final readonly class PatreonMembers
{
    public const string API = 'https://www.patreon.com/api/oauth2/v2/';

    public const float DEFAULT_TIMEOUT = 10.0;

    /** Patreon's largest page. */
    public const int PAGE_SIZE = 500;

    /** 500 000 members: past that, a listing that keeps giving a next page is a loop. */
    public const int MAX_PAGES = 1000;

    private string $source;

    /**
     * @throws InvalidEntitlement when the token is empty, the campaign is not a number, the source is not a key or
     *                            the timeout is not positive
     */
    public function __construct(
        private HttpClientInterface $client,
        #[SensitiveParameter]
        private string $accessToken,
        private string $campaignId,
        string $source = PatreonMember::SOURCE,
        private float $timeout = self::DEFAULT_TIMEOUT,
    ) {
        if (1 !== preg_match('/^[\x21-\x7E]+$/D', $accessToken)) {
            throw InvalidEntitlement::because('the access token is not printable ASCII without spaces');
        }

        if (1 !== preg_match('/^[1-9][0-9]{0,19}$/D', $campaignId)) {
            throw InvalidEntitlement::because('the campaign id is not a number');
        }

        if ($timeout <= 0.0) {
            throw InvalidEntitlement::because('the wait for Patreon is not positive');
        }

        $this->source = Name::key($source, 'source');
    }

    /**
     * @return Generator<int, Membership>
     *
     * @throws SourceUnavailable when a page cannot be read, Patreon answers other than 200, or the pages do not end
     * @throws InvalidPayload    when a page is not a list of member resources
     */
    public function members(): Generator
    {
        $url = self::API.'campaigns/'.$this->campaignId.'/members?'.http_build_query([
            'include' => 'currently_entitled_tiers',
            'fields[member]' => implode(',', PatreonMember::FIELDS),
            'page[count]' => self::PAGE_SIZE,
        ], '', '&', \PHP_QUERY_RFC3986);

        for ($page = 0; null !== $url; ++$page) {
            if ($page >= self::MAX_PAGES) {
                throw SourceUnavailable::because($this->source, \sprintf('more than %d pages', self::MAX_PAGES));
            }

            $document = Json::object($this->get($url));
            $members = $document['data'] ?? null;

            if (!\is_array($members) || !array_is_list($members)) {
                throw InvalidPayload::at('data', 'not a list');
            }

            foreach ($members as $index => $member) {
                yield PatreonMember::fromResource($member, \sprintf('data[%d]', $index), $this->source);
            }

            $url = $this->next($document);
        }
    }

    private function get(string $url): string
    {
        try {
            $response = $this->client->request('GET', $url, [
                'headers' => ['Authorization' => 'Bearer '.$this->accessToken],
                'max_redirects' => 0,
                'timeout' => $this->timeout,
            ]);
            $status = $response->getStatusCode();

            if (200 !== $status) {
                throw SourceUnavailable::because($this->source, \sprintf('Patreon answered %d', $status));
            }

            return $response->getContent();
        } catch (TransportExceptionInterface $transportException) {
            throw SourceUnavailable::because($this->source, $transportException->getMessage());
        }
    }

    /**
     * The next page Patreon links to, only under the API's own address: the access token goes with the request.
     *
     * @param array<array-key, mixed> $document
     *
     * @psalm-taint-escape ssrf
     */
    private function next(array $document): ?string
    {
        $links = $document['links'] ?? null;
        $next = \is_array($links) ? $links['next'] ?? null : null;

        if (null === $next) {
            return null;
        }

        if (!\is_string($next) || !str_starts_with($next, self::API)) {
            throw SourceUnavailable::because($this->source, "the next page is not on Patreon's API");
        }

        return $next;
    }
}
