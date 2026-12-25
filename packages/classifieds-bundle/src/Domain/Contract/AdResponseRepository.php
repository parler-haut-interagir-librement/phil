<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain\Contract;

use Phil\ClassifiedsBundle\Domain\Model\AdResponse;
use Phil\Listings\Contract\ResponseStore;
use Phil\Listings\ListingId;
use Phil\Listings\MemberId;
use Phil\Listings\ResponseId;

/**
 * Where the responses to the ads are kept. {@see ResponseStore::add()} takes a new response and
 * {@see ResponseStore::save()} the next state of one already added, both inside {@see AdRepository::change()}, which
 * writes it: an identifier taken at the same instant by a response to another ad fails there.
 */
interface AdResponseRepository extends ResponseStore
{
    public function get(ResponseId $id): ?AdResponse;

    /**
     * The response as it is now, read again inside {@see AdRepository::change()}.
     */
    public function current(ResponseId $id): ?AdResponse;

    /**
     * The responses to the ad, newest first.
     *
     * @return list<AdResponse>
     */
    public function ofAd(ListingId $ad, int $limit, int $offset): array;

    /**
     * Every response that waits for the author, read again; a kind bounds how many an ad takes.
     *
     * @return list<AdResponse>
     */
    public function pending(ListingId $ad): array;

    public function countPending(ListingId $ad): int;

    /**
     * The responses the member sent, newest first.
     *
     * @return list<AdResponse>
     */
    public function ofRespondent(MemberId $respondent, int $limit, int $offset): array;

    /**
     * Whether the author accepted a response of the member, which shows them the exact place.
     */
    public function hasAccepted(ListingId $ad, MemberId $respondent): bool;

    /**
     * Whether the member was ever put in touch with another through an ad, as an author or as a respondent.
     */
    public function hasMadeContact(MemberId $member): bool;

    /**
     * Deletes the responses the member sent, for good.
     */
    public function removeOfRespondent(MemberId $respondent): void;
}
