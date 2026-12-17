<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application\Contract;

/**
 * Names a new cart's order. The default, `Application\RandomOrderNumbers`, gives an unguessable number; an application
 * with its own sequence implements this port.
 */
interface OrderNumbers
{
    /**
     * @return non-empty-string 1 to 64 visible ASCII characters, unique among the orders
     */
    public function next(string $channel): string;
}
