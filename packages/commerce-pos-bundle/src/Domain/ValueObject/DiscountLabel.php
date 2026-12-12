<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Domain\ValueObject;

use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\ManualDiscount;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\Money\Money;

/**
 * A printed discount label: a barcode stuck on an item — a damaged box, a last copy — that applies a known discount
 * when the scanner reads it. The discount is the core's manual discount, granted by the cashier who scanned it, with
 * the label's reason.
 */
final readonly class DiscountLabel
{
    private function __construct(
        public string $code,
        public ?int $amount,
        public ?int $basisPoints,
        public string $reason,
    ) {
    }

    /**
     * @param int $amount in minor units of the order's currency
     */
    public static function amount(string $code, int $amount, string $reason): self
    {
        if ($amount < 1) {
            throw InvalidValue::because(\sprintf('The discount label %s takes a positive amount off.', $code));
        }

        return new self(self::checkedCode($code), $amount, null, self::checkedReason($reason));
    }

    /**
     * @param int $basisPoints 1 to 10,000: 1,500 for 15 %
     */
    public static function share(string $code, int $basisPoints, string $reason): self
    {
        if ($basisPoints < 1 || $basisPoints > ManualDiscount::WHOLE) {
            throw InvalidValue::because(\sprintf('The discount label %s takes 1 to 10000 basis points off.', $code));
        }

        return new self(self::checkedCode($code), null, $basisPoints, self::checkedReason($reason));
    }

    /**
     * The manual discount the label grants, on a line or on the whole order. Its key derives from the label and the
     * line, so that the same label read twice on one line is refused by the core.
     */
    public function discount(Order $order, string $by, ?SellableReference $line = null): ManualDiscount
    {
        $key = 'label-'.hash('xxh3', $this->code."\0".($line?->value() ?? ''));

        if (null !== $this->amount) {
            return ManualDiscount::amount($key, Money::of($this->amount, $order->currency), $this->reason, $by, $line);
        }

        return ManualDiscount::share($key, (int) $this->basisPoints, $this->reason, $by, $line);
    }

    /**
     * What the code a scanner types is: visible ASCII, Code 128's, without the Enter the scanner sends after it.
     */
    public static function normalized(string $scanned): string
    {
        return trim($scanned, " \t\r\n");
    }

    private static function checkedCode(string $code): string
    {
        if (1 !== preg_match('/^[\x21-\x7E]{1,48}$/D', $code)) {
            throw InvalidValue::because(\sprintf('"%s" is not the code of a discount label: 1 to 48 visible ASCII characters.', $code));
        }

        return $code;
    }

    /**
     * The core's rule for the reason of a manual discount, checked when the label is declared rather than scanned.
     */
    private static function checkedReason(string $reason): string
    {
        if ('' === trim($reason) || mb_strlen($reason) > 255 || 1 !== preg_match('/^\P{Cc}+$/Du', $reason)) {
            throw InvalidValue::because('A discount label has a reason: 1 to 255 characters on one line.');
        }

        return $reason;
    }
}
