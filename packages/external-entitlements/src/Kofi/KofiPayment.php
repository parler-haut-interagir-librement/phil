<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Kofi;

use Phil\ExternalEntitlements\Contract\EmailMembers;
use Phil\ExternalEntitlements\Exception\InvalidEntitlement;
use Phil\ExternalEntitlements\Exception\InvalidPayload;
use Phil\ExternalEntitlements\HashedEmailMembers;
use Phil\ExternalEntitlements\Internal\Json;
use Phil\ExternalEntitlements\Internal\Moment;
use Phil\ExternalEntitlements\Internal\Name;
use Phil\ExternalEntitlements\Membership;
use Phil\ExternalEntitlements\MembershipStatus;
use SensitiveParameter;

/**
 * Reads a Ko-fi payment into a membership. Ko-fi tells only of payments, never of a cancellation nor of the next
 * one: a subscription payment pays one month from its moment and promises nothing after, so it is read as a cancelled
 * membership whose paid period runs a month. An older payment received late thus never opens an entitlement without
 * end. A change of tier thus takes effect at the payment of the new tier, and the former tier runs to the end of the
 * month it paid. Donations, commissions and shop orders are not memberships.
 *
 * @see https://help.ko-fi.com/hc/en-us/articles/360004162298
 */
final class KofiPayment
{
    public const string SOURCE = 'ko-fi';

    private const string SUBSCRIPTION = 'Subscription';

    /**
     * The `data` field of a webhook, its verification token unchecked; null for a payment other than a subscription.
     *
     * @throws InvalidPayload when the document is not a Ko-fi payment
     */
    public static function fromJson(string $json, string $source = self::SOURCE, ?EmailMembers $members = null): ?Membership
    {
        return self::fromDocument(Json::object($json), $source, $members);
    }

    /**
     * @param array<array-key, mixed> $payment
     * @param ?EmailMembers           $members who paid, from the address; the hash of the address when null
     *
     * @throws InvalidPayload when the document is not a Ko-fi payment, or the member id is not an id
     */
    public static function fromDocument(array $payment, string $source = self::SOURCE, ?EmailMembers $members = null): ?Membership
    {
        if (self::SUBSCRIPTION !== self::string($payment, 'type')) {
            return null;
        }

        $email = trim(self::string($payment, 'email'));

        if ('' === $email) {
            throw InvalidPayload::at('email', 'empty');
        }

        $paidAt = Moment::parse(self::string($payment, 'timestamp'), 'timestamp');
        $tierName = $payment['tier_name'] ?? null;

        if (null !== $tierName && !\is_string($tierName)) {
            throw InvalidPayload::at('tier_name', 'not a string');
        }

        $level = null === $tierName ? null : self::level($tierName);

        try {
            return Membership::of($source, ($members ?? new HashedEmailMembers())->memberId($email), MembershipStatus::Cancelled, null === $level ? [] : [$level], Moment::addMonths($paidAt, 1));
        } catch (InvalidEntitlement $invalidEntitlement) {
            throw InvalidPayload::at('', $invalidEntitlement->getMessage());
        }
    }

    /**
     * The member id of an address by default, that of `HashedEmailMembers`: the application computes the same id from
     * the confirmed address of its user.
     */
    public static function memberId(#[SensitiveParameter] string $email): string
    {
        return new HashedEmailMembers()->memberId($email);
    }

    /**
     * The level of a tier, as a feature map names it: Ko-fi gives a tier only its name, made here of lowercase
     * letters, digits and dashes; null for a name without any letter or digit.
     */
    public static function level(string $tierName): ?string
    {
        $level = trim(substr(trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($tierName)), '-'), 0, Name::ID), '-');

        return '' === $level ? null : $level;
    }

    /**
     * @param array<array-key, mixed> $payment
     */
    private static function string(array $payment, string $name): string
    {
        $value = $payment[$name] ?? null;

        if (!\is_string($value)) {
            throw InvalidPayload::at($name, 'not a string');
        }

        return $value;
    }
}
