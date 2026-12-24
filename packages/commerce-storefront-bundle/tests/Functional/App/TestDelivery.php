<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Functional\App;

use Override;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceStorefrontBundle\Application\Contract\DeliveryOptionSource;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\DeliveryOption;
use Phil\Money\Money;

/**
 * Two delivery methods for any order, or none when the test turns them off.
 */
final class TestDelivery implements DeliveryOptionSource
{
    /** Kept across the kernels a client boots, one per request; the test case sets it back. */
    public static bool $enabled = true;

    /** @var list<string> the codes no longer offered */
    public static array $withdrawn = [];

    #[Override]
    public function for(Order $order): array
    {
        return self::$enabled ? array_values(array_filter([
            DeliveryOption::of('post', 'Post', Money::of(1_000, $order->currency)),
            DeliveryOption::of('pickup', 'Pickup', Money::zero($order->currency)),
        ], static fn (DeliveryOption $option): bool => !\in_array($option->code, self::$withdrawn, true))) : [];
    }
}
