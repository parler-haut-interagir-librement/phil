<?php

declare(strict_types=1);

namespace Phil\CommerceReturnsBundle\Domain\ValueObject;

use Phil\CommerceReturnsBundle\Domain\Rma\ReturnReason;
use Phil\DddBundle\Domain\Exception\InvalidValue;

/**
 * A reason of return the shop keeps in its own list — a scratched disc, a missing part —, under one of the module's
 * reasons, which says whether the shop is at fault. Its label is the translation of
 * `phil_commerce_returns.shop_reason.<code>`.
 */
final readonly class ShopReason
{
    private function __construct(
        public string $code,
        public ReturnReason $category,
    ) {
    }

    /**
     * @param string $code 1 to 32 lowercase letters, digits and underscores, as it is kept on the return
     */
    public static function of(string $code, ReturnReason $category): self
    {
        if (1 !== preg_match('/^[a-z0-9_]{1,32}$/D', $code)) {
            throw InvalidValue::because(\sprintf('A reason of the shop is 1 to 32 lowercase letters, digits and underscores; "%s" is refused.', $code));
        }

        return new self($code, $category);
    }

    /**
     * The key of its label, in the translation domain `phil_commerce_returns`.
     */
    public function labelKey(): string
    {
        return 'phil_commerce_returns.shop_reason.'.$this->code;
    }
}
