<?php

declare(strict_types=1);

namespace Phil\Listings\Tests\Unit\Fixture;

use Override;
use Phil\Listings\Contract\ResponseStore;
use Phil\Listings\ListingId;
use Phil\Listings\MemberId;
use Phil\Listings\Response;

final class InMemoryResponseStore implements ResponseStore
{
    /** @var array<string, Response> */
    public array $responses = [];

    /** Another request's response, kept as soon as the rules have counted the open ones. */
    public ?Response $concurrent = null;

    #[Override]
    public function countOpen(ListingId $listing): int
    {
        $count = \count(array_filter($this->responses, static fn (Response $response): bool => $response->listing->equals($listing) && $response->isOpen()));

        if ($this->concurrent instanceof Response) {
            $this->responses[$this->concurrent->id->value] = $this->concurrent;
        }

        return $count;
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
}
