<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application;

use Override;
use Phil\CommerceStorefrontBundle\Application\Contract\OrderNumbers;

/**
 * Numbers that tell nothing of how many orders the store took: a prefix and twenty random hexadecimal digits in upper
 * case, 80 bits, `W-4F0C…`.
 */
final readonly class RandomOrderNumbers implements OrderNumbers
{
    public function __construct(
        private string $prefix = 'W-',
    ) {
    }

    #[Override]
    public function next(string $channel): string
    {
        return $this->prefix.strtoupper(sodium_bin2hex(random_bytes(10)));
    }
}
