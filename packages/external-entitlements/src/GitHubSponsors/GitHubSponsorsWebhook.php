<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\GitHubSponsors;

use Phil\ExternalEntitlements\Exception\InvalidEntitlement;
use Phil\ExternalEntitlements\Exception\InvalidPayload;
use Phil\ExternalEntitlements\Exception\RejectedWebhook;
use Phil\ExternalEntitlements\Internal\Name;
use Phil\ExternalEntitlements\Membership;
use SensitiveParameter;

/**
 * Checks a GitHub Sponsors webhook and reads the membership it reports.
 *
 * GitHub signs the raw body with the webhook's secret, HMAC-SHA256 in hexadecimal after `sha256=`, in
 * `x-hub-signature-256`, and names the event in `X-GitHub-Event`; the comparison runs in constant time. Header names
 * are case-insensitive.
 *
 * @see https://docs.github.com/en/webhooks/using-webhooks/validating-webhook-deliveries
 */
final readonly class GitHubSponsorsWebhook
{
    public const string SIGNATURE_HEADER = 'x-hub-signature-256';

    public const string EVENT_HEADER = 'X-GitHub-Event';

    private const string EVENT = 'sponsorship';

    private string $source;

    /**
     * @param string $signingKey the webhook's secret, chosen when it was added to the sponsors listing
     *
     * @throws InvalidEntitlement when the secret is empty or the source is not a key
     */
    public function __construct(
        #[SensitiveParameter]
        private string $signingKey,
        string $source = GitHubSponsorship::SOURCE,
    ) {
        if ('' === $signingKey) {
            throw InvalidEntitlement::because('the webhook secret is empty');
        }

        $this->source = Name::key($source, 'source');
    }

    /**
     * The membership the webhook reports, or null for another event, such as `ping`, or a sponsorship that is not one.
     *
     * @param ?string $event     the `X-GitHub-Event` header
     * @param ?string $signature the `x-hub-signature-256` header
     *
     * @throws RejectedWebhook when the signature or the event is missing, or the signature does not match
     * @throws InvalidPayload  when a signed sponsorship event does not hold a sponsorship
     */
    public function receive(string $body, ?string $event, ?string $signature): ?Membership
    {
        if (null === $signature || !hash_equals('sha256='.hash_hmac('sha256', $body, $this->signingKey), strtolower($signature))) {
            throw RejectedWebhook::because('the signature does not match the body');
        }

        if (null === $event) {
            throw RejectedWebhook::because('the event is missing');
        }

        return self::EVENT === $event ? GitHubSponsorship::fromJson($body, $this->source) : null;
    }
}
