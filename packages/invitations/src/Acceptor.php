<?php

declare(strict_types=1);

namespace Phil\Invitations;

use SensitiveParameter;

/**
 * The person who accepts: their stable identifier in the application — the account just created, or an existing one —
 * and the email address the application verified for them, if any. An address the application has not verified is
 * never passed: the library trusts it as proof.
 */
final readonly class Acceptor
{
    public string $member;

    public ?EmailAddress $verifiedAddress;

    public function __construct(
        string $member,
        #[SensitiveParameter]
        ?string $verifiedAddress = null,
    ) {
        $this->member = Identifier::member($member);
        $this->verifiedAddress = null === $verifiedAddress ? null : EmailAddress::of($verifiedAddress);
    }
}
