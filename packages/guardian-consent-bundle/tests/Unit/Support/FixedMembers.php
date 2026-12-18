<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Tests\Unit\Support;

use Override;
use Phil\GuardianConsent\MemberId;
use Phil\GuardianConsentBundle\Application\Contract\CurrentMember;
use Phil\GuardianConsentBundle\Application\Contract\MemberDirectory;

/**
 * One member signed in, or nobody, named and reached as the test says.
 */
final readonly class FixedMembers implements CurrentMember, MemberDirectory
{
    public function __construct(
        private ?string $current = Consents::MEMBER,
        private ?string $name = 'Ada',
        private ?string $address = 'ada@example.org',
    ) {
    }

    #[Override]
    public function current(): ?MemberId
    {
        return null === $this->current ? null : new MemberId($this->current);
    }

    #[Override]
    public function nameOf(MemberId $member): ?string
    {
        return $this->name;
    }

    #[Override]
    public function addressOf(MemberId $member): ?string
    {
        return $this->address;
    }
}
