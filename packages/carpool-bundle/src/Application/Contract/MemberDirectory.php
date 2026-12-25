<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Application\Contract;

/**
 * The names the pages show for the members. Give a display name, never an address nor a telephone number: every
 * participant of the event reads the name of a driver.
 */
interface MemberDirectory
{
    /**
     * @param list<string> $members
     *
     * @return array<string, string> the names by identifier; a member without a name is absent
     */
    public function names(array $members): array;
}
