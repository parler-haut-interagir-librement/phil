<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Application\Port;

use Phil\AbandonedCartBundle\Domain\EmailAddress;

/**
 * The addresses a person of an access or erasure request is known by here, the package keeping its records by address:
 * the application gives those of a customer's account, and every address the customer verified, so that a cart
 * watched for an address they no longer use is found too.
 */
interface SubjectAddresses
{
    /**
     * @param string $subject the identifier of the request, opaque to the package
     *
     * @return list<EmailAddress> none when the identifier names nobody the application knows
     */
    public function addressesOf(string $subject): array;
}
