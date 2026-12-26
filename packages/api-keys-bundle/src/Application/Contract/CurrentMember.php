<?php

declare(strict_types=1);

namespace Phil\ApiKeysBundle\Application\Contract;

/**
 * The signed-in member, by the stable identifier their tokens belong to: a ULID, a UUID, a number, never an e-mail
 * address nor a name that can change or go to someone else. The user provider of the API firewall loads members by it.
 */
interface CurrentMember
{
    /**
     * @return string|null null when no member is signed in
     */
    public function identifier(): ?string;
}
