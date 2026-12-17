<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Kofi;

use Phil\ExternalEntitlements\Contract\EmailMembers;
use Phil\ExternalEntitlements\Exception\InvalidEntitlement;
use Phil\ExternalEntitlements\Exception\InvalidPayload;
use Phil\ExternalEntitlements\Exception\RejectedWebhook;
use Phil\ExternalEntitlements\Internal\Json;
use Phil\ExternalEntitlements\Internal\Name;
use Phil\ExternalEntitlements\Membership;
use SensitiveParameter;

/**
 * Checks a Ko-fi webhook and reads the membership it reports.
 *
 * Ko-fi signs nothing: it posts a form whose `data` field is a JSON document carrying the verification token shown
 * beside the webhook, compared here in constant time. Anyone who saw one body could replay it, so a webhook is
 * accepted over HTTPS only, and a repeat changes nothing once applied.
 *
 * @see https://help.ko-fi.com/hc/en-us/articles/360004162298
 */
final readonly class KofiWebhook
{
    /** The form field holding the JSON document. */
    public const string FIELD = 'data';

    private string $source;

    /**
     * @param string        $verificationToken the token Ko-fi shows beside the webhook
     * @param ?EmailMembers $members           who paid, from the address; the hash of the address when null
     *
     * @throws InvalidEntitlement when the token is empty or the source is not a key
     */
    public function __construct(
        #[SensitiveParameter]
        private string $verificationToken,
        string $source = KofiPayment::SOURCE,
        private ?EmailMembers $members = null,
    ) {
        if ('' === $verificationToken) {
            throw InvalidEntitlement::because('the verification token is empty');
        }

        $this->source = Name::key($source, 'source');
    }

    /**
     * The membership the payment reports, or null for a payment other than a subscription.
     *
     * @param ?string $data the `data` field of the posted form
     *
     * @throws RejectedWebhook when the field or its token is missing, or the token does not match
     * @throws InvalidPayload  when a document with the right token is not a Ko-fi payment
     */
    public function receive(?string $data): ?Membership
    {
        if (null === $data) {
            throw RejectedWebhook::because('the data field is missing');
        }

        try {
            $payment = Json::object($data);
        } catch (InvalidPayload) {
            throw RejectedWebhook::because('the data field is not a JSON object');
        }

        $token = $payment['verification_token'] ?? null;

        if (!\is_string($token) || !hash_equals($this->verificationToken, $token)) {
            throw RejectedWebhook::because('the verification token does not match');
        }

        return KofiPayment::fromDocument($payment, $this->source, $this->members);
    }
}
