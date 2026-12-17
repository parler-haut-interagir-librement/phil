<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Application\Contract;

/**
 * Who took over the account that acts, when the current unit of work runs under an account another one switched to:
 * every event it records names the impersonator beside the account it acts as.
 */
interface ImpersonatorResolver
{
    /**
     * @return string|null the stable identifier of the account that switched, never an e-mail address nor a name;
     *                     `null` when nobody impersonates, or when the impersonator cannot be named
     */
    public function current(): ?string;
}
