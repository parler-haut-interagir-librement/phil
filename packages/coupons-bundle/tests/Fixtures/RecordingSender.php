<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Tests\Fixtures;

use Override;
use Phil\CouponsBundle\Application\Contract\CouponSender;
use Phil\CouponsBundle\Domain\Coupon;
use Phil\CouponsBundle\Domain\Exception\CouponNotSent;

/**
 * A sender that keeps what it was asked to send, as `recipient => code`, and fails for the recipient named `$fails`.
 */
final class RecordingSender implements CouponSender
{
    /** @var list<array{string, string}> */
    public array $sent = [];

    public function __construct(
        private readonly ?string $fails = null,
    ) {
    }

    #[Override]
    public function send(Coupon $coupon, string $recipient): void
    {
        if ($recipient === $this->fails) {
            throw CouponNotSent::because(\sprintf('%s is unreachable.', $recipient));
        }

        $this->sent[] = [$recipient, $coupon->code->value];
    }
}
