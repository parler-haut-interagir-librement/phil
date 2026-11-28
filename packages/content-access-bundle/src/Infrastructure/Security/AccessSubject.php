<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle\Infrastructure\Security;

/**
 * A user class of the application that tells content access who it is, when the identifier Symfony Security knows it
 * by is not the one to use: an email address used to sign in, which a grant must never be keyed by, or a verified
 * email domain that opens the contents of an institution.
 */
interface AccessSubject
{
    /**
     * The person's stable identifier, the one their grants are kept under; never an email address.
     */
    public function accessId(): string;

    /**
     * The domain of the person's email address once the application verified it, such as `library.example`; null
     * otherwise.
     */
    public function verifiedEmailDomain(): ?string;
}
