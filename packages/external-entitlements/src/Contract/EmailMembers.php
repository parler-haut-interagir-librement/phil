<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Contract;

use SensitiveParameter;

/**
 * Who a supporter is, for a platform that names them only by their email address, as Ko-fi does.
 *
 * The address of a payment is the supporter's word alone: it is matched only to an address the account has confirmed,
 * else anyone could pay under the address of another account and give it entitlements. The member id must not hold
 * the address in clear, since the store keeps it.
 */
interface EmailMembers
{
    /**
     * The member id of the supporter who paid with this address: the account that confirmed it, or an id that one
     * can claim once it confirms it.
     */
    public function memberId(#[SensitiveParameter] string $email): string;
}
