<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Application\Contract;

/**
 * Names the account of the request being answered.
 */
interface CurrentAccount
{
    /**
     * @return string|null null for a visitor who is not signed in
     */
    public function identifier(): ?string;
}
