<?php

declare(strict_types=1);

namespace Phil\VerificationMarks;

/**
 * What a mark says of its subject, each kind with its own proof. None says "verified" alone: each tells what is proven.
 */
enum Kind: string
{
    /** A site the subject names links back to its profile with `rel="me"`; checked by the library, rechecked later. */
    case Link = 'link';

    /** The subject holds a domain, proven by a DNS TXT record or a file the domain serves; checked, rechecked later. */
    case Domain = 'domain';

    /** A verifier the application trusts confirmed what the mark's statement says, under the verifier's name. */
    case Granted = 'granted';

    /** An organization recognized the subject as one of its members, through a member allowed to speak for it. */
    case Membership = 'membership';

    /** The account is automated, a robot: shown beside its name and filterable, so readers know no person writes. */
    case Automated = 'automated';

    /**
     * Whether the library checks the proof itself, and checks it again later: a link back or a domain.
     */
    public function isProven(): bool
    {
        return self::Link === $this || self::Domain === $this;
    }
}
