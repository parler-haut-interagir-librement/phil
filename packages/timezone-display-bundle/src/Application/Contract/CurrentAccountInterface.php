<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Application\Contract;

/**
 * Names the account of the request being answered, whose zone the pages are written in.
 */
interface CurrentAccountInterface
{
    /**
     * @return string|null the account's identifier, or null for a visitor who is not signed in
     */
    public function identifier(): ?string;
}
