<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\Listings\Criteria;
use Phil\Listings\KindPolicy;
use Phil\Listings\Listing;
use Phil\Listings\ListingId;
use Phil\Listings\ListingKind;
use Phil\Listings\Location;
use Phil\Listings\MemberId;
use Phil\Listings\Response;
use Phil\Listings\ResponseId;
use Phil\Listings\Title;
use Phil\MatchmakingBundle\Domain\AcceptanceMode;
use Phil\MatchmakingBundle\Domain\PlacePreference;
use Phil\MatchmakingBundle\Domain\ResponseRecord;
use Phil\MatchmakingBundle\Infrastructure\Memory\InMemoryPartnerListings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InMemoryPartnerListings::class)]
#[UsesClass(PlacePreference::class)]
#[UsesClass(ResponseRecord::class)]
final class InMemoryPartnerListingsTest extends TestCase
{
    private DateTimeImmutable $at;

    private KindPolicy $partners;

    private InMemoryPartnerListings $store;

    protected function setUp(): void
    {
        $this->at = new DateTimeImmutable('2026-12-09T12:00:00Z');
        $this->partners = KindPolicy::of(ListingKind::of('partners'), lifetimeDays: 30);
        $this->store = new InMemoryPartnerListings();
    }

    public function testAListingIsKeptAndReset(): void
    {
        $listing = $this->published('L-1', $this->at);
        $this->store->save($listing);

        self::assertSame($listing, $this->store->get(ListingId::of('L-1')));

        $this->store->reset();

        self::assertNull($this->store->get(ListingId::of('L-1')));
    }

    public function testAnAddedListingNeverReplacesAnother(): void
    {
        $listing = $this->published('L-1', $this->at);

        self::assertTrue($this->store->add($listing));
        self::assertFalse($this->store->add($this->published('L-1', $this->at)));
        self::assertSame($listing, $this->store->get(ListingId::of('L-1')));
    }

    public function testVisibleListingsOfTheKindAndPlaceComeNewestFirst(): void
    {
        $this->store->save($this->published('L-1', $this->at));
        $this->store->save($this->published('L-2', $this->at->modify('+1 hour')));
        $this->store->save($this->published('L-3', $this->at, Location::area('Laval')));
        $this->store->save($this->published('L-4', $this->at, policy: KindPolicy::of(ListingKind::of('jobs'))));
        $this->store->save($this->published('L-5', $this->at->modify('-40 days')));
        $this->store->save(Listing::draft(ListingId::of('L-6'), $this->partners, MemberId::of('ann'), Title::of('Draft'), Criteria::of(), Location::online(), null, $this->at));

        self::assertSame(['L-2', 'L-1'], $this->ids($this->store->visible($this->partners->kind, PlacePreference::online(), $this->at->modify('+2 hours'))));
    }

    public function testTheListingsExpiringByAnInstantComeSoonestFirstUpToTheLimit(): void
    {
        $this->store->save($this->published('L-1', $this->at->modify('+2 days')));
        $this->store->save($this->published('L-2', $this->at));
        $this->store->save($this->published('L-3', $this->at->modify('+3 days')));
        $this->store->save($this->published('L-4', $this->at, policy: KindPolicy::of(ListingKind::of('jobs'))));
        $this->store->save(Listing::draft(ListingId::of('L-5'), $this->partners, MemberId::of('ann'), Title::of('Draft'), Criteria::of(), Location::online(), null, $this->at));

        $by = $this->at->modify('+32 days');

        self::assertSame(['L-2', 'L-1'], $this->ids($this->store->expiringBy($this->partners->kind, $by, 10)));
        self::assertSame(['L-2'], $this->ids($this->store->expiringBy($this->partners->kind, $by, 1)));
    }

    public function testAcceptancesAndRecordsAreKeptAndReset(): void
    {
        $record = $this->record('R-1', 'ann', $this->at, '+7 days');
        $this->store->saveAcceptance(ListingId::of('L-1'), AcceptanceMode::Instant);
        $this->store->saveRecord($record);

        self::assertSame(AcceptanceMode::Instant, $this->store->acceptanceOf(ListingId::of('L-1')));
        self::assertNull($this->store->acceptanceOf(ListingId::of('L-2')));
        self::assertSame($record, $this->store->record(ResponseId::of('R-1')));
        self::assertNull($this->store->record(ResponseId::of('R-2')));

        $this->store->reset();

        self::assertNull($this->store->acceptanceOf(ListingId::of('L-1')));
        self::assertNull($this->store->record(ResponseId::of('R-1')));
    }

    public function testOverdueApplicationsComeSoonestFirstUpToTheLimit(): void
    {
        $this->store->saveRecord($this->record('R-1', 'ann', $this->at->modify('+1 day'), '+7 days'));
        $this->store->saveRecord($this->record('R-2', 'ann', $this->at, '+7 days'));
        $this->store->saveRecord($this->record('R-3', 'ann', $this->at->modify('+2 days'), '+7 days'));
        $this->store->saveRecord($this->record('R-4', 'ann', $this->at, null));

        $accepted = $this->record('R-5', 'ann', $this->at, '+7 days');
        $this->store->saveRecord($accepted->following($accepted->toResponse()->accept($this->at)));

        $at = $this->at->modify('+8 days');

        self::assertSame(['R-2', 'R-1'], $this->responseIds($this->store->overdue($at, 10)));
        self::assertSame(['R-2'], $this->responseIds($this->store->overdue($at, 1)));
    }

    public function testTheAuthorsDecisionsComeLatestFirstUpToTheLimit(): void
    {
        foreach (['R-1' => '+3 hours', 'R-2' => '+1 hour', 'R-3' => '+2 hours'] as $id => $after) {
            $record = $this->record($id, 'ann', $this->at, '+7 days');
            $this->store->saveRecord($record->following($record->toResponse()->accept($this->at->modify($after))));
        }

        $declined = $this->record('R-4', 'ann', $this->at, '+7 days');
        $this->store->saveRecord($declined->following($declined->toResponse()->decline($this->at->modify('+4 hours'))));
        $withdrawn = $this->record('R-5', 'ann', $this->at, '+7 days');
        $this->store->saveRecord($withdrawn->following($withdrawn->toResponse()->withdraw($this->at->modify('+5 hours'))));
        $this->store->saveRecord($this->record('R-6', 'ann', $this->at, '+7 days'));

        $instant = $this->record('R-7', 'ann', $this->at, null);
        $this->store->saveRecord($instant->following($instant->toResponse()->accept($this->at->modify('+6 hours'))));
        $others = $this->record('R-8', 'bob', $this->at, '+7 days');
        $this->store->saveRecord($others->following($others->toResponse()->accept($this->at->modify('+7 hours'))));

        self::assertSame(['R-4', 'R-1', 'R-3', 'R-2'], $this->responseIds($this->store->decisionsFor(MemberId::of('ann'), 10)));
        self::assertSame(['R-4', 'R-1'], $this->responseIds($this->store->decisionsFor(MemberId::of('ann'), 2)));
    }

    private function record(string $id, string $author, DateTimeImmutable $sentAt, ?string $deadline): ResponseRecord
    {
        return ResponseRecord::of(
            Response::pending(ResponseId::of($id), ListingId::of('L-1'), MemberId::of('zoe'), $sentAt),
            MemberId::of($author),
            null === $deadline ? null : $sentAt->modify($deadline),
        );
    }

    /**
     * @param iterable<ResponseRecord> $records
     *
     * @return list<string>
     */
    private function responseIds(iterable $records): array
    {
        $ids = [];

        foreach ($records as $record) {
            $ids[] = $record->response->value;
        }

        return $ids;
    }

    private function published(string $id, DateTimeImmutable $at, ?Location $location = null, ?KindPolicy $policy = null): Listing
    {
        $policy ??= $this->partners;

        return Listing::draft(ListingId::of($id), $policy, MemberId::of('ann'), Title::of('Players wanted'), Criteria::of(), $location ?? Location::online(), null, $at)
            ->submit($policy, $at);
    }

    /**
     * @param iterable<Listing> $listings
     *
     * @return list<string>
     */
    private function ids(iterable $listings): array
    {
        $ids = [];

        foreach ($listings as $listing) {
            $ids[] = $listing->id->value;
        }

        return $ids;
    }
}
