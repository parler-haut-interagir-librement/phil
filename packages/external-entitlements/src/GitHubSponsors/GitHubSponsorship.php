<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\GitHubSponsors;

use DateTimeImmutable;
use Phil\ExternalEntitlements\Exception\InvalidEntitlement;
use Phil\ExternalEntitlements\Exception\InvalidPayload;
use Phil\ExternalEntitlements\Internal\Json;
use Phil\ExternalEntitlements\Internal\Moment;
use Phil\ExternalEntitlements\Membership;
use Phil\ExternalEntitlements\MembershipStatus;

/**
 * Reads the payload of a GitHub `sponsorship` webhook into a membership. The member is the sponsor's numeric id and
 * the level the tier's node id.
 *
 * A downgrade or a cancellation announced for the next billing date keeps the current tier until then: the
 * announced cancellation dates the end of the paid period, the announced downgrade changes nothing until GitHub sends
 * `tier_changed`. A one-time sponsorship is a payment, not a membership.
 *
 * @see https://docs.github.com/en/webhooks/webhook-events-and-payloads#sponsorship
 */
final class GitHubSponsorship
{
    public const string SOURCE = 'github-sponsors';

    /** @var array<string, MembershipStatus> */
    private const array STATUSES = [
        'created' => MembershipStatus::Active,
        'edited' => MembershipStatus::Active,
        'tier_changed' => MembershipStatus::Active,
        'pending_cancellation' => MembershipStatus::Cancelled,
        'cancelled' => MembershipStatus::Cancelled,
    ];

    /**
     * The membership the payload reports, or null for an announced downgrade, an action GitHub adds later or a
     * one-time sponsorship.
     *
     * @throws InvalidPayload when the document is not a sponsorship payload
     */
    public static function fromJson(string $json, string $source = self::SOURCE): ?Membership
    {
        $payload = Json::object($json);
        $action = $payload['action'] ?? null;

        if (!\is_string($action)) {
            throw InvalidPayload::at('action', 'not a string');
        }

        $status = self::STATUSES[$action] ?? null;

        if (null === $status) {
            return null;
        }

        $sponsorship = $payload['sponsorship'] ?? null;

        if (!\is_array($sponsorship)) {
            throw InvalidPayload::at('sponsorship', 'not an object');
        }

        $tier = $sponsorship['tier'] ?? null;

        if (!\is_array($tier)) {
            throw InvalidPayload::at('sponsorship.tier', 'not an object');
        }

        $oneTime = $tier['is_one_time'] ?? false;

        if (!\is_bool($oneTime)) {
            throw InvalidPayload::at('sponsorship.tier.is_one_time', 'not a boolean');
        }

        if ($oneTime) {
            return null;
        }

        $sponsor = $sponsorship['sponsor'] ?? null;
        $sponsorId = \is_array($sponsor) ? $sponsor['id'] ?? null : null;

        if (!\is_int($sponsorId) || $sponsorId < 1) {
            throw InvalidPayload::at('sponsorship.sponsor.id', 'not a positive integer');
        }

        $tierId = $tier['node_id'] ?? null;

        if (!\is_string($tierId)) {
            throw InvalidPayload::at('sponsorship.tier.node_id', 'not a string');
        }

        try {
            return Membership::of($source, (string) $sponsorId, $status, [$tierId], self::effectiveDate($payload, $action));
        } catch (InvalidEntitlement $invalidEntitlement) {
            throw InvalidPayload::at('sponsorship', $invalidEntitlement->getMessage());
        }
    }

    /**
     * The end of the paid period of an announced cancellation: GitHub sends the date it takes effect.
     *
     * @param array<array-key, mixed> $payload
     */
    private static function effectiveDate(array $payload, string $action): ?DateTimeImmutable
    {
        if ('pending_cancellation' !== $action) {
            return null;
        }

        $date = $payload['effective_date'] ?? null;

        if (null === $date) {
            return null;
        }

        if (!\is_string($date)) {
            throw InvalidPayload::at('effective_date', 'not a string');
        }

        return Moment::parse($date, 'effective_date');
    }
}
