<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Infrastructure\Memory;

use Override;
use Phil\Listings\Contract\ResponseStore;
use Phil\Listings\ListingId;
use Phil\Listings\MemberId;
use Phil\Listings\Response;
use Phil\Listings\ResponseId;

/**
 * The responses in memory, for tests and demonstrations; nothing outlives the process.
 */
final class InMemoryResponses implements ResponseStore
{
    /** @var array<string, Response> */
    private array $responses = [];

    #[Override]
    public function countOpen(ListingId $listing): int
    {
        return \count(array_filter($this->responses, static fn (Response $response): bool => $response->listing->equals($listing) && $response->isOpen()));
    }

    #[Override]
    public function hasOpen(ListingId $listing, MemberId $respondent): bool
    {
        return array_any($this->responses, static fn (Response $response): bool => $response->listing->equals($listing) && $response->respondent->equals($respondent) && $response->isOpen());
    }

    #[Override]
    public function add(Response $response): bool
    {
        if (isset($this->responses[$response->id->value])) {
            return false;
        }

        $this->responses[$response->id->value] = $response;

        return true;
    }

    #[Override]
    public function save(Response $response): void
    {
        $this->responses[$response->id->value] = $response;
    }

    public function get(ResponseId $id): ?Response
    {
        return $this->responses[$id->value] ?? null;
    }

    public function reset(): void
    {
        $this->responses = [];
    }
}
