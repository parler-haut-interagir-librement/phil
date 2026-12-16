<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Tests\Unit\Patreon;

use Phil\ExternalEntitlements\Exception\InvalidPayload;
use Phil\ExternalEntitlements\Internal\Json;
use Phil\ExternalEntitlements\Internal\Moment;
use Phil\ExternalEntitlements\MembershipStatus;
use Phil\ExternalEntitlements\Patreon\PatreonMember;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PatreonMember::class)]
#[CoversClass(Json::class)]
#[CoversClass(Moment::class)]
#[CoversClass(InvalidPayload::class)]
final class PatreonMemberTest extends TestCase
{
    public function testAnActivePatronPaysThroughTheNextCharge(): void
    {
        $membership = PatreonMember::fromJson(Members::document(tiers: ['101', '202']));

        self::assertSame('patreon', $membership->source);
        self::assertSame('0f1e2d3c-aaaa-bbbb-cccc-000000000001', $membership->memberId);
        self::assertSame(MembershipStatus::Active, $membership->status);
        self::assertSame(['101', '202'], $membership->levels);
        self::assertSame('2027-01-01T08:00:00+00:00', $membership->paidThrough?->format(\DATE_ATOM));
    }

    public function testTheSourceIsTheCallersName(): void
    {
        self::assertSame('patreon-fr', PatreonMember::fromJson(Members::document(), 'patreon-fr')->source);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, MembershipStatus, ?string}>
     */
    public static function members(): iterable
    {
        yield 'active, the next charge unknown: the last paid month' => [['next_charge_date' => null], MembershipStatus::Active, '2027-01-01T08:00:00+00:00'];
        yield 'active, yearly, nothing paid yet' => [['next_charge_date' => null, 'last_charge_status' => null, 'pledge_cadence' => 12], MembershipStatus::Active, null];
        yield 'declined after a paid month' => [['patron_status' => 'declined_patron'], MembershipStatus::Lapsed, '2027-01-01T08:00:00+00:00'];
        yield 'declined: the period ended on the failed charge' => [['patron_status' => 'declined_patron', 'last_charge_status' => 'Declined'], MembershipStatus::Lapsed, '2026-12-01T08:00:00+00:00'];
        yield 'declined, the charge pending' => [['patron_status' => 'declined_patron', 'last_charge_status' => 'Pending'], MembershipStatus::Lapsed, null];
        yield 'former, yearly' => [['patron_status' => 'former_patron', 'pledge_cadence' => 12], MembershipStatus::Cancelled, '2027-12-01T08:00:00+00:00'];
        yield 'former, the cadence unknown' => [['patron_status' => 'former_patron', 'pledge_cadence' => null], MembershipStatus::Cancelled, null];
        yield 'former, never charged' => [['patron_status' => 'former_patron', 'last_charge_date' => null], MembershipStatus::Cancelled, null];
        yield 'former, in a free trial' => [['patron_status' => 'former_patron', 'last_charge_status' => 'Free Trial'], MembershipStatus::Cancelled, null];
        yield 'refunded' => [['last_charge_status' => 'Refunded'], MembershipStatus::Revoked, null];
        yield 'refunded by Patreon' => [['patron_status' => 'former_patron', 'last_charge_status' => 'Refunded by Patreon'], MembershipStatus::Revoked, null];
        yield 'fraud' => [['patron_status' => 'declined_patron', 'last_charge_status' => 'Fraud'], MembershipStatus::Revoked, null];
        yield 'a follower' => [['patron_status' => null], MembershipStatus::None, null];
    }

    /**
     * @param array<string, mixed> $attributes
     */
    #[DataProvider('members')]
    public function testEachPatronStatusAndChargeIsMapped(array $attributes, MembershipStatus $status, ?string $paidThrough): void
    {
        $membership = PatreonMember::fromJson(Members::document($attributes));

        self::assertSame($status, $membership->status);
        self::assertSame($paidThrough, $membership->paidThrough?->format(\DATE_ATOM));
    }

    public function testAMonthlyChargeOnTheThirtyFirstPaysThroughTheLastDayOfAShorterMonth(): void
    {
        $membership = PatreonMember::fromJson(Members::document([
            'patron_status' => 'former_patron',
            'last_charge_date' => '2027-01-31T10:00:00-05:00',
        ]));

        self::assertSame('2027-02-28T15:00:00+00:00', $membership->paidThrough?->format(\DATE_ATOM));
    }

    public function testAMemberWithoutAttributesOrTiersIsAFollower(): void
    {
        $membership = PatreonMember::fromResource(['type' => 'member', 'id' => 'm'], 'data');

        self::assertSame(MembershipStatus::None, $membership->status);
        self::assertSame([], $membership->levels);
        self::assertNull($membership->paidThrough);
        self::assertSame([], PatreonMember::fromResource(['type' => 'member', 'id' => 'm', 'relationships' => ['currently_entitled_tiers' => null]], 'data')->levels);
        self::assertSame([], PatreonMember::fromResource(['type' => 'member', 'id' => 'm', 'relationships' => 'none'], 'data')->levels);
        self::assertSame([], PatreonMember::fromResource(['type' => 'member', 'id' => 'm', 'relationships' => ['currently_entitled_tiers' => []]], 'data')->levels);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function invalidDocuments(): iterable
    {
        $member = Members::resource();

        yield 'not JSON' => ['{', '', 'not JSON'];
        yield 'a list' => ['[1]', '', 'not a JSON object'];
        yield 'too deep' => [str_repeat('{"a":', 40).'1'.str_repeat('}', 40), '', 'not JSON'];
        yield 'no data' => ['{"included":[]}', 'data', 'not a member resource'];
        yield 'a tier' => [self::json(['type' => 'tier'] + $member), 'data', 'not a member resource'];
        yield 'a numeric id' => [self::json(['id' => 7] + $member), 'data.id', 'not a string'];
        yield 'an id with a space' => [self::json(['id' => 'a b'] + $member), 'data', 'The entitlement is invalid: the member id is not an id of letters, digits, dots, colons, at signs, equals signs, dashes and underscores, 191 at most.'];
        yield 'attributes as a string' => [self::json(['attributes' => 'x'] + $member), 'data.attributes', 'not an object'];
        yield 'an unknown patron status' => [Members::document(['patron_status' => 'patron']), 'data.attributes.patron_status', 'not a patron status'];
        yield 'a numeric patron status' => [Members::document(['patron_status' => 1]), 'data.attributes.patron_status', 'not a string'];
        yield 'a numeric charge status' => [Members::document(['last_charge_status' => 1]), 'data.attributes.last_charge_status', 'not a string'];
        yield 'a relative date' => [Members::document(['next_charge_date' => 'tomorrow']), 'data.attributes.next_charge_date', 'not an RFC 3339 moment'];
        yield 'a date without a zone' => [Members::document(['last_charge_date' => '2026-12-01T08:00:00']), 'data.attributes.last_charge_date', 'not an RFC 3339 moment'];
        yield 'a date with a line feed' => [Members::document(['last_charge_date' => "2026-12-01T08:00:00Z\n"]), 'data.attributes.last_charge_date', 'not an RFC 3339 moment'];
        yield 'a date out of range' => [Members::document(['last_charge_date' => '2026-13-45T08:00:00Z']), 'data.attributes.last_charge_date', 'not an RFC 3339 moment'];
        yield 'a date after other text' => [Members::document(['last_charge_date' => 'x2026-12-01T08:00:00Z']), 'data.attributes.last_charge_date', 'not an RFC 3339 moment'];
        yield 'a date that does not exist' => [Members::document(['last_charge_date' => '2026-02-30T08:00:00Z']), 'data.attributes.last_charge_date', 'not a calendar date'];
        yield 'a cadence of 0' => [Members::document(['pledge_cadence' => 0]), 'data.attributes.pledge_cadence', 'not a number of months from 1 to 12'];
        yield 'a cadence of 13' => [Members::document(['pledge_cadence' => 13]), 'data.attributes.pledge_cadence', 'not a number of months from 1 to 12'];
        yield 'a cadence as a string' => [Members::document(['pledge_cadence' => '1']), 'data.attributes.pledge_cadence', 'not a number of months from 1 to 12'];
        yield 'tiers as an object' => [self::json(['relationships' => ['currently_entitled_tiers' => ['data' => ['a' => 1]]]] + $member), 'data.relationships.currently_entitled_tiers.data', 'not a list'];
        yield 'tiers as a string' => [self::json(['relationships' => ['currently_entitled_tiers' => ['data' => 'x']]] + $member), 'data.relationships.currently_entitled_tiers.data', 'not a list'];
        yield 'a benefit among the tiers' => [self::json(['relationships' => ['currently_entitled_tiers' => ['data' => [['type' => 'tier', 'id' => '1'], ['type' => 'benefit', 'id' => '2']]]]] + $member), 'data.relationships.currently_entitled_tiers.data[1]', 'not a tier identifier'];
        yield 'a tier without an id' => [self::json(['relationships' => ['currently_entitled_tiers' => ['data' => [['type' => 'tier', 'id' => 1]]]]] + $member), 'data.relationships.currently_entitled_tiers.data[0]', 'not a tier identifier'];
        yield 'a tier twice' => [Members::document(tiers: ['101', '101']), 'data', 'The entitlement is invalid: a level is listed twice.'];
        yield 'a tier as a string' => [self::json(['relationships' => ['currently_entitled_tiers' => ['data' => ['1']]]] + $member), 'data.relationships.currently_entitled_tiers.data[0]', 'not a tier identifier'];
    }

    #[DataProvider('invalidDocuments')]
    public function testADocumentOutsideTheApiIsRefusedWithItsPlace(string $json, string $path, string $reason): void
    {
        try {
            PatreonMember::fromJson($json);
            self::fail('The document was read.');
        } catch (InvalidPayload $invalidPayload) {
            self::assertSame($path, $invalidPayload->path);
            self::assertSame($reason, $invalidPayload->reason);
        }
    }

    public function testTheMessageNamesThePlace(): void
    {
        self::assertSame('The platform document is invalid at data.id: not a string.', InvalidPayload::at('data.id', 'not a string')->getMessage());
        self::assertSame('The platform document is invalid: not JSON.', InvalidPayload::at('', 'not JSON')->getMessage());
    }

    public function testADocumentLongerThanFourMebibytesIsRefusedUnread(): void
    {
        $this->expectExceptionObject(InvalidPayload::at('', 'longer than 4194304 bytes'));

        PatreonMember::fromJson('"'.str_repeat('a', 4 * 1024 * 1024 - 1).'"');
    }

    public function testADocumentOfFourMebibytesIsRead(): void
    {
        $document = Members::document();
        $padded = substr($document, 0, -1).',"meta":"'.str_repeat('a', 4 * 1024 * 1024 - \strlen($document) - 10).'"}';

        self::assertSame(4 * 1024 * 1024, \strlen($padded));
        self::assertSame(MembershipStatus::Active, PatreonMember::fromJson($padded)->status);
    }

    public function testTheWholeDocumentIsRead(): void
    {
        $membership = PatreonMember::fromJson('{"links":{"self":"x"},"data":{"type":"member","id":"m"}}');

        self::assertSame('m', $membership->memberId);
    }

    public function testTheFieldsToAskFor(): void
    {
        self::assertSame(['patron_status', 'last_charge_date', 'last_charge_status', 'next_charge_date', 'pledge_cadence'], PatreonMember::FIELDS);
    }

    /**
     * @param array<array-key, mixed> $resource
     */
    private static function json(array $resource): string
    {
        return json_encode(['data' => $resource], \JSON_THROW_ON_ERROR);
    }
}
