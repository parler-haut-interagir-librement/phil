<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Application\Contract;

/**
 * Who is reading, in the request being served, by the stable identifier the application gives its members: 1 to 191
 * bytes of printable UTF-8.
 */
interface MemberIdentity
{
    /**
     * `null` when nobody is signed in.
     */
    public function current(): ?string;
}
