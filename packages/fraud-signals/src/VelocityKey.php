<?php

declare(strict_types=1);

namespace Phil\FraudSignals;

/**
 * The fact a velocity signal counts submissions by. Each is kept only as a keyed digest.
 */
enum VelocityKey: string
{
    /** The email address, in lowercase, without the `+tag` of its local part. */
    case Email = 'email';

    /** The shipping address, in lowercase, its punctuation and spaces folded. */
    case ShippingAddress = 'shipping-address';

    /** The network of the IP address: its /24 in IPv4, its /64 in IPv6. */
    case IpNetwork = 'ip-network';

    /** The fingerprint of the payment method, as the payment provider gives it. */
    case PaymentFingerprint = 'payment-fingerprint';
}
