<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Patreon;

use Phil\ExternalEntitlements\Exception\InvalidEntitlement;
use Phil\ExternalEntitlements\Exception\InvalidPayload;
use Phil\ExternalEntitlements\Exception\RejectedWebhook;
use Phil\ExternalEntitlements\Internal\Name;
use Phil\ExternalEntitlements\Membership;
use Phil\ExternalEntitlements\MembershipStatus;
use SensitiveParameter;

/**
 * Checks a Patreon webhook and reads the membership it reports.
 *
 * Patreon signs the raw body with the webhook's secret, HMAC-MD5 in hexadecimal, in `X-Patreon-Signature`, and names
 * the event in `X-Patreon-Event`. MD5 is Patreon's choice, not ours; the comparison runs in constant time.
 *
 * @see https://docs.patreon.com/#webhooks
 */
final readonly class PatreonWebhook
{
    public const string SIGNATURE_HEADER = 'X-Patreon-Signature';

    public const string EVENT_HEADER = 'X-Patreon-Event';

    /** The events about members; a membership deleted by Patreon is a cancellation, its paid period honoured. */
    private const array MEMBER_EVENTS = [
        'members:create' => false,
        'members:update' => false,
        'members:delete' => true,
        'members:pledge:create' => false,
        'members:pledge:update' => false,
        'members:pledge:delete' => true,
    ];

    private string $source;

    /**
     * @param string $signingKey the webhook's secret, shown by Patreon beside the webhook
     *
     * @throws InvalidEntitlement when the key is empty or the source is not a key
     */
    public function __construct(
        #[SensitiveParameter]
        private string $signingKey,
        string $source = PatreonMember::SOURCE,
    ) {
        if ('' === $signingKey) {
            throw InvalidEntitlement::because('the webhook secret is empty');
        }

        $this->source = Name::key($source, 'source');
    }

    /**
     * The membership the webhook reports, or null for an event about something else, such as a post.
     *
     * @param ?string $event     the `X-Patreon-Event` header
     * @param ?string $signature the `X-Patreon-Signature` header
     *
     * @throws RejectedWebhook when the signature or the event is missing, or the signature does not match
     * @throws InvalidPayload  when a signed member event does not hold a member resource
     */
    public function receive(string $body, ?string $event, ?string $signature): ?Membership
    {
        if (null === $signature || !hash_equals(hash_hmac('md5', $body, $this->signingKey), strtolower($signature))) {
            throw RejectedWebhook::because('the signature does not match the body');
        }

        if (null === $event) {
            throw RejectedWebhook::because('the event is missing');
        }

        if (!isset(self::MEMBER_EVENTS[$event])) {
            return null;
        }

        $membership = PatreonMember::fromJson($body, $this->source);

        if (self::MEMBER_EVENTS[$event] && MembershipStatus::Active === $membership->status) {
            return Membership::of($membership->source, $membership->memberId, MembershipStatus::Cancelled, $membership->levels, $membership->paidThrough);
        }

        return $membership;
    }
}
