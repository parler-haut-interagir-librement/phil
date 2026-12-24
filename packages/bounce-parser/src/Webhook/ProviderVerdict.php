<?php

declare(strict_types=1);

namespace Phil\BounceParser\Webhook;

/**
 * What a provider's failure event says of the address it was sent to.
 */
enum ProviderVerdict: string
{
    /** The address will never accept the message, or the provider does not say why it failed. */
    case Permanent = 'permanent';
    /** A failure that may pass, or that is about the message, its sender or the account rather than the address. */
    case Passing = 'passing';
    /** No failure: an automatic reply, a request to subscribe, a test. */
    case Automatic = 'automatic';
    /** The provider did not send, the recipient having reported an earlier message as unwanted. */
    case Complaint = 'complaint';
    /** The provider did not send, the recipient having unsubscribed: the address itself works. */
    case Unsubscribe = 'unsubscribe';
}
