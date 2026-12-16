<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Patreon;

use DateTimeImmutable;
use Phil\ExternalEntitlements\Exception\InvalidEntitlement;
use Phil\ExternalEntitlements\Exception\InvalidPayload;
use Phil\ExternalEntitlements\Internal\Json;
use Phil\ExternalEntitlements\Internal\Moment;
use Phil\ExternalEntitlements\Membership;
use Phil\ExternalEntitlements\MembershipStatus;

/**
 * Reads a member resource of Patreon's API v2 (JSON:API) into a membership: its patron status, its last charge, its
 * next charge date and the tiers it is currently entitled to.
 *
 * @see https://docs.patreon.com/#member
 */
final class PatreonMember
{
    public const string SOURCE = 'patreon';

    /** The fields a reading needs, to ask for in `fields[member]`. */
    public const array FIELDS = ['patron_status', 'last_charge_date', 'last_charge_status', 'next_charge_date', 'pledge_cadence'];

    private const array STATUSES = [
        'active_patron' => MembershipStatus::Active,
        'declined_patron' => MembershipStatus::Lapsed,
        'former_patron' => MembershipStatus::Cancelled,
    ];

    /** Charges taken back: the period they paid for is not honoured. */
    private const array REVOKING_CHARGES = ['Refunded', 'Refunded by Patreon', 'Fraud'];

    /** Patreon bills monthly or yearly; a cadence outside a year is not a pledge. */
    private const int MAX_CADENCE = 12;

    /**
     * A document whose `data` is one member, as a webhook sends it.
     *
     * @throws InvalidPayload when the document is not a member resource
     */
    public static function fromJson(string $json, string $source = self::SOURCE): Membership
    {
        return self::fromResource(Json::object($json)['data'] ?? null, 'data', $source);
    }

    /**
     * @throws InvalidPayload when the resource is not a member, with the path given
     */
    public static function fromResource(mixed $resource, string $path, string $source = self::SOURCE): Membership
    {
        if (!\is_array($resource) || 'member' !== ($resource['type'] ?? null)) {
            throw InvalidPayload::at($path, 'not a member resource');
        }

        $id = $resource['id'] ?? null;

        if (!\is_string($id)) {
            throw InvalidPayload::at($path.'.id', 'not a string');
        }

        $attributes = $resource['attributes'] ?? [];

        if (!\is_array($attributes)) {
            throw InvalidPayload::at($path.'.attributes', 'not an object');
        }

        $patronStatus = self::string($attributes, 'patron_status', $path);
        $chargeStatus = self::string($attributes, 'last_charge_status', $path);

        if (null !== $patronStatus && !isset(self::STATUSES[$patronStatus])) {
            throw InvalidPayload::at($path.'.attributes.patron_status', 'not a patron status');
        }

        $status = match (true) {
            null === $patronStatus => MembershipStatus::None,
            \in_array($chargeStatus, self::REVOKING_CHARGES, true) => MembershipStatus::Revoked,
            default => self::STATUSES[$patronStatus],
        };

        $lastCharge = self::moment($attributes, 'last_charge_date', $path);
        $cadence = self::cadence($attributes, $path);
        $paidPeriodEnd = 'Paid' === $chargeStatus && $lastCharge instanceof DateTimeImmutable && null !== $cadence
            ? Moment::addMonths($lastCharge, $cadence)
            : null;

        $paidThrough = match ($status) {
            MembershipStatus::Active => self::moment($attributes, 'next_charge_date', $path) ?? $paidPeriodEnd,
            // A declined renewal: the period paid for ended on the day the charge failed.
            MembershipStatus::Lapsed => 'Declined' === $chargeStatus ? $lastCharge : $paidPeriodEnd,
            MembershipStatus::Cancelled => $paidPeriodEnd,
            default => null,
        };

        try {
            return Membership::of($source, $id, $status, self::tiers($resource, $path), $paidThrough);
        } catch (InvalidEntitlement $invalidEntitlement) {
            throw InvalidPayload::at($path, $invalidEntitlement->getMessage());
        }
    }

    /**
     * @param array<array-key, mixed> $resource
     *
     * @return list<string>
     */
    private static function tiers(array $resource, string $path): array
    {
        $path .= '.relationships.currently_entitled_tiers.data';
        $relationships = $resource['relationships'] ?? null;
        $entitled = \is_array($relationships) ? $relationships['currently_entitled_tiers'] ?? null : null;
        $tiers = \is_array($entitled) ? $entitled['data'] ?? [] : [];

        if (!\is_array($tiers) || !array_is_list($tiers)) {
            throw InvalidPayload::at($path, 'not a list');
        }

        $ids = [];

        foreach ($tiers as $index => $tier) {
            if (!\is_array($tier) || 'tier' !== ($tier['type'] ?? null) || !\is_string($tier['id'] ?? null)) {
                throw InvalidPayload::at(\sprintf('%s[%d]', $path, $index), 'not a tier identifier');
            }

            $ids[] = $tier['id'];
        }

        return $ids;
    }

    /**
     * @param array<array-key, mixed> $attributes
     */
    private static function string(array $attributes, string $name, string $path): ?string
    {
        $value = $attributes[$name] ?? null;

        if (null !== $value && !\is_string($value)) {
            throw InvalidPayload::at($path.'.attributes.'.$name, 'not a string');
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $attributes
     */
    private static function moment(array $attributes, string $name, string $path): ?DateTimeImmutable
    {
        $value = self::string($attributes, $name, $path);

        return null === $value ? null : Moment::parse($value, $path.'.attributes.'.$name);
    }

    /**
     * @param array<array-key, mixed> $attributes
     */
    private static function cadence(array $attributes, string $path): ?int
    {
        $cadence = $attributes['pledge_cadence'] ?? null;

        if (null !== $cadence && (!\is_int($cadence) || $cadence < 1 || $cadence > self::MAX_CADENCE)) {
            throw InvalidPayload::at($path.'.attributes.pledge_cadence', \sprintf('not a number of months from 1 to %d', self::MAX_CADENCE));
        }

        return $cadence;
    }
}
